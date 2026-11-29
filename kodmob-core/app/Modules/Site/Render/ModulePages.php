<?php

namespace App\Modules\Site\Render;

use App\Core\Extensions\Extensions;
use App\Core\Extensions\ToolManifest;
use App\Core\Modules;
use App\Core\Sites\SiteRegistry;
use App\Core\Sites\Sites;
use App\Core\Support\Paths;
use App\Core\Support\SiteManifest;
use App\Modules\Site\Blocks\Template;
use App\Modules\System\ExtensionAssetsController;

/**
 * Modüllerin site sayfaları, çalışma anında (docs/modul-sozlesmesi-raporu.md M3). Modül kurulunca sayfası sitede açılır;
 * sitenin derlemesi gerekmez. Tanımın `site.routes`'u (ToolManifest::siteProblem denetler):
 *
 *   { "name": "newsletter", "paths": { "tr": "/bulten/", "en": "/newsletter/" }, "page": "newsletter",
 *     "title": { "tr": "Bülten", "en": "Newsletter" }, "description": { … }, "noindex": true, "sitemap": false,
 *     "zones": { "newsletter.main": { "label": "Bülten sayfası", "blocks": [{ "type": "newsletter" }] } } }
 *
 * - Sayfa temanın genel modül kabuğuna yerleşir (derlemenin `moduleShells`'i; kodmob-frontend pages/module): parça
 *   `site/<page>.<dil>.html` (o dilde yoksa varsayılan dilinki, o da yoksa ilk bulunan), stil `site/<page>.css`, betik
 *   `site/<page>.js` (site SDK'sı: /sdk/site.js). Parçada `km://route/<rota>[/<kayıt>]` sitenin o dildeki adresine çevrilir.
 * - Adres dilin önekiyle (`/en/newsletter/`). Temanın aynı adlı ya da aynı adresli sayfası önce gelir (tema özelleştirir).
 * - Rota tablosu Laravel'siz okunur (render.php): açık modüllerin rotaları `storage/framework/module-routes.json`'a
 *   yazılır (sync); modül açılıp kapanınca, kurulup kaldırılınca ve tablo eskiyse ilk Laravel isteğinde.
 * - Bölgeler Sayfa düzenleyicide (BlockLibrary: `zones`, `pages`); düzenlenmemiş bölge modülün ilk bloklarıyla çizilir.
 */
final class ModulePages
{
    public const FILE = 'framework/module-routes.json';

    private const MARKER = '#<!--km:module-->.*?<!--/km:module-->#s';

    private const HEAD = '<!--km:module-head-->';

    /** Açık modüllerin site sayfaları: ad → { module, tool, route }. @return array<string,array{module:string,tool:ToolManifest,route:array}> */
    public static function defined(): array
    {
        $out = [];
        foreach (Extensions::loaded() as $key => $tool) {
            if (! Modules::enabled($key)) {
                continue;
            }
            foreach ($tool->sitePages as $route) {
                $out[(string) $route['name']] ??= ['module' => $key, 'tool' => $tool, 'route' => $route];
            }
        }

        return $out;
    }

    /**
     * Rota tablosuna eklenecek satırlar (derlemenin rota biçiminde; Router::load birleştirir).
     *
     * @return list<array<string,mixed>>
     */
    public static function routes(): array
    {
        $id = Paths::manifest().'|'.implode(',', Modules::keys()).'|'.Extensions::signature();

        return self::$computed[$id] ??= self::compute();
    }

    /** Sitenin derleme dosyası + açık modüller → rotalar (istek içinde bir kez; anahtar siteye ve modüllere göre). */
    private static array $computed = [];

