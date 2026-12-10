<?php

namespace App\Core\Sms;

use App\Core\Exceptions\DomainException;
use App\Core\Exceptions\ValidationException;
use App\Core\Http\MessageCatalog;
use App\Core\Support\Options;
use App\Core\Support\Secret;
use App\Core\Support\Text;

/**
 * SMS ayarları (Sistem Ayarları › SMS): birincil ve yedek sağlayıcı, her sağlayıcının kendi alanları
 * (SmsProvider::fields()).
 *
 *   sms_settings = { provider: "httpsms", fallback: "netgsm", values: { httpsms: { api_key: "enc:…", from, url }, netgsm: { … } } }
 *
 * - `off`: kapalı (varsayılan; panelde SMS düğmeleri görünmez). Sağlayıcılar SmsProviders kaydından (NetGSM, httpSMS ve
 *   deneme çatıda; diğerleri araç paketi). Paketi kaldırılmış sağlayıcı seçiliyse yönetici ne yapacağını görür.
 * - Zincir (`chain()`): alanları tam olan birincil ve yedek, bu sırayla. Birincil gönderemezse yedek dener (Sms::send);
 *   birincil eksikse yedek tek başına çalışır. Birincil kapalıysa yedek de kapalıdır.
 * - Kayıt gövdesi: `{ provider, fallback, values: { <sağlayıcı>: { alan: değer } }, clear: { <sağlayıcı>: [gizli alan] } }`;
 *   hatalar `<sağlayıcı>.<alan>` anahtarıyla.
 * - Gizli alanlar (`secret`) APP_KEY ile mühürlü saklanır, panele geri gönderilmez; boş gelen gizli alan eskisini korur,
 *   `clear` listesindekiler silinir.
 * - 3.0'ın düz NetGSM ayarları (username, password, sender, iys_filter, app_name) okunurken `values.netgsm`'e taşınır.
 */
final class SmsSettings
{
    private const OPTION = 'sms_settings';

    /**
     * Kayıtlı ayar (gizliler açık): sağlayıcılar ve her sağlayıcının değerleri.
     *
     * @return array{provider:string,fallback:string,values:array<string,array<string,string>>}
     */
    public static function get(): array
    {
        $stored = Options::get(self::OPTION, []);
        $stored = is_array($stored) ? $stored : [];
        $values = is_array($stored['values'] ?? null) ? $stored['values'] : [];
        // 3.0: NetGSM alanları düz saklanıyordu.
        if (! isset($values['netgsm']) && isset($stored['username'])) {
            $values['netgsm'] = array_intersect_key($stored, array_flip(['username', 'password', 'sender', 'iys_filter', 'app_name']));
        }
        foreach ($values as $provider => $fields) {
            $values[$provider] = array_map(static fn ($v) => is_string($v) && str_starts_with($v, 'enc:') ? Secret::open($v) : (string) $v, is_array($fields) ? $fields : []);
        }
        $provider = (string) ($stored['provider'] ?? 'off');
        $fallback = $provider === 'off' ? 'off' : (string) ($stored['fallback'] ?? 'off');

        return ['provider' => $provider, 'fallback' => $fallback === $provider ? 'off' : $fallback, 'values' => $values];
    }

    /** SMS gönderilebilir mi (panelde SMS düğmeleri, telefonla giriş): zincirde en az bir sağlayıcı var. */
    public static function enabled(): bool
    {
        return self::chain() !== [];
    }

    /** Gönderime hazır sağlayıcılar sırayla: birincil, yedek (alanları eksik olan atlanır). @return list<string> */
    public static function chain(?array $s = null): array
    {
        $s ??= self::get();

        return array_values(array_filter([$s['provider'], $s['fallback']], static fn (string $key) => $key !== 'off' && self::missing($s, $key) === null));
    }

    /** Sağlayıcının panelde görünen adı (yoksa anahtarı). */
    public static function label(string $key): string
    {
        return SmsProviders::get($key)?->label() ?? $key;
    }

    /**
     * Sağlayıcının göndericisi: verilmezse zincirin ilki. Kapalı ya da eksikse yöneticiye ne yapacağını söyleyen hata.
     */
    public static function gateway(?string $key = null): SmsGateway
    {
        $s = self::get();
        $key ??= self::chain($s)[0] ?? $s['provider'];
        $missing = self::missing($s, $key);
        if ($missing !== null) {
            throw new DomainException('km_sms_off', $missing, 422);
        }
        $provider = SmsProviders::get($key);

        return $provider->gateway(self::values($provider, $s));
    }

