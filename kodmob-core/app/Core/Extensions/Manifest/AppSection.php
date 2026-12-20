<?php

namespace App\Core\Extensions\Manifest;

use App\Core\Extensions\ToolManifest;

/**
 * Tanımın app sayfaları (`app`; 6.0, K63): betik ve şablon `app/` altında (şablon `{lang}` ile dil başına). Adres düz
 * metin, `path` + `en` (panel sayfasındaki gibi) ya da `{"tr": …, "en": …}`; ad düz metin (İngilizcesi paketin
 * messages.en.json'unda) ya da dil → metin.
 */
final class AppSection
{
    /** @return array{0:list<array<string,mixed>>,1:?string} */
    public static function pages(string $dir, mixed $app): array
    {
        if (! is_array($app) || ! array_is_list($app)) {
            return [[], 'app, sayfa listesi olmalı.'];
        }
        $pages = [];
        $keys = [];
        $paths = [];
        foreach ($app as $i => $entry) {
            $entry = is_array($entry) ? $entry : [];
            $problem = self::problem($dir, $entry);
            $page = $problem === null ? self::page($entry) : null;
            if ($page !== null && (isset($keys[$page['key']]) || array_intersect($page['path'], $paths) !== [])) {
                $problem = "{$page['key']}: anahtar ya da adres iki kez.";
            }
            if ($problem !== null || $page === null) {
                return [$pages, "app[{$i}]: {$problem}"];
            }
            $keys[$page['key']] = true;
            $paths = [...$paths, ...array_values($page['path'])];
            $pages[] = $page;
        }

        return [$pages, null];
    }

    /** App sayfasının tanımındaki sorun (yoksa null). */
    private static function problem(string $dir, array $entry): ?string
    {
        $key = (string) ($entry['key'] ?? '');
        if (! preg_match('/^[a-z][a-zA-Z0-9-]{1,40}$/', $key) || in_array($key, ToolManifest::APP_RESERVED, true)) {
            return "anahtar (key) küçük harfle başlamalı, app'in kendi sayfalarından biri olmamalı ({$key}).";
        }
        $segment = '#^[a-z0-9][a-z0-9-]*(/[a-z0-9][a-z0-9-]*){0,3}$#';
        $path = $entry['path'] ?? null;
        $paths = is_string($path) ? [$path, ...(isset($entry['en']) ? [$entry['en']] : [])]
            : (is_array($path) && ! array_is_list($path) && isset($path['tr']) && ! isset($entry['en']) ? array_values($path) : null);
        // Hesabım'ın altı (hesabim/…, account/…) yalnızca o bölüme giren sayfaya (section: account), bölümün kökü değil.
        $account = ($entry['section'] ?? '') === 'account';
        if ($paths === null || array_filter($paths, static fn ($p) => ! is_string($p) || ! preg_match($segment, $p)
            || in_array(explode('/', $p)[0], ['bildirimler', 'notifications'], true)
            || (in_array(explode('/', $p)[0], ['hesabim', 'account'], true) && (! $account || ! str_contains($p, '/'))))) {
            return "{$key}: path, app'teki adres olmalı (\"kurumlarim\", \"en\": \"organizations\" ile ya da {\"tr\": \"kurumlarim\", \"en\": \"organizations\"}); bildirimler app'in, hesabim/… yalnızca section: account ile.";
        }
        if (! LocalizedText::valid($entry['label'] ?? null)) {
            return "{$key}: label, metin ya da dil → metin olmalı (Türkçesi zorunlu), ör. {\"tr\": \"Kurumlarım\", \"en\": \"Organizations\"}.";
        }
        if (isset($entry['group']) && ! LocalizedText::valid($entry['group'])) {
            return "{$key}: group, menüdeki başlık: metin ya da dil → metin olmalı (Türkçesi zorunlu), ör. {\"tr\": \"Tanımlar\", \"en\": \"Setup\"}.";
        }
        $can = $entry['can'] ?? '';
        if (! is_string($can) || ! (in_array($can, ToolManifest::APP_CAN, true) || preg_match('/^km_[a-z0-9_]{2,60}$/', $can))) {
            return "{$key}: can boş, \"verified\" ya da bir yetki adı (km_…) olmalı.";
        }
        foreach ([['icon', '/^[a-z][a-z0-9-]{0,30}$/'], ['section', '/^[a-z][a-zA-Z0-9-]{1,40}$/']] as [$field, $pattern]) {
            if (isset($entry[$field]) && (! is_string($entry[$field]) || ! preg_match($pattern, $entry[$field]))) {
                return "{$key}: {$field} geçersiz.";
            }
        }
        if (isset($entry['order']) && ! is_int($entry['order'])) {
            return "{$key}: order bir sayı olmalı (menüde küçük önce).";
        }
        if (isset($entry['menu']) && ! is_bool($entry['menu'])) {
            return "{$key}: menu true ya da false olmalı.";
        }
        foreach (['script' => 'js', 'template' => 'html', 'style' => 'css'] as $field => $ext) {
            $file = $entry[$field] ?? null;
            if ($file === null && $field === 'style') {
                continue;
            }
            $first = is_string($file) ? str_replace('{lang}', 'tr', $file) : '';
            if (! is_string($file) || ! preg_match('#^app/[a-zA-Z0-9_./{}-]+\.'.$ext.'$#', $file) || str_contains($file, '..')
                || ($field !== 'template' && str_contains($file, '{lang}')) || ! is_file($dir.'/'.$first)) {
                return "{$key}: {$field}, app/ altında var olan .{$ext} dosyası olmalı".($field === 'template' ? ' (dil başına: app/x.{lang}.html, Türkçesi zorunlu)' : '').'.';
            }
        }

        return null;
    }

    /**
     * Denetlenmiş app sayfası, düzgün biçimde (adres ve ad Türkçe ve İngilizce; İngilizcesi yoksa Türkçesi). Menüdeki
     * başlık (`group`) yalnızca verildiyse.
     *
     * @return array{key:string,path:array{tr:string,en:string},label:array<string,string>,icon:string,section:string,can:string,menu:bool,order:int,script:string,template:string,style:?string,group?:array<string,string>}
     */
    private static function page(array $entry): array
    {
        $path = $entry['path'];
        $path = is_string($path)
            ? ['tr' => $path, 'en' => (string) ($entry['en'] ?? $path)]
            : ['tr' => (string) $path['tr'], 'en' => (string) ($path['en'] ?? $path['tr'])];

        return [
            'key' => (string) $entry['key'],
            'path' => $path,
            'label' => LocalizedText::map($entry['label']),
            'icon' => (string) ($entry['icon'] ?? 'package'),
            'section' => (string) ($entry['section'] ?? $entry['key']),
            'can' => (string) ($entry['can'] ?? ''),
            'menu' => (bool) ($entry['menu'] ?? true),
            'order' => (int) ($entry['order'] ?? 50),
            'script' => (string) $entry['script'],
            'template' => (string) $entry['template'],
            'style' => isset($entry['style']) ? (string) $entry['style'] : null,
            ...(isset($entry['group']) ? ['group' => LocalizedText::map($entry['group'])] : []),
        ];
    }
}