    /** @return list<array<string,mixed>> */
    private static function compute(): array
    {
        $manifest = SiteManifest::data();
        $shells = (array) ($manifest['moduleShells'] ?? []);
        $locales = (array) ($manifest['locales'] ?? []);
        $default = (string) ($manifest['default'] ?? array_key_first($locales));
        $taken = $paths = [];
        foreach ((array) ($manifest['routes'] ?? []) as $route) {
            $taken[(string) $route['name']] = true;
            $paths[(string) ($route['path'] ?? $route['pattern'] ?? '')] = true;
        }
        $out = [];
        foreach (self::defined() as $name => ['module' => $key, 'tool' => $tool, 'route' => $route]) {
            if (isset($taken[$name])) {
                continue;
            }
            foreach ($locales as $locale => $info) {
                $locale = (string) $locale;
                $own = $route['paths'][$locale] ?? null;
                $fragment = self::fragment($tool, (string) $route['page'], $locale, $default);
                if (! is_string($own) || ! isset($shells[$locale]) || $fragment === null) {
                    continue;
                }
                $prefix = (string) ($info['prefix'] ?? '');
                $path = ($prefix === '' ? '' : '/'.$prefix).$own;
                if (isset($paths[$path])) {
                    continue;
                }
                $dynamic = ! empty($route['dynamic']);
                $out[] = [
                    'name' => $name,
                    'locale' => $locale,
                    ...($dynamic ? ['pattern' => $path, 'dynamic' => 'module', 'fallback' => 'home'] : ['path' => $path]),
                    'shell' => (string) $shells[$locale],
                    'needs' => array_values(array_filter((array) ($route['needs'] ?? []), 'is_string')),
                    'module' => $key,
                    'sitemap' => ! $dynamic && ($route['sitemap'] ?? true) !== false && empty($route['noindex']),
                    'fragment' => $fragment,
                    'title' => (string) ($route['title'][$locale] ?? $route['title'][$default] ?? reset($route['title'])),
                    'description' => (string) ($route['description'][$locale] ?? $route['description'][$default] ?? ''),
                    'noindex' => ! empty($route['noindex']),
                    'assets' => self::assets($key, $tool, (string) $route['page']),
                ];
            }
        }

        return $out;
    }

    /** Parça dosyası: dilinki, yoksa varsayılan dilinki, yoksa ilk bulunan. */
    private static function fragment(ToolManifest $tool, string $page, string $locale, string $default): ?string
    {
        foreach ([$locale, $default] as $code) {
            if (is_file($file = "{$tool->dir}/site/{$page}.{$code}.html")) {
                return $file;
            }
        }
        $any = glob("{$tool->dir}/site/{$page}.*.html") ?: [];
        sort($any);

        return $any[0] ?? null;
    }

    /** @return array{script?:string,style?:string} */
    private static function assets(string $key, ToolManifest $tool, string $page): array
    {
        $out = [];
        foreach (['script' => 'js', 'style' => 'css'] as $kind => $ext) {
            if (is_file("{$tool->dir}/site/{$page}.{$ext}")) {
                $out[$kind] = ExtensionAssetsController::url($key, "site/{$page}.{$ext}", $tool->data['version']);
            }
        }

        return $out;
    }

    /** Bölgeler (BlockLibrary `zones` biçiminde): bölge → { label, routes, blocks, module }. @return array<string,array> */
    public static function zones(): array
    {
        $out = [];
        foreach (self::defined() as $name => ['module' => $key, 'route' => $route]) {
            foreach ((array) ($route['zones'] ?? []) as $zone => $def) {
                $blocks = [];
                foreach (array_values((array) ($def['blocks'] ?? [])) as $i => $block) {
                    $blocks[] = ['id' => 'm'.($i + 1), 'type' => (string) $block['type'], 'hidden' => false, 'data' => (array) ($block['data'] ?? []), 'i18n' => (array) ($block['i18n'] ?? [])];
                }
                $out[(string) $zone] ??= ['label' => (string) ($def['label'] ?? $zone), 'routes' => [$name], 'blocks' => $blocks, 'module' => $key];
            }
        }

        return $out;
    }

    /** Düzenlenebilir sayfalar (BlockLibrary `pages` biçiminde). @return list<array> */
    public static function pages(): array
    {
        $manifest = SiteManifest::data();
        $default = (string) ($manifest['default'] ?? 'tr');
        $byName = [];
        foreach (self::routes() as $route) {
            $byName[$route['name']]['paths'][$route['locale']] = $route['path'] ?? $route['pattern'];
            $byName[$route['name']]['module'] = $route['module'];
            if ($route['locale'] === $default || ! isset($byName[$route['name']]['label'])) {
                $byName[$route['name']]['label'] = $route['title'];
            }
            $byName[$route['name']]['dynamic'] = ! empty($route['dynamic']) ? 'module' : null;
        }
        $defined = self::defined();
        $out = [];
        foreach ($byName as $name => $page) {
            $zones = array_keys((array) ($defined[$name]['route']['zones'] ?? []));
            $out[] = ['name' => $name, 'label' => $page['label'], 'dynamic' => $page['dynamic'], 'module' => $page['module'], 'paths' => $page['paths'], 'zones' => ['site.top', ...$zones, 'site.bottom']];
        }

        return $out;
    }