    /** Panelde gösterilen hal: sağlayıcılar ve alanları, değerleri (gizliler yok, yalnızca dolu mu), zincir ve sorunlar. */
    public static function view(): array
    {
        $s = self::get();
        $providers = [];
        foreach (SmsProviders::all() as $key => $provider) {
            $values = self::values($provider, $s);
            $providers[] = [
                // Panelde görünen metinler isteğin dilinde (6.0, K41).
                'key' => $key, 'label' => MessageCatalog::text($provider->label()), 'help' => MessageCatalog::text($provider->help()),
                'fields' => array_map(static fn (array $f) => self::shown($f + ['required' => false, 'options' => [], 'help' => '', 'placeholder' => '', 'default' => '']), $provider->fields()),
                'values' => (object) array_filter($values, static fn ($k) => ! self::secret($provider, $k), ARRAY_FILTER_USE_KEY),
                'secrets' => (object) array_map(static fn ($k) => $values[$k] !== '', array_combine(self::secretKeys($provider), self::secretKeys($provider)) ?: []),
            ];
        }
        $installed = static fn (string $key) => $key === 'off' || SmsProviders::get($key) !== null;

        return [
            'provider' => $installed($s['provider']) ? $s['provider'] : 'off',
            'fallback' => $installed($s['fallback']) ? $s['fallback'] : 'off',
            'providers' => $providers,
            'chain' => self::chain($s),
            'enabled' => self::chain($s) !== [],
            'problem' => $s['provider'] === 'off' ? null : self::missing($s, $s['provider']),
            'fallback_problem' => $s['fallback'] === 'off' ? null : self::missing($s, $s['fallback']),
        ];
    }

    /** Sağlayıcı alanının panelde görünen metinleri (ad, yardım, örnek, seçenekler) isteğin dilinde. */
    private static function shown(array $field): array
    {
        foreach (['label', 'help', 'placeholder'] as $key) {
            $field[$key] = MessageCatalog::text((string) $field[$key]);
        }
        $field['options'] = array_map(static fn ($label) => MessageCatalog::text((string) $label), (array) $field['options']);
        if (isset($field['message'])) {
            $field['message'] = MessageCatalog::text((string) $field['message']);
        }

        return $field;
    }

