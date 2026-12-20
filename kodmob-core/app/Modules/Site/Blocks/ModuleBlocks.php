<?php

namespace App\Modules\Site\Blocks;

use App\Core\Extensions\Extensions;
use App\Core\Extensions\ToolManifest;
use App\Core\Support\SiteManifest;
use App\Modules\System\ExtensionAssetsController;

/**
 * Modüllerin blokları, çalışma anında (docs/modul-sozlesmesi-raporu.md M3; derlemedeki eşi kodmob-frontend/vite/blocks.js).
 * Modül kurulunca blokları sayfa düzenleyicide görünür; sitenin derlemesi gerekmez.
 *
 *   <modül>/blocks/<ad>/block.json    etiket, açıklama, kategori, ikon, alanlar, library, needs, scope (biçim derlemedekiyle aynı)
 *   <modül>/blocks/<ad>/block.html    şablon (Template; satır içi stil ve betik yok)
 *   <modül>/blocks/<ad>/block.css     (isteğe bağlı) sitede blok sayfadaysa <head>'e bağlanır
 *   <modül>/blocks/<ad>/block.js      (isteğe bağlı) `init(el)`; blok sayfadaysa iner (src/blocks/index.js)
 *   <modül>/blocks/<ad>/preview.webp  (isteğe bağlı; png, jpg, svg) Keşfet ve düzenleyicideki küçük resim
 *   <modül>/i18n/<dil>.json           modülün sözlüğü: varsayılan metinde `@anahtar.yolu`
 *
 * Varsayılan metin düz (her dilde aynı), dil nesnesi (`{"tr": "…", "en": "…"}`) ya da sözlük başvurusu (`@x.y`; `@@`
 * düz `@`). Bozuk blok yüklenmez, nedeni `problems()`'te (Araç Pazarı). Derlemenin bloğuyla aynı adlı modül bloğu
 * alınmaz (çatının ve temanın bloğu önce gelir). Bloğun `module`'ü modülün anahtarıdır: modül kapalıyken görünmez.
 */
final class ModuleBlocks
{
    public const FIELD_TYPES = ['text', 'textarea', 'html', 'link', 'bool', 'int', 'select', 'icon', 'image', 'rows'];

    public const CATEGORIES = ['section', 'content', 'animation', 'commerce', 'entry', 'panel'];

    private const COLUMN_TYPES = ['text', 'textarea', 'link', 'bool', 'int', 'select', 'icon', 'image'];

    private const TEXT_TYPES = ['text', 'textarea', 'html'];

    private const NAME = '/^[a-z][a-z0-9-]{1,40}$/';

    private const FIELD_NAME = '/^[a-zA-Z][a-zA-Z0-9]{0,40}$/';

    private const LOCALE = '/^[a-z]{2}(-[A-Za-z]{2,4})?$/';

    private const PREVIEWS = ['webp', 'png', 'jpg', 'svg'];

    /**
     * Klasör → okunmuş bloklar (tanım, şablon, dosyalar) ve sorunlar; değişme zamanıyla anahtarlı, siteye bağlı değil.
     *
     * @var array<string,array{blocks:array<string,array>,problems:array<string,string>}>
     */
    private static array $read = [];

    /**
     * Yüklü modüllerin blokları, sunucunun blok biçiminde (BlockLibrary; defaults bu sitenin dillerinde çözülmüş).
     * `$taken`: derlemedeki blok adları (onlar önce gelir).
     *
     * @param  array<string,mixed>  $taken
     * @return array<string,array<string,mixed>>
     */
    public static function blocks(array $taken = []): array
    {
        $out = [];
        foreach (Extensions::loaded() as $key => $tool) {
            foreach (self::read($tool)['blocks'] as $name => $block) {
                if (isset($taken[$name]) || isset($out[$name])) {
                    continue;
                }
                $out[$name] = self::entry($key, $tool, $name, $block);
            }
        }

        return $out;
    }

    /**
     * Yüklenemeyen bloklar ve nedenleri (`<modül>/<blok>` → neden).
     *
     * @param  array<string,mixed>  $taken
     * @return array<string,string>
     */
    public static function problems(array $taken = []): array
    {
        $out = [];
        $seen = [];
        foreach (Extensions::loaded() as $key => $tool) {
            $read = self::read($tool);
            foreach ($read['problems'] as $name => $problem) {
                $out["{$key}/{$name}"] = $problem;
            }
            foreach (array_keys($read['blocks']) as $name) {
                if (isset($taken[$name]) || isset($seen[$name])) {
                    $out["{$key}/{$name}"] = "Aynı adlı blok zaten var ({$name}); modülün bloğu yüklenmedi.";
                }
                $seen[$name] = true;
            }
        }

        return $out;
    }

