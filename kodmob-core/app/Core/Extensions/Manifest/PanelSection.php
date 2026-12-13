<?php

namespace App\Core\Extensions\Manifest;

use App\Core\Extensions\ToolManifest;

/**
 * Tanımın yönetim paneli bölümleri: derlemesiz sayfalar (`panel`), her sayfadaki parça (`panel_shell`) ve içerik
 * türlerinin panel tanımı (`types`). Her okuyucu [denetlenmiş değer, hata ya da null] döndürür.
 */
final class PanelSection
{
    /** Sayfanın tanımda kalan alanları. */
    private const PAGE_FIELDS = ['key', 'path', 'en', 'label', 'labels', 'icon', 'section', 'can', 'guide', 'hint', 'menu', 'script', 'template', 'style', 'uses', 'tabs', 'surface'];

    /**
     * Derlemesiz panel sayfaları: hazır ES modülü (`script`) ve HTML + Alpine şablonu (`template`) `panel/` altında.
     * Adres `path` + isteğe bağlı `en` ya da app sayfasındaki gibi `{"tr": …, "en": …}`; ad düz metin ya da dil → metin
     * (`label` Türkçesi, `labels` verilen diller).
     *
     * @return array{0:list<array<string,mixed>>,1:?string}
     */
    public static function pages(string $dir, string $tool, mixed $panel): array
    {
        if (! is_array($panel) || ! array_is_list($panel)) {
            return [[], 'panel, sayfa listesi olmalı.'];
        }
        $pages = [];
        foreach ($panel as $i => $page) {
            $page = self::normalize(is_array($page) ? $page : []);
            $problem = self::problem($dir, $tool, $page);
            if ($problem !== null) {
                return [$pages, "panel[{$i}]: {$problem}"];
            }
            $pages[] = array_intersect_key($page, array_flip(self::PAGE_FIELDS));
        }

        return [$pages, null];
    }

    /**
     * Panelin her sayfasındaki parça: betik zorunlu, üst bar parçası ve stil isteğe bağlı; hepsi panel/ altında.
     *
     * @return array{0:array{script?:string,topbar?:string,style?:string},1:?string}
     */
    public static function shell(string $dir, mixed $shell): array
    {
        if ($shell === [] || $shell === null) {
            return [[], null];
        }
        $files = ['script' => 'js', 'topbar' => 'html', 'style' => 'css'];
        $bad = ! is_array($shell) || array_is_list($shell) || ! isset($shell['script']) || array_diff_key($shell, $files) !== [];
        foreach (is_array($shell) && ! $bad ? $shell : [] as $field => $file) {
            if (! is_string($file) || ! preg_match('#^panel/[a-z0-9_./-]+\.'.$files[$field].'$#', $file) || str_contains($file, '..') || ! is_file($dir.'/'.$file)) {
                $bad = true;
            }
        }

        return $bad
            ? [[], 'panel_shell, {"script": "panel/x.js", "topbar": "panel/x.html", "style": "panel/x.css"} olmalı (script zorunlu, dosyalar var).']
            : [$shell, null];
    }

    /**
     * İçerik türlerinin panel tanımı: tür adı → menü adı, tekil ad, adres parçası, kayıt adı, yetki…
     *
     * @return array{0:array<string,array<string,mixed>>,1:?string}
     */
    public static function types(mixed $types): array
    {
        if (! is_array($types) || ($types !== [] && array_is_list($types))) {
            return [[], 'types, tür adı → panel tanımı olmalı, ör. {"products": {"label": "Ürünler", …}}.'];
        }
        $out = [];
        foreach ($types as $name => $type) {
            $problem = self::typeProblem((string) $name, is_array($type) ? $type : []);
            if ($problem !== null) {
                return [$out, "types.{$name}: {$problem}"];
            }
            $out[(string) $name] = array_intersect_key($type, array_flip(['label', 'singular', 'newLabel', 'icon', 'slug', 'record', 'can', 'orderable', 'featured', 'guide', 'menu']));
        }

        return [$out, null];
    }

    /** Adres `{"tr", "en"}` ve ad dil → metin biçiminde de yazılabilir: `path` / `en` ve `label` / `labels`'a. */
    private static function normalize(array $page): array
    {
        $path = $page['path'] ?? null;
        if (is_array($path) && is_string($path['tr'] ?? null)) {
            $page['path'] = $path['tr'];
            if (is_string($path['en'] ?? null) && ! isset($page['en'])) {
                $page['en'] = $path['en'];
            }
        }
        $label = $page['label'] ?? null;
        if (is_array($label) && LocalizedText::valid($label)) {
            $page['labels'] = $label;
            $page['label'] = $label['tr'];
        }

        return $page;
    }

