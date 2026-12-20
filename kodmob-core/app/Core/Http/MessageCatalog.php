<?php

namespace App\Core\Http;

use App\Core\Activity\ActivityCatalog;
use App\Core\Activity\EventGroups;
use App\Core\Extensions\Extensions;
use App\Core\Extensions\ToolManifest;
use App\Core\Hooks\ProvidesCapabilities;
use App\Core\Hooks\ProvidesEvents;
use App\Core\Hooks\ProvidesSettings;
use App\Core\Hooks\ProvidesWidgets;
use App\Core\Modules;
use App\Core\Security\Capability;
use App\Core\Security\Roles;
use App\Core\Sms\NetgsmGateway;
use App\Core\Sms\NetgsmProvider;

/**
 * Sunucunun kullanıcıya giden mesajları, kodlu: her mesajın sabit kodu metninden türer (`km_m_` + 8 hane), çok dilli
 * panel çeviriyi bu kodla bulur (Modules\System\PanelLanguage, frontend-lang.json). Hata yanıtı `message_code`, alan
 * hataları `details.codes` taşır; iş mantığının kodu (`code`, ör. km_brief_not_found) ayrı kalır.
 *
 * Katalog (`resources/messages.json`) koddan üretilir: `php artisan kodmob:messages` uygulamadaki sabit mesajları
 * toplar (DomainException, ValidationException, alan şeması, hata dizileri). İçinde değişken olan mesaj katalogda
 * yoktur ve Türkçe kalır. Katalog güncel değilse MessagesTest düşer.
 *
 * Sunucu çevirir (6.0, K41): mesaj isteğin dilinde döner (UiLanguage, translate). Türkçe kaynaktır; İngilizcesi elle
 * yazılan `resources/messages.en.json`'da (çatının her kodunun İngilizcesi olmalı: core(), PanelLanguageTest), projenin
 * kendi metinlerininki `app/Project/messages.en.json`'da, paketinkiler paketin kendi `messages.en.json`'unda (6.0, K96;
 * `php artisan kodmob:messages --packages` eksikleri boş yazar), içe aktarılan dilinki o dilin kaydında.
 */
final class MessageCatalog
{
    /** @var array<string,string>|null İngilizce (dosyalardan; site verisi değil) */
    private static ?array $english = null;

    public static function code(string $message): string
    {
        return 'km_m_'.hash('crc32b', $message);
    }

    /**
     * Mesaj isteğin dilinde: Türkçede olduğu gibi; başka dilde önce o dilin içe aktarılan çevirisi (varsa), yoksa
     * İngilizcesi. Katalogda olmayan (değişkenli ya da paketin) mesaj olduğu gibi kalır.
     */
    public static function translate(string $code, string $message, ?string $lang = null): string
    {
        $lang ??= UiLanguage::current();
        if ($lang === 'tr' || $message === '') {
            return $message;
        }

        return UiLanguage::imported($lang)[$code] ?? self::english()[$code] ?? $message;
    }

    /**
     * Sunucunun kullanıcıya giden sabit metni (ayar adı, açıklaması, birimi…) isteğin dilinde (K41). Katalogdaki yeri:
     * labels() (modüllerin kayıtlarından).
     */
    public static function text(string $text, ?string $lang = null): string
    {
        return $text === '' ? '' : self::translate(self::code($text), $text, $lang);
    }

    /**
     * " · " ile birleşmiş ad (sayfa düzenleyicinin bölgeleri: "Bütün sayfalar · üstte"): her parçası ayrı çevrilir;
     * katalog da parçaları toplar (frontend()).
     */
    public static function joined(string $text, ?string $lang = null): string
    {
        return implode(' · ', array_map(static fn (string $part) => self::text($part, $lang), explode(' · ', $text)));
    }

