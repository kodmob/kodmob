<?php

namespace App\Modules\System;

use App\Core\Exceptions\ValidationException;
use App\Core\Http\MessageCatalog;
use App\Core\Http\UiLanguage;
use App\Core\Support\Clock;
use App\Core\Support\Options;
use App\Core\Support\PanelUrl;
use App\Core\Support\Paths;

/**
 * Çok dilli panel: panelin bütün metinleri ve sunucunun mesajları tek dosyayla (frontend-lang.json) başka dile geçer.
 *
 * - Katalog: arayüzün anahtarlı sözlüğü derlemeden (`km-panel-strings.json`: anahtar → { tr, en };
 *   kodmob-frontend/vite/panel-strings.js, kaynağı src/shell/lang/) ve sunucunun kodlu mesajları
 *   (`resources/messages.json`, `php artisan kodmob:messages`; kurulu paketlerinki çalışırken taranır).
 * - Dışa aktar: seçilen dilin dosyası; her kayıtta Türkçesi ve İngilizcesi, çevrilmiş olanların `text`'i dolu.
 *   Doldurulan dosya içe aktarılınca dil kurulur ya da güncellenir. Türkçe kaynaktır, içe aktarılmaz.
 * - Ön yüz çevirileri çatının sözlüğünün (yoksa İngilizcenin) üstüne yazar (src/shell/i18n.js); boş kalan anahtar
 *   İngilizce kalır. Sunucunun mesajlarını sunucu çevirir (6.0, K41): içe aktarılan dilin `messages` kısmı isteğin dili
 *   o olunca kullanılır (Core\Http\UiLanguage, MessageCatalog::translate); boş kalan mesaj İngilizce gider.
 * - Eski biçim (`kodmob-panel-lang/1`, 6.0 öncesi: Türkçe metin → çeviri) de içe aktarılır: Türkçe metin sözlükteki
 *   anahtarına (aynı metnin bütün anahtarlarına) eşlenir. Eski biçimde saklanmış dil okunurken bir kez dönüştürülür.
 * - Diller kurulumun tamamınındır (Options::SHARED): alt projeler ana projeninkini kullanır. Kişi dilini kullanıcı menüsünden
 *   seçer (UserPreferences `panel_language`).
 */
final class PanelLanguage
{
    public const OPTION = UiLanguage::OPTION;

    public const FORMAT = 'kodmob-panel-lang/2';

    /** 6.0 öncesinin biçimi: `strings` Türkçe metin → çeviri. */
    public const OLD_FORMAT = 'kodmob-panel-lang/1';

    /**
     * Çatıyla gelen arayüz dilleri (6.0, K24): anahtarlı sözlük (kodmob-frontend/src/shell/lang/) ikisinde tam. İngilizce
     * için de dosya içe aktarılabilir: çevirileri çatınınkinin üstüne yazar.
     */
    public const BUILT_IN = UiLanguage::BUILT_IN;

    private const CODE = '/^[a-z]{2}(-[a-z]{2})?$/';

    private const KEY = '/^[A-Za-z0-9_-]+(\.[A-Za-z0-9_-]+){0,8}$/';

    /** Çoğul biçimlerin adları (Intl.PluralRules). */
    private const PLURAL = ['zero', 'one', 'two', 'few', 'many', 'other'];

    /** @return array{strings:array<string,array{tr:string|array<string,string>,en:string|array<string,string>}>,messages:array<string,string>} */
    public static function catalog(): array
    {
        $messages = (is_file($path = resource_path('messages.json')) ? (array) json_decode((string) file_get_contents($path), true) : []) + MessageCatalog::packages();

        return ['strings' => self::strings(), 'messages' => array_filter($messages, 'is_string')];
    }

    /**
     * Derlemenin anahtarlı sözlüğü: anahtar → { tr, en }. Eski derlemenin listesi (Türkçe metinler) sayılmaz.
     *
     * @return array<string,array{tr:string|array<string,string>,en:string|array<string,string>}>
     */
    private static function strings(): array
    {
        $file = Paths::siteRoot().'/km-panel-strings.json';
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        $strings = is_array($data['strings'] ?? null) && ! array_is_list($data['strings']) ? $data['strings'] : [];

        $strings = array_filter($strings, static fn ($entry, $key) => is_string($key) && is_array($entry) && isset($entry['tr']), ARRAY_FILTER_USE_BOTH);

        return array_map(static fn (array $entry) => ['tr' => $entry['tr'], 'en' => $entry['en'] ?? $entry['tr']], $strings);
    }