    /** @return array{blocks:array<string,array>,problems:array<string,string>} */
    private static function read(ToolManifest $tool): array
    {
        $dir = $tool->dir.'/blocks';
        if (! is_dir($dir)) {
            return ['blocks' => [], 'problems' => []];
        }
        $id = $dir.'|'.$tool->data['version'].'|'.(int) filemtime($dir);
        if (isset(self::$read[$id])) {
            return self::$read[$id];
        }
        $blocks = $problems = [];
        $folders = glob($dir.'/*', GLOB_ONLYDIR) ?: [];
        sort($folders);
        foreach ($folders as $folder) {
            $name = basename($folder);
            if (! is_file($folder.'/block.json')) {
                continue;
            }
            $def = json_decode((string) file_get_contents($folder.'/block.json'), true);
            $template = is_file($folder.'/block.html') ? trim((string) file_get_contents($folder.'/block.html')) : null;
            $problem = self::problem($name, $def, $template);
            if ($problem !== null) {
                $problems[$name] = $problem;

                continue;
            }
            $preview = null;
            foreach (self::PREVIEWS as $ext) {
                if (is_file("{$folder}/preview.{$ext}")) {
                    $preview = "preview.{$ext}";
                    break;
                }
            }
            $blocks[$name] = [
                'def' => $def, 'template' => $template, 'preview' => $preview,
                'style' => is_file($folder.'/block.css'), 'script' => is_file($folder.'/block.js'),
            ];
        }

        return self::$read[$id] = ['blocks' => $blocks, 'problems' => $problems];
    }

    /** Bloğun tanımı ve şablonu geçerli mi (derlemedeki `blockProblems` ile aynı kurallar; ayrıca CSP). */
    public static function problem(string $name, mixed $def, ?string $template): ?string
    {
        $problems = [];
        if (! preg_match(self::NAME, $name)) {
            $problems[] = 'ad küçük harf, rakam ve tire olmalı';
        }
        if (! is_array($def)) {
            return 'block.json okunamadı ya da bir nesne değil.';
        }
        if (trim((string) ($def['label'] ?? '')) === '') {
            $problems[] = 'label (etiket) yok';
        }
        if (! in_array($def['category'] ?? null, self::CATEGORIES, true)) {
            $problems[] = 'category bilinmiyor: '.json_encode($def['category'] ?? null).' ('.implode(', ', self::CATEGORIES).')';
        }
        if (! is_array($def['fields'] ?? null) || ! array_is_list($def['fields'])) {
            $problems[] = 'fields bir liste olmalı';
        }
        $names = [];
        foreach (is_array($def['fields'] ?? null) ? $def['fields'] : [] as $field) {
            $fname = is_array($field) ? (string) ($field['name'] ?? '') : '';
            if (! preg_match(self::FIELD_NAME, $fname)) {
                $problems[] = "alan adı geçersiz: {$fname}";

                continue;
            }
            if (isset($names[$fname])) {
                $problems[] = "alan iki kez: {$fname}";
            }
            $names[$fname] = true;
            $type = $field['type'] ?? null;
            if (! in_array($type, self::FIELD_TYPES, true)) {
                $problems[] = "{$fname}: tür bilinmiyor (".json_encode($type).')';
            }
            if ($type === 'select' && (! is_array($field['options'] ?? null) || $field['options'] === [])) {
                $problems[] = "{$fname}: select için options gerekir";
            }
            if ($type === 'rows') {
                if (! is_array($field['columns'] ?? null) || $field['columns'] === []) {
                    $problems[] = "{$fname}: rows için columns gerekir";
                }
                foreach ((array) ($field['columns'] ?? []) as $column) {
                    if (! is_array($column) || ! preg_match(self::FIELD_NAME, (string) ($column['name'] ?? '')) || ! in_array($column['type'] ?? null, self::COLUMN_TYPES, true)) {
                        $problems[] = "{$fname}: sütun adı ya da türü geçersiz";
                    }
                }
            }
        }
        if ($template === null || $template === '') {
            $problems[] = 'block.html yok';
        } else {
            try {
                Template::parse($template);
            } catch (\InvalidArgumentException $e) {
                $problems[] = $e->getMessage();
            }
            if (preg_match('/\sstyle\s*=|<script\b|\son[a-z]+\s*=/i', $template)) {
                $problems[] = 'şablonda satır içi stil, betik ya da olay özniteliği olamaz (CSP)';
            }
        }

        return $problems ? implode('; ', $problems).'.' : null;
    }