    /**
     * Değişkenli metin isteğin dilinde: şablon (`'{count} kayıt'`, `'Durum: {status}'`) katalogdan çevrilir, `{ad}`
     * yerine değer yazılır. Çevirinin çoğulu `|` ile ayrılır ve `count`'a göre seçilir: `"{count} record|{count}
     * records"` (Türkçede tek biçim). Şablon katalogda kodla taranır: değişmez olarak yazılmalı.
     *
     * `$lang` verilmezse isteğin dili; e-posta ve bildirimde alıcınınki verilir.
     *
     * @param  array<string,scalar|null>  $params
     */
    public static function format(string $template, array $params = [], ?string $lang = null): string
    {
        $text = self::text($template, $lang);
        if ($text !== $template && str_contains($text, '|') && array_key_exists('count', $params)) {
            $forms = explode('|', $text, 2);
            // Sayı biçimlenmiş gelebilir ("1.234"): rakamlar okunur.
            $text = (int) preg_replace('/\D/', '', (string) $params['count']) === 1 ? $forms[0] : $forms[1];
        }
        $pairs = [];
        foreach ($params as $key => $value) {
            $pairs['{'.$key.'}'] = (string) $value;
        }

        return strtr($text, $pairs);
    }

    /**
     * Mesajların İngilizcesi: kod → metin. Çatınınki `resources/messages.en.json` (çatı dosyası), projenin kendi
     * metinlerininki (app/Project, projenin modülleri) `app/Project/messages.en.json` (proje dosyası; isteğe bağlı, eksik
     * olan Türkçe kalır).
     *
     * @return array<string,string>
     */
    public static function english(): array
    {
        if (self::$english !== null) {
            return self::$english;
        }
        $out = [];
        // Önce projenin, sonra çatının, en son kurulu paketlerin (aynı metin aynı kod: ilk yazan kalır).
        $files = [app_path('Project/messages.en.json'), resource_path('messages.en.json')];
        foreach (Extensions::loaded() as $tool) {
            $files[] = $tool->dir.'/messages.en.json';
        }
        foreach ($files as $file) {
            $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : [];
            $out += is_array($data) ? array_filter($data, static fn ($v) => is_string($v) && $v !== '') : [];
        }

        return self::$english = $out;
    }

    /** Paket kurulunca ya da kalkınca, testte (İngilizcenin önbelleği). */
    public static function forget(): void
    {
        self::$english = null;
    }

    /**
     * Katalog (resources/messages.json): uygulamanın mesajları ve modüllerinin kayıtlarındaki metinler (çatının bütün
     * modülleri, açık ya da kapalı, ve projenin modülleri: katalog her ortamda aynı). Kurulu paketlerinki packages()'te.
     *
     * @return array<string,string> kod → metin (sıralı)
     */
    public static function framework(): array
    {
        // Projenin hazır rollere verdiği ad ve açıklama (config/project.php `roles`).
        $roles = array_merge(...array_map(static fn ($own) => is_array($own) ? array_values(array_filter([$own['label'] ?? null, $own['description'] ?? null], 'is_string')) : [], array_values((array) config('project.roles', []))));
        $all = self::scan(app_path()) + self::labels(self::instances((array) config('project.modules', []))) + self::registries() + self::texts($roles)
            + self::frontend(true);
        ksort($all);

        return $all;
    }

    /**
     * Yalnızca çatının metinleri (projenin kodu ve modülleri hariç): her birinin İngilizcesi `resources/messages.en.json`'da
     * olmalı (PanelLanguageTest; projede de geçer).
     *
     * @return array<string,string> kod → metin (sıralı)
     */
    public static function core(): array
    {
        $dirs = array_values(array_filter((array) glob(app_path('*'), GLOB_ONLYDIR), static fn ($dir) => basename((string) $dir) !== 'Project'));
        $all = self::scan(...$dirs) + self::labels(self::instances()) + self::registries() + self::frontend(false);
        ksort($all);

        return $all;
    }