    /** @return array<string,array{name:string,strings:array<string,string|array<string,string>>,messages:array<string,string>,keyed?:bool,updated_at?:string}> */
    public static function all(): array
    {
        $stored = Options::get(self::OPTION, []);
        if (! is_array($stored)) {
            return [];
        }
        // Eski biçimde saklanmış dil (Türkçe metin → çeviri): bir kez anahtarlara dönüştürülür.
        $old = array_filter($stored, static fn ($lang) => is_array($lang) && empty($lang['keyed']));
        if ($old !== [] && self::strings() !== []) {
            foreach ($old as $code => $lang) {
                $stored[$code]['strings'] = self::fromTurkish((array) ($lang['strings'] ?? []));
                $stored[$code]['keyed'] = true;
            }
            Options::set(self::OPTION, $stored);
        }

        return $stored;
    }

    /** Panelde seçilebilen diller: çatıyla gelenler (Türkçe, İngilizce) önce, içe aktarılanlar sonra. @return list<array{code:string,name:string}> */
    public static function choices(): array
    {
        $out = [];
        foreach (self::BUILT_IN as $code => $name) {
            $out[] = ['code' => $code, 'name' => $name];
        }
        foreach (self::all() as $code => $lang) {
            if (! isset(self::BUILT_IN[$code])) {
                $out[] = ['code' => (string) $code, 'name' => (string) $lang['name']];
            }
        }

        return $out;
    }

    /** Kişinin arayüz dili: seçtiği dil kuruluysa o, değilse yönetimin dili (sitenin varsayılan dilinden, K24). */
    public static function preferred(mixed $stored): string
    {
        $code = is_string($stored) ? $stored : '';

        return $code !== '' && self::exists($code) ? $code : PanelUrl::locale();
    }

    /** Yönetim listesi: dil, çevrilmiş / toplam. */
    public static function summary(): array
    {
        $catalog = self::catalog();
        $total = count($catalog['strings']) + count($catalog['messages']);
        $rows = [];
        foreach (self::all() as $code => $lang) {
            $done = count(array_intersect_key($lang['strings'], $catalog['strings'])) + count(array_intersect_key($lang['messages'], $catalog['messages']));
            $rows[] = ['code' => (string) $code, 'name' => (string) $lang['name'], 'translated' => $done, 'total' => $total, 'updated_at' => $lang['updated_at'] ?? null];
        }

        return ['languages' => $rows, 'total' => $total, 'strings' => count($catalog['strings']), 'messages' => count($catalog['messages'])];
    }

    /** Ön yüzün sözlüğü (src/shell/i18n.js): çeviriler anahtar ağacı olarak, sunucu mesajları kodlarıyla. */
    public static function dictionary(string $code): array
    {
        $lang = self::all()[$code] ?? null;

        return ['code' => $code, 'strings' => (object) self::tree($lang['strings'] ?? []), 'messages' => (object) ($lang['messages'] ?? [])];
    }

    /** frontend-lang.json: katalogdaki her metin, Türkçesi ve İngilizcesiyle; varsa çevirisi `text`'te. */
    public static function export(string $code, string $name = ''): array
    {
        $code = strtolower(trim($code));
        if (! preg_match(self::CODE, $code) || $code === 'tr') {
            throw ValidationException::field('code', 'Dil kodu iki harf olmalı (ör. en, de, ar); Türkçe kaynak dildir.');
        }
        $catalog = self::catalog();
        $lang = self::all()[$code] ?? ['name' => '', 'strings' => [], 'messages' => []];
        $strings = [];
        foreach ($catalog['strings'] as $key => $entry) {
            $strings[$key] = ['tr' => $entry['tr'], 'en' => $entry['en'], 'text' => $lang['strings'][$key] ?? ''];
        }
        $messages = [];
        foreach ($catalog['messages'] as $key => $text) {
            $messages[$key] = ['tr' => $text, 'text' => (string) ($lang['messages'][$key] ?? '')];
        }

        return [
            'format' => self::FORMAT,
            'language' => $code,
            'name' => trim($name) !== '' ? trim($name) : ($lang['name'] ?: strtoupper($code)),
            'help' => 'Her "strings" ve "messages" kaydının "text" alanına çevirisini yazın ("tr" Türkçesi, "en" İngilizcesi); boş bırakılan İngilizce kalır. Çoğul biçimli metinde ("one", "other") her biçimi yazın, {…} yer tutucularını değiştirmeyin. Dosyayı Sistem Ayarları › Panel dili › İçe aktar ile yükleyin.',
            'strings' => (object) $strings,
            'messages' => (object) $messages,
        ];
    }