    /**
     * Kaydeder: `{ provider, fallback, values: { <sağlayıcı>: { alan: değer } }, clear: { <sağlayıcı>: [gizli alan] } }`.
     * Verilmeyen alan değişmez; seçili sağlayıcıların zorunlu alanları ve seçenekleri denetlenir.
     */
    public static function save(array $input): array
    {
        $stored = Options::get(self::OPTION, []);
        $stored = is_array($stored) ? $stored : [];
        $s = self::get();
        $key = array_key_exists('provider', $input) ? (string) $input['provider'] : $s['provider'];
        $fallback = array_key_exists('fallback', $input) ? (string) $input['fallback'] : $s['fallback'];
        $errors = [];
        if ($key !== 'off' && SmsProviders::get($key) === null) {
            $errors['provider'] = 'Geçersiz SMS sağlayıcısı.';
        }
        if ($key === 'off') {
            $fallback = 'off';
        } elseif ($fallback !== 'off' && SmsProviders::get($fallback) === null) {
            $errors['fallback'] = 'Geçersiz yedek sağlayıcı.';
        } elseif ($fallback !== 'off' && $fallback === $key) {
            $errors['fallback'] = 'Yedek sağlayıcı birincilden farklı olmalı.';
        }
        if ($errors) {
            throw ValidationException::fields($errors);
        }

        $all = $s['values'];
        $incoming = is_array($input['values'] ?? null) ? $input['values'] : [];
        $clear = is_array($input['clear'] ?? null) ? $input['clear'] : [];
        foreach (array_unique(array_filter([$key, $fallback], static fn ($k) => $k !== 'off')) as $providerKey) {
            $provider = SmsProviders::get($providerKey);
            $values = self::values($provider, $s);
            $given = is_array($incoming[$providerKey] ?? null) ? $incoming[$providerKey] : [];
            $cleared = array_map('strval', (array) ($clear[$providerKey] ?? []));
            foreach ($provider->fields() as $field) {
                $name = $field['key'];
                if (in_array($name, $cleared, true) && $field['type'] === 'secret') {
                    $values[$name] = '';
                } elseif (array_key_exists($name, $given)) {
                    $value = (string) $given[$name];
                    if ($field['type'] === 'secret' && $value === '') {
                        continue;
                    }
                    $value = $field['type'] === 'secret' ? mb_substr($value, 0, 500) : mb_substr(Text::field($value), 0, (int) ($field['max'] ?? 200));
                    if (($field['options'] ?? []) && ! array_key_exists($value, $field['options'])) {
                        $errors["{$providerKey}.{$name}"] = MessageCatalog::format('{label}: geçersiz seçim.', ['label' => MessageCatalog::text($field['label'])]);
                    }
                    $values[$name] = $value;
                }
                if (($field['required'] ?? false) && $field['type'] !== 'secret' && ($values[$name] ?? '') === '') {
                    $errors["{$providerKey}.{$name}"] = isset($field['message'])
                        ? MessageCatalog::text($field['message'])
                        : MessageCatalog::format('{label} gerekli.', ['label' => MessageCatalog::text($field['label'])]);
                }
            }
            $all[$providerKey] = $values;
        }
        if ($errors) {
            throw ValidationException::fields($errors);
        }
        // Gizliler mühürlenerek yazılır; 3.0'ın düz alanları kalkar.
        $sealed = [];
        foreach ($all as $providerKey => $values) {
            $p = SmsProviders::get((string) $providerKey);
            $sealed[$providerKey] = array_map(static fn ($v) => (string) $v, $values);
            foreach ($p ? self::secretKeys($p) : [] as $secret) {
                if (isset($sealed[$providerKey][$secret])) {
                    $sealed[$providerKey][$secret] = Secret::seal($sealed[$providerKey][$secret]);
                }
            }
            if ($p === null) {
                // Kurulu olmayan sağlayıcının saklı değerleri olduğu gibi (zaten mühürlü) korunur.
                $sealed[$providerKey] = (array) ($stored['values'][$providerKey] ?? $values);
            }
        }
        Options::set(self::OPTION, ['provider' => $key, 'fallback' => $fallback, 'values' => $sealed]);

        return self::view();
    }

    /** Sağlayıcının bütün alanları, kayıtlı ya da varsayılan değerleriyle. @return array<string,string> */
    private static function values(SmsProvider $provider, array $s): array
    {
        $saved = $s['values'][$provider->key()] ?? [];
        $out = [];
        foreach ($provider->fields() as $field) {
            $out[$field['key']] = (string) ($saved[$field['key']] ?? ($field['default'] ?? ''));
        }

        return $out;
    }

    /** @return list<string> */
    private static function secretKeys(SmsProvider $provider): array
    {
        return array_values(array_map(static fn ($f) => $f['key'], array_filter($provider->fields(), static fn ($f) => $f['type'] === 'secret')));
    }

    private static function secret(SmsProvider $provider, string $key): bool
    {
        return in_array($key, self::secretKeys($provider), true);
    }

    /** Sağlayıcı gönderemiyorsa nedeni (kapalı, kurulu değil, alanı eksik); hazırsa null. */
    private static function missing(array $s, string $key): ?string
    {
        if ($key === 'off') {
            return 'SMS kapalı: Sistem Ayarları › SMS\'ten bir sağlayıcı seçin.';
        }
        $provider = SmsProviders::get($key);
        if ($provider === null) {
            return MessageCatalog::format('SMS sağlayıcısı "{key}" kurulu değil: geliştirme bilgisayarında `php artisan kodmob:add {key}` (Araç Pazarı › Keşfet), ya da başka bir sağlayıcı seçin.', ['key' => $key]);
        }
        $values = self::values($provider, $s);
        foreach ($provider->fields() as $field) {
            if (($field['required'] ?? false) && ($values[$field['key']] ?? '') === '') {
                return MessageCatalog::format('{provider} {field} eksik (Sistem Ayarları › SMS).', ['provider' => MessageCatalog::text($provider->label()), 'field' => mb_strtolower(MessageCatalog::text($field['label']))]);
            }
        }

        return null;
    }
}