    /**
     * Ön yüzün sayfa düzenleyiciye verdiği metinler (kodmob-frontend; katalog geliştirirken üretilir, klasör yoksa
     * boş): blokların adı, açıklaması, alanlarının adı, ipucu ve seçenek adları (`blocks/<ad>/block.json`), blok
     * kategorileri (`vite/blocks.js` CATEGORIES) ve şablonlardaki bölge adları (`zone('…', 'Ad')`; " · " ile
     * birleşmişin parçaları). Profillerden yalnızca başlangıç profili çatınındır; `$profiles` ise projeninkiler de.
     *
     * @return array<string,string>
     */
    private static function frontend(bool $profiles): array
    {
        $root = dirname(base_path()).'/kodmob-frontend';
        if (! is_dir($root.'/src')) {
            return [];
        }
        $texts = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/src', \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $path = str_replace('\\', '/', (string) $file->getPathname());
            if (preg_match('#/src/profiles/([^/]+)/#', $path, $m) && $m[1] !== 'starter' && ! $profiles) {
                continue;
            }
            if ($file->getFilename() === 'block.json') {
                $def = json_decode((string) file_get_contents($path), true);
                if (is_array($def)) {
                    array_push($texts, ...self::blockTexts($def));
                }
            } elseif ($file->getFilename() === 'block-variants.json') {
                // Profilin blok görünümleri: blok → değer → ad (vite/blocks.js applyVariants).
                foreach ((array) json_decode((string) file_get_contents($path), true) as $options) {
                    array_push($texts, ...array_map('strval', array_values((array) $options)));
                }
            } elseif ($file->getExtension() === 'njk' && preg_match_all("/\\bzone\\(\\s*[^)]*?,\\s*'([^']+)'\\s*\\)/", (string) file_get_contents($path), $zones)) {
                foreach ($zones[1] as $label) {
                    array_push($texts, ...explode(' · ', $label));
                }
            }
        }
        $vite = is_file($root.'/vite/blocks.js') ? (string) file_get_contents($root.'/vite/blocks.js') : '';
        // Blok kategorileri ve görünüm alanının adları (CATEGORIES, VARIANT_TEXTS).
        preg_match_all('/(?:CATEGORIES|VARIANT_TEXTS)\s*=\s*\{([^}]*)\}/', $vite, $lists);
        foreach ($lists[1] as $list) {
            preg_match_all("/:\\s*'([^']+)'/", $list, $names);
            array_push($texts, ...$names[1]);
        }

