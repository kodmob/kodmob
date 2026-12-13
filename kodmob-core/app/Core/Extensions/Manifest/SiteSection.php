<?php

namespace App\Core\Extensions\Manifest;

/**
 * Tanımın site bölümü: sayfalar (`site.routes`: ad, dil başına adres, başlık, açıklama, bölgeler; parçası
 * `site/<sayfa>.<dil>.html`, Site\Render\ModulePages) ve yuvalar (`site.slots`: başka sayfanın `<!--km:slot ad-->`
 * yerine modülün parçası).
 */
final class SiteSection
{
    /** @return array{0:list<array<string,mixed>>,1:?string} */
    public static function routes(string $dir, mixed $site): array
    {
        $routes = is_array($site) ? ($site['routes'] ?? []) : null;
        if (! is_array($routes) || ! array_is_list($routes)) {
            return [[], 'site.routes, sayfa listesi olmalı.'];
        }
        $pages = [];
        $names = [];
        foreach ($routes as $i => $route) {
            $route = is_array($route) ? $route : [];
            $problem = self::problem($dir, $route) ?? (isset($names[$route['name']]) ? "{$route['name']} iki kez." : null);
            if ($problem !== null) {
                return [$pages, "site.routes[{$i}]: {$problem}"];
            }
            $names[$route['name']] = true;
            $pages[] = array_intersect_key($route, array_flip(['name', 'paths', 'page', 'title', 'description', 'noindex', 'sitemap', 'dynamic', 'fallback', 'zones', 'needs']));
        }

        return [$pages, null];
    }

    /** @return array{0:array<string,string>,1:?string} */
    public static function slots(string $dir, mixed $site): array
    {
        $slots = is_array($site) ? ($site['slots'] ?? []) : [];
        if (! is_array($slots) || ($slots !== [] && array_is_list($slots))
            || array_filter($slots, static fn ($page, $slot) => ! preg_match('/^[a-z][a-zA-Z0-9-]*(\.[a-zA-Z0-9-]+)+$/', (string) $slot)
                || ! is_string($page) || ! preg_match('/^[a-z][a-z0-9-]{0,40}$/', $page) || ! glob($dir.'/site/'.$page.'.*.html'), ARRAY_FILTER_USE_BOTH)) {
            return [[], 'site.slots, yuva → parça olmalı, ör. {"account.sections": "mesajlar"} (site/mesajlar.<dil>.html).'];
        }

        return [$slots, null];
    }

    /** Site sayfasının sorunu (yoksa null): ad, dil başına adres, parça dosyaları, başlık, bölgeler. */
    private static function problem(string $dir, array $route): ?string
    {
        $name = (string) ($route['name'] ?? '');
        if (! preg_match('/^[a-z][a-zA-Z0-9]{1,40}$/', $name)) {
            return "ad (name) küçük harfle başlayan harf ve rakam olmalı ({$name}).";
        }
        $dynamic = ! empty($route['dynamic']);
        // Kayıt sayfası: `true` (kaydı modülün PHP'si verir) ya da paketin içerik türünün kayıt adı (`"product"`).
        if (isset($route['dynamic']) && ! is_bool($route['dynamic'])
            && (! is_string($route['dynamic']) || ! preg_match('/^[a-z][a-z0-9_]{1,30}$/', $route['dynamic']) || in_array($route['dynamic'], ['module', 'page', 'post'], true))) {
            return "{$name}: dynamic, true ya da paketin içerik türünün kayıt adı olmalı (ör. \"product\").";
        }
        if (isset($route['fallback']) && (! is_string($route['fallback']) || ! preg_match('/^[a-z][a-zA-Z0-9]{1,40}$/', $route['fallback']))) {
            return "{$name}: fallback, kayıt bulunmayınca dönülecek rotanın adı olmalı.";
        }
        $paths = $route['paths'] ?? null;
        if (! is_array($paths) || $paths === [] || array_is_list($paths)) {
            return "{$name}: paths, dil → adres olmalı, ör. {\"tr\": \"/bulten/\", \"en\": \"/newsletter/\"}.";
        }
        foreach ($paths as $locale => $path) {
            $segment = $dynamic ? '(?:[a-z0-9-]+|:slug)' : '[a-z0-9-]+';
            if (! preg_match('/^[a-z]{2}(-[A-Za-z]{2,4})?$/', (string) $locale) || ! is_string($path) || ! preg_match('#^(/'.$segment.')+/$#', $path)
                || ($dynamic && substr_count($path, ':slug') !== 1) || (! $dynamic && str_contains($path, ':slug'))) {
                return "{$name}: adres \"{$locale}\" geçersiz (küçük harf, rakam, tire; / ile başlayıp biter".($dynamic ? ', bir :slug' : '').').';
            }
        }
        $page = (string) ($route['page'] ?? '');
        if (! preg_match('/^[a-z][a-z0-9-]{0,40}$/', $page) || ! glob($dir.'/site/'.$page.'.*.html')) {
            return "{$name}: page, site/<page>.<dil>.html parçalarının adı olmalı ({$page}; npm run module:build).";
        }
        foreach (['title', 'description'] as $field) {
            if (isset($route[$field]) && (! is_array($route[$field]) || array_filter($route[$field], static fn ($v) => ! is_string($v)))) {
                return "{$name}: {$field}, dil → metin olmalı.";
            }
        }
        if (! is_array($route['title'] ?? null) || $route['title'] === []) {
            return "{$name}: title (dil → sayfa başlığı) gerekli.";
        }
        foreach ((array) ($route['zones'] ?? []) as $zone => $def) {
            if (! preg_match('/^[a-zA-Z][a-zA-Z0-9-]*(\.[a-zA-Z0-9-]+)+$/', (string) $zone) || ! is_array($def)
                || array_filter((array) ($def['blocks'] ?? []), static fn ($b) => ! is_array($b) || ! is_string($b['type'] ?? null))) {
                return "{$name}: bölge \"{$zone}\" geçersiz (ad x.y; blocks: [{\"type\": …}]).";
            }
        }

        return null;
    }
}