    /** Laravel'siz okunan tablo (render.php; Router::load): yalnızca değiştiyse yazılır. */
    public static function sync(): void
    {
        $file = storage_path(self::FILE);
        $routes = self::routes();
        $json = json_encode(['routes' => $routes], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (! is_file($file) && $routes === []) {
            return;
        }
        if (! is_file($file) || file_get_contents($file) !== $json) {
            @mkdir(dirname($file), 0755, true);
            file_put_contents($file, $json, LOCK_EX);
        }
    }

    /** Modül kurulunca, kaldırılınca, açılıp kapanınca: bu projenin ve (ana projeden) alt projelerin tablosu. */
    public static function syncAll(): void
    {
        self::sync();
        if (! Sites::isMain()) {
            return;
        }
        foreach (SiteRegistry::list(false) as $site) {
            if (! ($site['main'] ?? false) && ($site['key'] ?? '') !== '') {
                try {
                    Sites::run((string) $site['key'], static fn () => self::sync());
                } catch (\Throwable) {
                    // Alt projenin hatası ötekileri durdurmaz; tablo ilk sayfa isteğinde tazelenir (render.php).
                }
            }
        }
    }

    /**
     * Kabuğa modülün sayfasını yerleştirir: parça, stil ve betik (<head>), sayfanın rota adı (`data-route`), sitenin
     * adresleri (`km://route/…`).
     */
    public static function apply(string $html, array $route, string $locale, Router $router): string
    {
        $fragment = self::links(is_file((string) ($route['fragment'] ?? '')) ? (string) file_get_contents($route['fragment']) : '', $locale, $router);
        $html = (string) preg_replace_callback(self::MARKER, static fn () => $fragment, $html, 1);
        $html = str_replace(self::HEAD, self::assetTags((array) ($route['assets'] ?? [])), $html);
        $html = self::withStrings($html, [(string) ($route['module'] ?? '')], $locale, $router);

        return (string) preg_replace('/<body data-route="[^"]*"/', '<body data-route="'.Template::escape((string) $route['name']).'"', $html, 1);
    }

    /**
     * Modüllerin istemci metinleri (`i18n/<dil>.json` `client`; o dilde yoksa varsayılan dilinki): sayfaya JSON bloğu
     * (`data-km-strings`), site SDK'sının `t()`'si okur. Her modül bir kez.
     *
     * @param  list<string>  $keys  sayfadaki modüller
     */
    private static function withStrings(string $html, array $keys, string $locale, Router $router): string
    {
        $tags = '';
        foreach (array_unique(array_filter($keys)) as $key) {
            $tool = Extensions::loaded()[$key] ?? null;
            if ($tool === null || str_contains($html, 'data-km-strings="'.$key.'"')) {
                continue;
            }
            $strings = self::clientStrings($tool, $locale, $router->defaultLocale());
            if ($strings !== null) {
                $json = (string) json_encode($strings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
                $tags .= '<script type="application/json" data-km-strings="'.Template::escape($key).'">'.$json.'</script>';
            }
        }

        return $tags === '' ? $html : (string) preg_replace('#</head>#i', $tags.'</head>', $html, 1);
    }

    /** Modülün istemci metinleri (`i18n/<dil>.json` `client`; o dilde yoksa varsayılan dilinki). @return array<string,mixed>|null */
    private static function clientStrings(ToolManifest $tool, string $locale, string $default): ?array
    {
        foreach ([$locale, $default] as $code) {
            $file = "{$tool->dir}/i18n/{$code}.json";
            $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
            if (is_array($data['client'] ?? null)) {
                return $data['client'];
            }
        }

        return null;
    }

    /**
     * Sayfaya sonradan yerleşen parça (üye panelinin sayfaları; site SDK'sı `mount()`): HTML (`km://route/…` çevrilmiş),
     * betik ve stil adresi, modülün istemci metinleri. Modül kapalıysa ya da parça yoksa null.
     *
     * @return array{html:string,script:string|null,style:string|null,strings:array<string,mixed>|null,module:string}|null
     */
    public static function part(string $key, string $page, string $locale): ?array
    {
        $tool = Extensions::loaded()[$key] ?? null;
        $router = Router::load(Paths::siteRoot());
        if ($tool === null || ! Modules::enabled($key) || $router === null) {
            return null;
        }
        $default = $router->defaultLocale();
        $file = self::fragment($tool, $page, $locale, $default);
        if ($file === null) {
            return null;
        }
        $assets = self::assets($key, $tool, $page);

        return [
            'html' => self::links((string) file_get_contents($file), $locale, $router),
            'script' => $assets['script'] ?? null,
            'style' => $assets['style'] ?? null,
            'strings' => self::clientStrings($tool, $locale, $default),
            'module' => $key,
        ];
    }

    /**
     * Yuvalar (`<!--km:slot ad-->`; modülün sayfasında ya da temanın kabuğunda): açık modüllerin o yuvaya verdiği parçalar
     * (tanımın `site.slots`'u; modül anahtarı sırasıyla), stilleri ve betikleri <head>'de sitenin betiğinden önce. Yuvası
     * boş kalan işaret silinir. Modül kapalıyken parçası gelmez; çatı ve sayfanın sahibi modül adı bilmez.
     */
    public static function fillSlots(string $html, string $locale, Router $router): string
    {
        if (! str_contains($html, '<!--km:slot ')) {
            return $html;
        }
        $default = $router->defaultLocale();
        $slotted = [];
        foreach (Extensions::loaded() as $key => $tool) {
            if (! Modules::enabled($key)) {
                continue;
            }
            foreach ($tool->siteSlots as $slot => $page) {
                $file = self::fragment($tool, $page, $locale, $default);
                if ($file !== null) {
                    $slotted[$slot][] = ['file' => $file, 'assets' => self::assets($key, $tool, $page), 'module' => $key];
                }
            }
        }
        $assets = $used = [];
        $html = (string) preg_replace_callback('#<!--km:slot ([a-zA-Z][a-zA-Z0-9.-]*)-->#', static function (array $m) use ($slotted, $locale, $router, &$assets, &$used) {
            $out = '';
            foreach ($slotted[$m[1]] ?? [] as $part) {
                $out .= self::links((string) file_get_contents($part['file']), $locale, $router);
                $assets[] = $part['assets'];
                $used[] = $part['module'];
            }

            return $out;
        }, $html);
        $html = self::withStrings($html, $used, $locale, $router);
        $tags = implode('', array_map(static fn (array $a) => self::assetTags($a), $assets));
        if ($tags === '') {
            return $html;
        }
        // Sitenin betiğinden önce (ikisi de type=module, belge sırasıyla): parçanın bileşenleri kuyruğa bırakılır.
        $at = strpos($html, '<script type="module"');
        $head = strpos($html, '</head>');

        return $at !== false && ($head === false || $at < $head) ? substr_replace($html, $tags, $at, 0) : str_replace('</head>', $tags.'</head>', $html);
    }

    /** Parçadaki `km://route/<rota>[/<kayıt>]` → sitenin o dildeki adresi (rota yoksa dilin ana sayfası). */
    private static function links(string $fragment, string $locale, Router $router): string
    {
        return (string) preg_replace_callback('#km://route/([a-zA-Z][a-zA-Z0-9]*)(?:/([^"\'\s<>]*))?#', static function (array $m) use ($router, $locale) {
            return Template::escape((string) ($router->url($m[1], $locale, rawurldecode($m[2] ?? '')) ?? $router->homeOf($locale)));
        }, $fragment);
    }

    /** Stil ve betik etiketleri (betik sitenin betiğinden önce çalışır, bileşenlerini SDK'ya bırakır). */
    private static function assetTags(array $assets): string
    {
        $out = '';
        if (! empty($assets['style'])) {
            $out .= '<link rel="stylesheet" href="'.Template::escape((string) $assets['style']).'">';
        }
        if (! empty($assets['script'])) {
            $out .= '<script type="module" src="'.Template::escape((string) $assets['script']).'"></script>';
        }

        return $out;
    }

    /**
     * Sayfanın <head>'i (modül PageData ile kendisi vermediyse): başlık, açıklama, kanonik, diğer dillerdeki karşılıkları.
     *
     * @return array{title:string,description:string,canonical:string,noindex:bool,alternates:array<string,string>}
     */
    public static function head(array $route, string $locale, Router $router, string $slug = ''): array
    {
        $alternates = [];
        foreach ($router->activeLocales() as $code) {
            if (($url = $router->url((string) $route['name'], $code, $slug)) !== null) {
                $alternates[$code] = $url;
            }
        }

        return [
            'title' => (string) ($route['title'] ?? ''),
            'description' => (string) ($route['description'] ?? ''),
            'canonical' => (string) ($router->url((string) $route['name'], $locale, $slug) ?? ''),
            'noindex' => ! empty($route['noindex']),
            'alternates' => $alternates,
        ];
    }
}