    /** İçe aktarır (dil yoksa kurar, varsa günceller): boş çeviriler atlanır. @return array{code:string,name:string,strings:int,messages:int} */
    public static function import(mixed $data): array
    {
        $format = is_array($data) ? ($data['format'] ?? '') : '';
        if ($format !== self::FORMAT && $format !== self::OLD_FORMAT) {
            throw ValidationException::field('file', 'Bu dosya bir panel dili dosyası değil (frontend-lang.json bekleniyor).');
        }
        $code = strtolower(trim((string) ($data['language'] ?? '')));
        if (! preg_match(self::CODE, $code) || $code === 'tr') {
            throw ValidationException::field('file', 'Dosyadaki dil kodu geçersiz (ör. en, de); Türkçe kaynak dildir.');
        }
        $name = mb_substr(trim((string) ($data['name'] ?? '')), 0, 40) ?: strtoupper($code);
        $strings = [];
        foreach ((array) ($data['strings'] ?? []) as $key => $entry) {
            $text = self::clean(is_array($entry) && array_key_exists('text', $entry) ? $entry['text'] : $entry);
            if ($text !== null && is_string($key) && ($format === self::OLD_FORMAT ? mb_strlen($key) <= 400 : preg_match(self::KEY, $key))) {
                $strings[$key] = $text;
            }
        }
        if ($format === self::OLD_FORMAT) {
            $strings = self::fromTurkish($strings);
        }
        $messages = [];
        foreach ((array) ($data['messages'] ?? []) as $key => $entry) {
            $text = is_array($entry) ? ($entry['text'] ?? '') : $entry;
            if (is_string($key) && preg_match('/^km_[a-z0-9_]{1,80}$/', $key) && is_string($text) && trim($text) !== '' && mb_strlen($text) <= 800) {
                $messages[$key] = trim($text);
            }
        }
        if (! $strings && ! $messages) {
            throw ValidationException::field('file', 'Dosyada çevrilmiş metin yok.');
        }
        $all = self::all();
        $all[$code] = ['name' => $name, 'strings' => $strings, 'messages' => $messages, 'keyed' => true, 'updated_at' => Clock::local(Clock::now())];
        Options::set(self::OPTION, $all);

        return ['code' => $code, 'name' => $name, 'strings' => count($strings), 'messages' => count($messages)];
    }

    public static function remove(string $code): void
    {
        $all = self::all();
        unset($all[$code]);
        Options::set(self::OPTION, $all);
    }

    public static function exists(string $code): bool
    {
        return isset(self::BUILT_IN[$code]) || isset(self::all()[$code]);
    }

    /** Çeviri: dolu metin ya da çoğul biçimleri (`{ one, other }`); boş ya da bozuksa null. @return string|array<string,string>|null */
    private static function clean(mixed $text): string|array|null
    {
        if (is_string($text)) {
            $text = trim($text);

            return $text !== '' && mb_strlen($text) <= 800 ? $text : null;
        }
        if (! is_array($text) || ! isset($text['other']) || array_diff(array_keys($text), self::PLURAL) !== []) {
            return null;
        }
        $forms = [];
        foreach ($text as $form => $value) {
            if (! is_string($value) || trim($value) === '' || mb_strlen($value) > 800) {
                return null;
            }
            $forms[$form] = trim($value);
        }

        return $forms;
    }

    /**
     * Eski biçim (Türkçe metin → çeviri) → anahtar → çeviri: Türkçesi aynı olan her anahtara. Sözlükte karşılığı
     * olmayan metin düşer.
     *
     * @param  array<string,string|array<string,string>>  $old
     * @return array<string,string|array<string,string>>
     */
    private static function fromTurkish(array $old): array
    {
        $keys = [];
        foreach (self::strings() as $key => $entry) {
            if (is_string($entry['tr'])) {
                $keys[preg_replace('/\s+/u', ' ', trim($entry['tr']))][] = $key;
            }
        }
        $out = [];
        foreach ($old as $source => $text) {
            foreach ($keys[preg_replace('/\s+/u', ' ', trim((string) $source))] ?? [] as $key) {
                $out[$key] = $text;
            }
        }

        return $out;
    }

    /** `a.b.c` → ['a' => ['b' => ['c' => …]]]; çakışan yol (yaprağın altı) atlanır. */
    private static function tree(array $flat): array
    {
        $tree = [];
        foreach ($flat as $key => $value) {
            $node = &$tree;
            $parts = explode('.', (string) $key);
            $last = array_pop($parts);
            foreach ($parts as $part) {
                if (isset($node[$part]) && ! self::branch($node[$part])) {
                    unset($node);

                    continue 2;
                }
                $node[$part] ??= [];
                $node = &$node[$part];
            }
            if (! isset($node[$last]) || ! self::branch($node[$last])) {
                $node[$last] = $value;
            }
            unset($node);
        }

        return $tree;
    }

    /** Ağacın dalı mı (çoğul biçimler nesnesi yapraktır). */
    private static function branch(mixed $node): bool
    {
        return is_array($node) && ($node === [] || array_diff(array_keys($node), self::PLURAL) !== []);
    }
}