        return self::texts($texts);
    }

    /**
     * Blok tanımının (block.json) panelde görünen metinleri: ad, açıklama, alanların adı ve yardımı, seçeneklerin adı
     * (satır alanında sütunlarınki de). Çatının, profilin ve paketin blokları için aynı.
     *
     * @return list<string>
     */
    private static function blockTexts(array $def): array
    {
        $texts = [(string) ($def['label'] ?? ''), (string) ($def['description'] ?? '')];
        $walk = static function (array $field) use (&$walk, &$texts): void {
            array_push($texts, (string) ($field['label'] ?? ''), (string) ($field['help'] ?? ''));
            foreach ((array) ($field['options'] ?? []) as $option) {
                $texts[] = is_array($option) ? (string) ($option['label'] ?? '') : (string) $option;
            }
            foreach ((array) ($field['columns'] ?? []) as $column) {
                if (is_array($column)) {
                    $walk($column);
                }
            }
        };
        foreach ((array) ($def['fields'] ?? []) as $one) {
            if (is_array($one)) {
                $walk($one);
            }
        }

        return $texts;
    }

    /**
     * Çekirdeğin sabit kayıtlarındaki metinler: çatının yetkileri (adı, grubu; modüllerinki labels()'ta) ve hazır rollerin
     * adı ve açıklaması.
     *
     * @return array<string,string>
     */
    private static function registries(): array
    {
        $texts = ['Proje'];
        foreach (Capability::catalog() as $cap) {
            array_push($texts, $cap['label'], $cap['group']);
        }
        foreach (Roles::BUILT_IN as $role) {
            array_push($texts, $role['label'], $role['description']);
        }
        // İşlem geçmişinin başlıkları (ayrıntıları MessageCatalog::format ile taranır).
        foreach (ActivityCatalog::types() as $type) {
            $texts[] = $type[0];
        }
        // SMS sağlayıcısının hata kodlarının metni (NetGSM: kod → Türkçe açıklama) ve ileti türleri (İYS seçenekleri).
        array_push($texts, ...array_values(NetgsmGateway::ERRORS), ...array_values(NetgsmProvider::IYS_FILTERS));
        $texts[] = EventGroups::OTHER_LABEL;
        foreach (EventGroups::GROUPS as $group) {
            $texts[] = $group['label'];
        }
        // Çatının modüllerinin adı ve açıklaması (`kodmob-tool.json`; Araçlar).
        foreach (Modules::framework() as $module) {
            array_push($texts, $module->label, $module->description);
        }

        return self::texts($texts);
    }

    /**
     * Metin listesi → kod → metin (harf içermeyenler atlanır).
     *
     * @param  list<string>  $texts
     * @return array<string,string>
     */
    private static function texts(array $texts): array
    {
        $out = [];
        foreach ($texts as $text) {
            if (preg_match('/\p{L}{2}/u', $text)) {
                $out[self::code($text)] = $text;
            }
        }
        ksort($out);

        return $out;
    }

    /**
     * Çatının bütün modülleri (açık ya da kapalı) ve verilen sınıflar, örnek olarak.
     *
     * @param  list<string>  $more
     * @return list<object>
     */
    private static function instances(array $more = []): array
    {
        $classes = [...array_map(static fn ($module) => $module->class, array_values(Modules::framework())), ...$more];

        return array_values(array_map(static fn (string $class) => new $class, array_filter($classes, 'class_exists')));
    }

    /**
     * Modüllerin kayıtlarındaki kullanıcıya görünen metinler (6.0, K41): ayarın adı, grubu, açıklaması, birimi ve seçenek
     * adları; yetkinin adı ve grubu. Koddaki mesajlar gibi taranmaz, tanımlardan okunur (çoğu değişken ya da adlı
     * değişkenle yazılır).
     *
     * @param  iterable<object>  $modules
     * @return array<string,string> kod → metin (sıralı)
     */
    public static function labels(iterable $modules): array
    {
        $texts = [];
        foreach ($modules as $module) {
            if ($module instanceof ProvidesSettings) {
                foreach ($module->settings() as $definition) {
                    array_push($texts, $definition->label, $definition->group, $definition->help, $definition->unit, ...array_map('strval', array_values($definition->options)));
                }
            }
            if ($module instanceof ProvidesCapabilities) {
                foreach ($module->capabilities() as $cap) {
                    array_push($texts, $cap['label'], (string) ($cap['group'] ?? ''));
                }
            }
            if ($module instanceof ProvidesEvents) {
                foreach ($module->events() as $event) {
                    $texts[] = $event[0];
                }
            }
            if ($module instanceof ProvidesWidgets) {
                foreach ($module->widgets() as $widget) {
                    array_push($texts, $widget['label'], (string) ($widget['description'] ?? ''), (string) ($widget['link']['label'] ?? ''));
                }
            }
        }

        return self::texts($texts);
    }

    /**
     * Kurulu paketlerin mesajları (kodmob-core/extensions/<anahtar>/php): çalışırken taranır, çatının kataloğuna eklenir
     * (çok dilli panelin çeviri dosyası).
     *
     * @return array<string,string> kod → mesaj (sıralı)
     */
    public static function packages(): array
    {
        $all = [];
        foreach (Extensions::loaded() as $tool) {
            $all += self::package($tool);
        }
        ksort($all);

        return $all;
    }

    /**
     * Tek paketin metinleri: kodundaki mesajlar, modül kayıtlarının adları, tanımının metinleri (ad, açıklama,
     * sayfaların adı, rehberi ve ipucu, site sayfalarının bölge adları) ve bloklarının tanımı (1.7: ad, açıklama, alan
     * adları ve seçenekleri; sayfa düzenleyici kişinin dilinde gösterir). Paketin `messages.en.json`'u bunların
     * İngilizcesidir (K96).
     *
     * @return array<string,string> kod → mesaj (sıralı)
     */
    public static function package(ToolManifest $tool): array
    {
        $class = $tool->moduleClass();
        $names = [$tool->data['label'], $tool->data['description']];
        foreach ($tool->panelPages as $page) {
            // Dil → metin verilen ad (`labels`) çevirisini taşır; katalogda yalnızca düz metin ad.
            $names = [...$names, isset($page['labels']) ? '' : (string) $page['label'], (string) ($page['guide'] ?? ''), (string) ($page['hint'] ?? '')];
        }
        foreach ($tool->appPages as $page) {
            $names[] = count($page['label']) === 1 ? (string) $page['label']['tr'] : '';
        }
        foreach ($tool->sitePages as $route) {
            foreach ((array) ($route['zones'] ?? []) as $zone) {
                if (is_array($zone) && is_string($zone['label'] ?? null)) {
                    array_push($names, ...explode(' · ', $zone['label']));
                }
            }
        }
        foreach (glob($tool->dir.'/blocks/*/block.json') ?: [] as $file) {
            $def = json_decode((string) file_get_contents($file), true);
            if (is_array($def)) {
                array_push($names, ...self::blockTexts($def));
            }
        }
        $all = (is_dir($tool->dir.'/php') ? self::scan($tool->dir.'/php') : [])
            + (class_exists($class) ? self::labels([new $class]) : [])
            + self::texts(array_values(array_filter($names, 'is_string')));
        ksort($all);

        return $all;
    }

    /** @return array<string,string> kod → mesaj (sıralı) */
    public static function scan(string ...$dirs): array
    {
        $patterns = [
            // new DomainException('kod', 'mesaj'  ·  ValidationException::field('alan', 'mesaj'
            "/new (?:\\w+)?Exception\\(\\s*'[^']*'\\s*,\\s*('(?:[^'\\\\]|\\\\.)*')/",
            "/Exception::field\\(\\s*'[^']*'\\s*,\\s*('(?:[^'\\\\]|\\\\.)*'|\"[^\"\$]*\")/",
            // [durum, 'km_kod', 'mesaj'] (ErrorRenderer) ve benzerleri: kod değişmezinin hemen ardındaki mesaj
            "/'km_[a-z0-9_]+'\\s*,\\s*('(?:[^'\\\\]|\\\\.)*')/",
            // MessageCatalog::text(…) ile yanıtta çevrilen sabit metin  ·  capabilityLabel()'ın döndürdüğü sabit metin
            "/MessageCatalog::(?:text|format)\\(\\s*('(?:[^'\\\\]|\\\\.)*')/",
            "/function capabilityLabel\\(\\): string\\s*\\{\\s*return ('(?:[^'\\\\]|\\\\.)*');/",
            // adını ya da açıklamasını sabit döndüren tanım (SMS sağlayıcısı: label(), help())
            "/function (?:label|help|description)\\(\\): string\\s*\\{\\s*return ('(?:[^'\\\\]|\\\\.)*');/",
            // okuyanın dilinde sonra kurulacak kalıp (Translatable::of; bildirimler)
            "/Translatable::of\\(\\s*('(?:[^'\\\\]|\\\\.)*')/",
            // içerik türünün labels()'ı (çoğul, tekil): ikisi de
            "/function labels\\(\\): array\\s*\\{\\s*return \\[('(?:[^'\\\\]|\\\\.)*'),/",
            "/function labels\\(\\): array\\s*\\{\\s*return \\['(?:[^'\\\\]|\\\\.)*',\\s*('(?:[^'\\\\]|\\\\.)*')\\]/",
            // Tanım dizilerinin adı, yardımı, bölümü, örneği: içerik türünün alanları (Fields::schema), işlem geçmişinin
            // kayıt türleri (History\SubjectLinks), Sıradaki adımlar (ProvidesSteps), SMS sağlayıcısının alanları…;
            // yanıtın ve alanın mesajı ('message' => …)
            "/'(?:label|help|section|placeholder|message)' => ('(?:[^'\\\\]|\\\\.)*')/",
            "/'hint' => ('(?:[^'\\\\]|\\\\.)*'),/",
            // modülün İşlem Geçmişi sekmesinin adı (EventGroups'un define'ında ikinci değişken)
            "/EventGroups::define\\(\\s*'[^']*',\\s*('(?:[^'\\\\]|\\\\.)*')/",
            // Field::string('mesaj')  ·  Field::enum(fn, 'mesaj')
            "/Field::\\w+\\(\\s*('(?:[^'\\\\]|\\\\.)*')/",
            // alanın hazır mesajı (Core\Http\Field: verilmezse)
            "/\\\$this->message \\?: ('(?:[^'\\\\]|\\\\.)*')/",
            "/Field::enum\\([^,]+,\\s*('(?:[^'\\\\]|\\\\.)*')/",
            // \$errors['alan'] = 'mesaj';  ·  ValidationException::fields(['alan' => 'mesaj'
            "/\\\$errors\\[[^\\]]+\\]\\s*=\\s*('(?:[^'\\\\]|\\\\.)*'|\"[^\"\$]*\")\\s*;/",
            "/::fields\\(\\[\\s*'[^']*'\\s*=>\\s*('(?:[^'\\\\]|\\\\.)*')/",
            // paket tanımının bölüm okuyucusu (Core\Extensions\Manifest): [[], 'mesaj'] = [boş değer, hata]
            "/\\[\\[\\],\\s*('(?:[^'\\\\]|\\\\.)*')\\]/",
        ];
        $messages = [];
        $files = new \AppendIterator;
        foreach ($dirs as $dir) {
            $files->append(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)));
        }
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            // Yorumlar taranmaz: belgedeki örnek ('label' => 'Panelde aç') kataloğa girmesin.
            $source = self::withoutComments((string) file_get_contents($file->getPathname()));
            foreach ([...$patterns, ...self::errorArrays($source)] as $pattern) {
                preg_match_all($pattern, $source, $m);
                foreach (array_merge(...array_slice($m, 1)) as $literal) {
                    $text = self::literal($literal);
                    if ($text !== null && preg_match('/\p{L}{2}/u', $text) && ! str_contains($text, '{$') && ! str_contains($text, '{{')) {
                        $messages[self::code($text)] = $text;
                    }
                }
            }
        }
        ksort($messages);

        return $messages;
    }

    /**
     * Alan hatası dizisi (1.7): dosyada `Schema::fail($x)` ya da `ValidationException::fields($x)` ile gönderilen her
     * dizinin (adı ne olursa olsun, ör. paketin `$hatalar`'ı) `$x['alan'] = 'mesaj';` ve `$x[…] = koşul ? 'a' : 'b';`
     * atamaları. `$errors` zaten kalıpta.
     *
     * @return list<string> düzenli ifadeler (yakalanan grup mesajın değişmezi)
     */
    private static function errorArrays(string $source): array
    {
        preg_match_all('/(?:Schema::fail|ValidationException::fields)\(\s*\$(\w+)/', $source, $m);
        $literal = "('(?:[^'\\\\]|\\\\.)*'|\"[^\"\$]*\")";
        $out = [];
        foreach (array_unique(array_diff($m[1], ['errors'])) as $name) {
            $out[] = "/\\\${$name}\\[[^\\]]+\\]\\s*=\\s*{$literal}\\s*;/";
            $out[] = "/\\\${$name}\\[[^\\]]+\\]\\s*=\\s*[^;?]+\\?\\s*{$literal}\\s*:\\s*{$literal}\\s*;/";
        }

        return $out;
    }

    /** PHP kaynağı, yorumları boşluğa çevrilmiş. */
    private static function withoutComments(string $source): string
    {
        $out = '';
        foreach (token_get_all($source) as $token) {
            $out .= is_array($token) ? (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? ' ' : $token[1]) : $token;
        }

        return $out;
    }

    /** PHP dizgi değişmezi → metin (değişkenli çift tırnak null). */
    private static function literal(string $literal): ?string
    {
        if ($literal === '' || strlen($literal) < 3) {
            return null;
        }
        if ($literal[0] === '"') {
            return str_contains($literal, '$') ? null : stripcslashes(substr($literal, 1, -1));
        }

        return str_replace(["\\'", '\\\\'], ["'", '\\'], substr($literal, 1, -1));
    }
}
