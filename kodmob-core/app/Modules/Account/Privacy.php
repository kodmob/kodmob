<?php

namespace App\Modules\Account;

use App\Core\Content\Fields;
use App\Core\Exceptions\ValidationException;
use App\Core\Http\MessageCatalog;
use App\Modules\Auth\Models\User;

/**
 * Hesabım › Gizlilik (6.0, K59): herkese açık profil açık mı, arama motorlarına açık mı, alan başına açıklık ve profilin
 * değerleri. Değerler `users.profile`, ayarlar `users.privacy`'de (JSON). Herkese açık profil sayfası (`/uye/:ad`,
 * PublicProfile) bunları okur; e-posta hiçbir zaman görünmez. Profil varsayılan açık, yönetime girebilen kişininki kapalı.
 *
 * Alanlar: çatının "Hakkında"sı ve projenin alanları (`config/project.php` → `member_fields`; içerik türlerinin alan
 * biçimi, türler `TYPES`). Site üyeliği paketinin kaydı düz biçimdeydi ({alan: açık mı}); okunurken alan açıklığı sayılır
 * (taşınan üyeler, 3b).
 */
final class Privacy
{
    /** Profilde olabilecek alan türleri. */
    public const TYPES = ['text', 'textarea', 'url', 'int', 'select', 'multiselect', 'bool', 'date'];

    /** Alanlara ek olarak açıklığı seçilen bilgiler (değeri hesapta). */
    private const EXTRA = ['phone'];

    /**
     * Profil alanları: `public` kişi seçmeden önceki açıklık.
     *
     * @return array<string,array<string,mixed>>
     */
    public static function fields(): array
    {
        $fields = ['about' => ['type' => 'textarea', 'label' => 'Hakkında', 'max' => 1000, 'public' => true]];
        foreach ((array) config('project.member_fields', []) as $name => $field) {
            if (is_string($name) && preg_match('/^[a-z][a-z0-9_]{0,39}$/', $name) && $name !== 'phone' && is_array($field) && in_array($field['type'] ?? '', self::TYPES, true)) {
                $fields[$name] = $field + ['label' => $name, 'public' => false];
            }
        }

        return $fields;
    }

    /**
     * Hesabım › Gizlilik'in verisi.
     *
     * @return array{profile:bool,searchable:bool,visible:array<string,bool>,values:array<string,mixed>,fields:list<array<string,mixed>>,has_phone:bool}
     */
    public static function of(User $user): array
    {
        $settings = self::settings($user);
        $values = self::decode($user->profile ?? null);
        $fields = self::fields();

        return [
            'profile' => $settings['profile'],
            'searchable' => $settings['searchable'],
            'visible' => $settings['visible'],
            'values' => array_intersect_key($values + array_map(static fn (array $f) => Fields::blank($f), $fields), $fields),
            'fields' => Fields::schema($fields),
            'has_phone' => (string) $user->phone !== '',
        ];
    }

    /**
     * Ayarlar (okuyan herkes için; profil sayfası da).
     *
     * @return array{profile:bool,searchable:bool,visible:array<string,bool>}
     */
    public static function settings(User $user): array
    {
        $saved = self::decode($user->privacy ?? null);
        // Düz biçim (Site üyeliği paketi): yalnızca alanların açıklığı.
        $visible = is_array($saved['visible'] ?? null) ? $saved['visible'] : $saved;
        $out = ['phone' => (bool) ($visible['phone'] ?? false)];
        foreach (self::fields() as $name => $field) {
            $out[$name] = (bool) ($visible[$name] ?? $field['public']);
        }

        return [
            // Yönetime girebilen kişinin profili kendisi açana dek kapalı (kullanıcı adı giriş adıdır).
            'profile' => (bool) ($saved['profile'] ?? ! $user->canAccessPanel()),
            'searchable' => (bool) ($saved['searchable'] ?? true),
            'visible' => $out,
        ];
    }

    /** @param array<string,mixed> $input profile?, searchable?, visible?, values? */
    public static function save(User $user, array $input): void
    {
        $settings = self::settings($user);
        foreach (['profile', 'searchable'] as $key) {
            if (array_key_exists($key, $input)) {
                $settings[$key] = (bool) $input[$key];
            }
        }
        $fields = self::fields();
        if (is_array($input['visible'] ?? null)) {
            foreach ([...array_keys($fields), ...self::EXTRA] as $name) {
                if (array_key_exists($name, $input['visible'])) {
                    $settings['visible'][$name] = (bool) $input['visible'][$name];
                }
            }
        }
        $values = self::decode($user->profile ?? null);
        if (is_array($input['values'] ?? null)) {
            $errors = [];
            foreach ($fields as $name => $field) {
                if (array_key_exists($name, $input['values'])) {
                    $values[$name] = Fields::clean($field, $input['values'][$name]);
                    if ($name === 'about' && is_string($values[$name])) {
                        $values[$name] = mb_substr($values[$name], 0, (int) $field['max']);
                    }
                }
                if (! empty($field['required']) && Fields::isEmpty($values[$name] ?? null)) {
                    $errors['values.'.$name] = MessageCatalog::format('{label} gerekli.', ['label' => MessageCatalog::text((string) $field['label'])]);
                }
            }
            if ($errors) {
                throw ValidationException::fields($errors);
            }
        }
        $user->privacy = ['profile' => $settings['profile'], 'searchable' => $settings['searchable'], 'visible' => $settings['visible']];
        $values = array_intersect_key($values, $fields);
        $user->profile = $values ?: null;
        $user->save();
        PublicProfile::forget((int) $user->id);
    }

    /** @return array<string,mixed> */
    private static function decode(mixed $raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }
        $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;

        return is_array($data) ? $data : [];
    }
}
