<?php

namespace App\Core\Extensions\Manifest;

/**
 * Paketin yasal metinleri (`legal/`, isteğe bağlı; Site\Legal\LegalDocs okur):
 *
 *   legal/legal.json                     { "order": 10 }: parçaların sırası (öteki modüllerinkiyle)
 *   legal/<belge>/<yer>.<dil>.html       başka belgenin yerine parça (`{{{parts.<yer>}}}`; ör. kvkk/data.tr.html)
 *   legal/<ad>/doc.json + <dil>.html     paketin kendi belgesi: group, order, updated, paths, title (dil başına);
 *                                        isteğe bağlı description, lead
 *
 * Şablonlar blok şablon dilinde (bölümler kapanır), satır içi stil ve betik yok (CSP).
 */
final class LegalSection
{
    /** Yasal metinlerin sorunu (yoksa null). */
    public static function problem(string $dir): ?string
    {
        $root = $dir.'/legal';
        if (! is_dir($root)) {
            return null;
        }
        if (is_file($root.'/legal.json')) {
            $settings = json_decode((string) file_get_contents($root.'/legal.json'), true);
            if (! is_array($settings) || ! is_int($settings['order'] ?? null)) {
                return 'legal/legal.json: {"order": 10} olmalı (tam sayı).';
            }
            foreach ((array) ($settings['groups'] ?? []) as $group => $labels) {
                if (! is_string($group) || ! preg_match('/^[a-z][a-zA-Z0-9]*$/', $group) || ! is_array($labels) || $labels === []
                    || array_filter($labels, static fn ($v, $k) => ! is_string($k) || ! is_string($v) || $v === '', ARRAY_FILTER_USE_BOTH)) {
                    return 'legal/legal.json: groups, grup adı → dil → etiket olmalı (ör. {"groups": {"shop": {"tr": "Alışveriş"}}}).';
                }
            }
        }
        foreach (glob($root.'/*') ?: [] as $path) {
            $name = basename($path);
            if (! is_dir($path)) {
                if ($name !== 'legal.json') {
                    return "legal/{$name}: legal/ altında yalnızca legal.json ve belge klasörleri olur.";
                }

                continue;
            }
            if (! preg_match('/^[a-z][a-zA-Z0-9]{1,40}$/', $name)) {
                return "legal/{$name}: belge adı küçük harfle başlar, harf ve rakamdır (ör. contactNotice).";
            }
            $own = is_file($path.'/doc.json');
            foreach (glob($path.'/*') ?: [] as $file) {
                $base = basename($file);
                $html = str_ends_with($base, '.html') ? (string) file_get_contents($file) : '';
                if ($own && $base !== 'doc.json' && ! preg_match('/^[a-z]{2}(-[A-Z]{2})?\.html$/', $base)) {
                    return "legal/{$name}/{$base}: belgenin klasöründe doc.json ve <dil>.html olur (ör. tr.html).";
                }
                if (! $own && ! preg_match('/^[a-z][a-zA-Z0-9]{0,40}\.[a-z]{2}(-[A-Z]{2})?\.html$/', $base)) {
                    return "legal/{$name}/{$base}: parça <yer>.<dil>.html olmalı (ör. recipients.tr.html).";
                }
                if (preg_match('/\sstyle\s*=|<script\b/i', $html)) {
                    return "legal/{$name}/{$base}: satır içi stil ya da betik olamaz (CSP).";
                }
                if (! self::sectionsClosed($html)) {
                    return "legal/{$name}/{$base}: şablonun bölümleri ({{#…}}…{{/…}}) kapanmıyor.";
                }
            }
            if ($own && ($problem = self::docProblem($path)) !== null) {
                return "legal/{$name}/doc.json: {$problem}";
            }
        }

        return null;
    }

    private static function docProblem(string $path): ?string
    {
        $def = json_decode((string) file_get_contents($path.'/doc.json'), true);
        $words = static fn (mixed $map, string $pattern) => is_array($map) && $map !== [] && ! array_is_list($map)
            && ! array_filter($map, static fn ($v) => ! is_string($v) || ! preg_match($pattern, $v));

        return match (true) {
            ! is_array($def) => 'okunamadı.',
            ! is_string($def['group'] ?? null) || ! preg_match('/^[a-z][a-zA-Z0-9]*$/', $def['group']) => 'group yazılmalı (ör. "contact").',
            ! is_int($def['order'] ?? null) && ! is_float($def['order'] ?? null) => 'order bir sayı olmalı.',
            ! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($def['updated'] ?? '')) => 'updated YYYY-AA-GG olmalı.',
            ! $words($def['paths'] ?? null, '/^[a-z0-9]+(-[a-z0-9]+)*$/') => 'paths, dil → adres parçası olmalı (küçük harf, rakam, tire; ör. {"tr": "iletisim-aydinlatma-metni"}).',
            ! $words($def['title'] ?? null, '/\S/') => 'title, dil → başlık olmalı.',
            ! glob($path.'/*.html') => 'şablon yok (<dil>.html).',
            default => null,
        };
    }

    /** Şablonun bölümleri sırayla kapanıyor mu (`{{#a}}…{{/a}}`, `{{^a}}…{{/a}}`). */
    private static function sectionsClosed(string $html): bool
    {
        preg_match_all('/\{\{([#^\/])\s*([^}]*?)\s*\}\}/', $html, $tags, PREG_SET_ORDER);
        $open = [];
        foreach ($tags as [, $sigil, $name]) {
            if ($sigil !== '/') {
                $open[] = $name;
            } elseif (array_pop($open) !== $name) {
                return false;
            }
        }

        return $open === [];
    }
}