    /** Derlemesiz panel sayfasının sorunu (yoksa null): anahtar, adres, yetki, dosyalar. */
    private static function problem(string $dir, string $tool, array $page): ?string
    {
        $key = (string) ($page['key'] ?? '');
        if (! preg_match('/^[a-z][a-z0-9-]{1,40}$/', $key) || ($key !== $tool && ! str_starts_with($key, $tool.'-'))) {
            return "sayfa anahtarı küçük harf ve tireyle, aracın anahtarıyla başlamalı ({$key}).";
        }
        if (! is_string($page['path'] ?? null) || ! preg_match('#^[a-z0-9-]+(/[a-z0-9:?-]+)*$#', $page['path'])) {
            return "{$key}: path (adres) gerekli, ör. \"{$key}\" ya da \"{$key}/:tab?\" (İngilizcesiyle: {\"tr\": …, \"en\": …}).";
        }
        // İngilizce sitedeki adres (6.0, isteğe bağlı): verilmezse anahtar + path'in parametreleri (`briefs/:id?`).
        if (isset($page['en']) && (! is_string($page['en']) || ! preg_match('#^[a-z0-9-]+(/[a-z0-9:?-]+)*$#', $page['en']))) {
            return "{$key}: en (İngilizce adres) path gibi yazılmalı, ör. \"{$key}/:tab?\".";
        }
        if (! is_string($page['label'] ?? null) || trim($page['label']) === '' || ! preg_match('/^km_[a-z0-9_]+$/', (string) ($page['can'] ?? ''))) {
            return "{$key}: label (metin ya da dil → metin, Türkçesi zorunlu) ve can (yetki, km_…) gerekli.";
        }
        if (isset($page['uses']) && (! is_array($page['uses']) || array_diff($page['uses'], ToolManifest::PAGE_USES))) {
            return "{$key}: uses şunlardan oluşmalı: ".implode(', ', ToolManifest::PAGE_USES).'.';
        }
        if (isset($page['tabs']) && (! is_array($page['tabs']) || array_is_list($page['tabs'])
            || array_filter($page['tabs'], static fn ($slug, $tab) => ! preg_match('/^[a-zA-Z][a-zA-Z0-9]*$/', (string) $tab) || ! is_string($slug) || ! preg_match('/^[a-z0-9-]+$/', $slug), ARRAY_FILTER_USE_BOTH))) {
            return "{$key}: tabs, sekme → adresteki parça olmalı, ör. {\"subscribers\": \"aboneler\"}.";
        }
        // İş sayfası app'te de açılır (6.0 aşama 4d, K81): aynı betik ve şablon.
        if (isset($page['surface']) && $page['surface'] !== 'app') {
            return "{$key}: surface yalnızca \"app\" olabilir (sayfa app'te açılır).";
        }
        if (isset($page['section']) && ! in_array($page['section'], ToolManifest::SECTIONS, true)) {
            return "{$key}: section şunlardan biri olmalı: ".implode(', ', ToolManifest::SECTIONS).'.';
        }
        foreach (['script' => 'js', 'template' => 'html', 'style' => 'css'] as $field => $ext) {
            $file = (string) ($page[$field] ?? '');
            if ($file === '' && $field === 'style') {
                continue;
            }
            if (! preg_match('#^panel/[a-z0-9_./-]+\.'.$ext.'$#', $file) || str_contains($file, '..') || ! is_file($dir.'/'.$file)) {
                return "{$key}: {$field} panel/ altında bir .{$ext} dosyası olmalı ({$file}).";
            }
        }

        return null;
    }

    /** İçerik türünün panel tanımının sorunu (yoksa null). */
    private static function typeProblem(string $name, array $type): ?string
    {
        if (! preg_match('/^[a-z][a-z0-9_]{1,30}$/', $name) || in_array($name, ['posts', 'pages'], true)) {
            return 'tür adı küçük harf, rakam ve alt çizgi olmalı (posts ve pages çatınındır).';
        }
        foreach (['label', 'singular'] as $field) {
            if (! is_string($type[$field] ?? null) || trim($type[$field]) === '') {
                return "{$field} (panelde görünen ad) gerekli.";
            }
        }
        if (! is_string($type['slug'] ?? null) || ! preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $type['slug'])) {
            return 'slug, paneldeki adres parçası olmalı (küçük harf, rakam, tire; ör. "urunler").';
        }
        if (! is_string($type['record'] ?? null) || ! preg_match('/^[a-z][a-z0-9_]{1,30}$/', $type['record'])) {
            return 'record, kayıt adı olmalı (ör. "product").';
        }
        if (! is_string($type['can'] ?? null) || ! preg_match('/^km_[a-z0-9_]+$/', $type['can'])) {
            return 'can, düzenleme yetkisi olmalı (ör. "km_manage_products").';
        }
        foreach (['newLabel', 'icon', 'guide'] as $field) {
            if (isset($type[$field]) && ! is_string($type[$field])) {
                return "{$field} metin olmalı.";
            }
        }
        foreach (['orderable', 'featured', 'menu'] as $field) {
            if (isset($type[$field]) && ! is_bool($type[$field])) {
                return "{$field} true ya da false olmalı.";
            }
        }

        return null;
    }
}