    /** @return array<string,mixed> BlockLibrary biçiminde blok */
    private static function entry(string $key, ToolManifest $tool, string $name, array $block): array
    {
        $def = $block['def'];
        $url = static fn (string $file) => ExtensionAssetsController::url($key, "blocks/{$name}/{$file}", $tool->data['version']);

        return [
            'label' => (string) $def['label'],
            'description' => (string) ($def['description'] ?? ''),
            'category' => (string) $def['category'],
            'icon' => (string) ($def['icon'] ?? 'layers'),
            'library' => ($def['library'] ?? true) !== false,
            'needs' => array_values(array_filter((array) ($def['needs'] ?? []), 'is_string')),
            'module' => $key,
            'scope' => $def['scope'] ?? null,
            'source' => $key,
            'script' => $block['script'],
            'assets' => array_filter([
                'script' => $block['script'] ? $url('block.js') : null,
                'style' => $block['style'] ? $url('block.css') : null,
            ]),
            'preview' => $block['preview'] !== null ? $url($block['preview']) : '',
            'fields' => array_values((array) $def['fields']),
            'template' => $block['template'],
            'defaults' => self::defaults((array) $def['fields'], self::dictionary($tool)),
        ];
    }

    /**
     * Varsayılan örnek: ortak alanlar varsayılan dilde, dil alanları her dilde çözülmüş (derlemedeki `instanceOf`).
     *
     * @param  array<string,array<string,mixed>>  $dictionary  dil → sözlük
     * @return array{data:array<string,mixed>,i18n:array<string,array<string,mixed>>}
     */
    public static function defaults(array $fields, array $dictionary): array
    {
        $manifest = SiteManifest::data();
        $codes = array_keys((array) ($manifest['locales'] ?? [])) ?: array_keys($dictionary) ?: ['tr'];
        $default = (string) ($manifest['default'] ?? $codes[0]);
        $pick = static function (array $field, string $locale) use ($dictionary, $default): mixed {
            $value = array_key_exists('default', $field) ? $field['default'] : BlockData::blank($field);
            if (is_array($value) && $value !== [] && ! array_is_list($value) && self::isLocaleMap($value)) {
                $value = $value[$locale] ?? $value[$default] ?? reset($value);
            }
            $value = self::resolve($value, $dictionary[$locale] ?? [], $dictionary[$default] ?? []);

            return $field['type'] === 'rows' ? self::rows($field, $value) : $value;
        };
        $data = $i18n = [];
        foreach ($fields as $field) {
            if (empty($field['localized'])) {
                $data[$field['name']] = $pick($field, $default);
            }
        }
        foreach ($codes as $code) {
            foreach ($fields as $field) {
                if (! empty($field['localized'])) {
                    $i18n[$code][$field['name']] = $pick($field, $code);
                }
            }
        }

        return ['data' => $data, 'i18n' => $i18n];
    }

    /** Modülün sözlüğü: dil → iç içe metinler (`i18n/<dil>.json`). @return array<string,array<string,mixed>> */
    public static function dictionary(ToolManifest $tool): array
    {
        $out = [];
        foreach (glob($tool->dir.'/i18n/*.json') ?: [] as $file) {
            $code = basename($file, '.json');
            $data = json_decode((string) file_get_contents($file), true);
            if (preg_match(self::LOCALE, $code) && is_array($data)) {
                $out[$code] = $data;
            }
        }

        return $out;
    }

    /** `{tr: …, en: …}` biçiminde mi (bütün anahtarlar dil kodu). */
    private static function isLocaleMap(array $value): bool
    {
        foreach (array_keys($value) as $k) {
            if (! is_string($k) || ! preg_match(self::LOCALE, $k)) {
                return false;
            }
        }

        return true;
    }

    /** `@a.b` sözlükten (dilde yoksa varsayılan dilde; ikisinde de yoksa boş), iç içe dizilerde de; `@@` düz `@`. */
    private static function resolve(mixed $value, array $dict, array $fallback): mixed
    {
        if (is_string($value)) {
            if (str_starts_with($value, '@@')) {
                return substr($value, 1);
            }
            if (str_starts_with($value, '@')) {
                $key = substr($value, 1);

                return self::resolve(data_get($dict, $key) ?? data_get($fallback, $key) ?? '', $dict, $fallback);
            }

            return $value;
        }
        if (is_array($value)) {
            return array_map(static fn ($v) => self::resolve($v, $dict, $fallback), $value);
        }

        return $value;
    }

    /** Satırlar: eksik sütun boş; düz metin satır ilk metin sütununa (derlemedeki `rowsOf`). @return list<array<string,mixed>> */
    private static function rows(array $field, mixed $value): array
    {
        $columns = (array) ($field['columns'] ?? []);
        $text = null;
        foreach ($columns as $column) {
            if (in_array($column['type'], self::TEXT_TYPES, true)) {
                $text = (string) $column['name'];
                break;
            }
        }
        $out = [];
        foreach (is_array($value) ? $value : [] as $row) {
            if (is_string($row) && $text !== null) {
                $row = [$text => $row];
            }
            if (! is_array($row)) {
                continue;
            }
            $item = [];
            foreach ($columns as $column) {
                $item[$column['name']] = $row[$column['name']] ?? $column['default'] ?? BlockData::blank($column);
            }
            $out[] = $item;
        }

        return $out;
    }
}
