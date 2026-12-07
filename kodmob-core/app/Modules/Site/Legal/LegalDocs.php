<?php

namespace App\Modules\Site\Legal;

use App\Core\Content\Locales;
use App\Core\Extensions\Extensions;
use App\Core\Modules;
use App\Core\Support\Paths;
use App\Modules\Site\Blocks\Template;

/**
 * Yasal belgeler ve modüllerin parçaları, iki kaynaktan:
 *
 * - Derleme (site kökünde km-legal.json; kodmob-frontend/vite/legal.js): çatının ve profilin belgeleri (grup, sıra,
 *   modül, şablon güncelleme tarihi, dil başına başlık, açıklama, giriş ve şablon), çatının modüllerinin parçaları.
 * - Kurulu paketlerin `legal/` klasörü (çalışma anında, derlemesiz): paketin kendi belgeleri (`legal/<ad>/doc.json` +
 *   `<dil>.html`; başlık, açıklama, giriş tanımda dil başına; modülü paketin kendisi) ve başka belgelere parçaları
 *   (`legal/<belge>/<yer>.<dil>.html`; sıra `legal/legal.json` `order`). Derlemede aynı adlı belge varsa paketinki
 *   alınmaz (profil değiştirir).
 *
 * Açık belge: modülü yok ya da projede açık.
 */
final class LegalDocs
{
    private const NAME = '/^[a-z][a-zA-Z0-9]{1,40}$/';

    private const PART = '/^([a-z][a-zA-Z0-9]{0,40})\.([a-z]{2}(?:-[A-Z]{2})?)\.html$/';

    /** @var array<string,array> site kökü → km-legal.json */
    private static array $cache = [];

    /** @var array<string,array<string,array>> paketlerin imzası → paket → legal/ klasörü */
    private static array $packages = [];

    /** @return array{groups:array<string,array<string,string>>,docs:array<string,array>,parts:array<string,array>} */
    public static function manifest(): array
    {
        $root = Paths::siteRoot();
        if (! array_key_exists($root, self::$cache)) {
            $file = $root.'/km-legal.json';
            $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
            self::$cache[$root] = (is_array($data) ? $data : []) + ['groups' => [], 'docs' => [], 'parts' => []];
        }

        return self::$cache[$root];
    }

    public static function forget(): void
    {
        self::$cache = self::$packages = [];
    }

    /**
     * Bütün belgeler (modülü kapalı olanlar dahil): derlemeninkiler ve paketlerinki, grup (derlemedeki grup sırası) ve
     * sıra düzeninde.
     *
     * @return array<string,array>
     */
    public static function all(): array
    {
        $manifest = self::manifest();
        $docs = (array) $manifest['docs'];
        foreach (self::packages() as $legal) {
            $docs += $legal['documents'];
        }
        $groups = array_flip(array_keys(self::groups()));
        uasort($docs, static fn (array $a, array $b) => [$groups[$a['group'] ?? ''] ?? PHP_INT_MAX, $a['order'] ?? 0] <=> [$groups[$b['group'] ?? ''] ?? PHP_INT_MAX, $b['order'] ?? 0]);

        return $docs;
    }

    /** @return array<string,array> açık belgeler (grup ve sıra düzeninde) */
    public static function active(): array
    {
        return array_filter(self::all(), static fn (array $doc) => empty($doc['module']) || Modules::enabled((string) $doc['module']));
    }

    public static function find(string $name): ?array
    {
        return self::active()[$name] ?? null;
    }

    /**
     * Modüllerin parçaları (LegalParts): derlemenin (çatının modülleri) ve kurulu paketlerin; aynı anahtarda paketinki.
     *
     * @return array<string,array{order:int,docs:array<string,array<string,array<string,string>>>}>
     */
    public static function parts(): array
    {
        $parts = [];
        foreach ((array) self::manifest()['parts'] as $key => $source) {
            $parts[(string) $key] = ['order' => (int) ($source['order'] ?? 50), 'docs' => (array) ($source['docs'] ?? [])];
        }
        foreach (self::packages() as $key => $legal) {
            if ($legal['docs'] !== []) {
                $parts[$key] = ['order' => $legal['order'], 'docs' => $legal['docs']];
            }
        }

        return $parts;
    }

    /** Şablonun dili: istenen dil, yoksa İngilizcesi, o da yoksa ilki (parçalar da bu dilden). */
    public static function templateLocale(array $doc, string $locale): string
    {
        $templates = (array) ($doc['templates'] ?? []);

        return isset($templates[$locale]) ? $locale : (isset($templates['en']) ? 'en' : (string) array_key_first($templates));
    }

    /** Belgenin o dildeki şablonu; yoksa İngilizcesi, o da yoksa ilki. */
    public static function template(array $doc, string $locale): string
    {
        return (string) (((array) ($doc['templates'] ?? []))[self::templateLocale($doc, $locale)] ?? '');
    }

    public static function title(array $doc, string $locale): string
    {
        return self::pick((array) ($doc['titles'] ?? []), $locale);
    }

    public static function description(array $doc, string $locale): string
    {
        return self::pick((array) ($doc['descriptions'] ?? []), $locale);
    }

    public static function lead(array $doc, string $locale): string
    {
        return self::pick((array) ($doc['leads'] ?? []), $locale);
    }

    public static function groupLabel(string $group, string $locale): string
    {
        return self::pick((array) (self::groups()[$group] ?? []), $locale) ?: $group;
    }

    /**
     * Gruplar ve etiketleri, sırayla: derlemeninkiler (çatının `general`ı, profilinkiler), sonra paketlerinki (paketin
     * `legal/legal.json` `groups`; paketlerin `order` sırasıyla, aynı grubu önce tanımlayanınki).
     *
     * @return array<string,array<string,string>>
     */
    public static function groups(): array
    {
        $groups = (array) self::manifest()['groups'];
        $packages = self::packages();
        uasort($packages, static fn (array $a, array $b) => $a['order'] <=> $b['order']);
        foreach ($packages as $legal) {
            $groups += $legal['groups'];
        }

        return $groups;
    }

    /**
     * Paketin `legal/` klasörü: kendi belgeleri ve başka belgelere parçaları. Bozuk tanım ya da şablon atlanır (kurulurken
     * ToolManifest denetler; sayfa yine çizilir).
     *
     * @return array{order:int,groups:array<string,array<string,string>>,docs:array<string,array<string,array<string,string>>>,documents:array<string,array>}
     */
    public static function read(string $dir, string $key): array
    {
        $out = ['order' => 50, 'groups' => [], 'docs' => [], 'documents' => []];
        if (! is_dir($dir)) {
            return $out;
        }
        $settings = is_file($dir.'/legal.json') ? json_decode((string) file_get_contents($dir.'/legal.json'), true) : null;
        if (is_int($settings['order'] ?? null)) {
            $out['order'] = $settings['order'];
        }
        foreach ((array) ($settings['groups'] ?? []) as $group => $labels) {
            if (is_string($group) && preg_match('/^[a-z][a-zA-Z0-9]*$/', $group) && is_array($labels)) {
                $out['groups'][$group] = array_map('strval', array_filter($labels, 'is_string'));
            }
        }
        foreach (glob($dir.'/*', GLOB_ONLYDIR) ?: [] as $folder) {
            $name = basename($folder);
            if (! preg_match(self::NAME, $name)) {
                continue;
            }
            if (is_file($folder.'/doc.json')) {
                if (($doc = self::document($folder, $key)) !== null) {
                    $out['documents'][$name] = $doc;
                }

                continue;
            }
            foreach (glob($folder.'/*.html') ?: [] as $file) {
                if (preg_match(self::PART, basename($file), $m) && ($html = self::checked(rtrim((string) file_get_contents($file)))) !== null) {
                    $out['docs'][$name][$m[1]][$m[2]] = $html;
                }
            }
        }

        return $out;
    }

    /** @return array<string,array> kurulu paketler → legal/ klasörü */
    private static function packages(): array
    {
        $id = Extensions::signature();
        if (! isset(self::$packages[$id])) {
            self::$packages[$id] = [];
            foreach (Extensions::loaded() as $key => $tool) {
                if (is_dir($tool->dir.'/legal')) {
                    self::$packages[$id][(string) $key] = self::read($tool->dir.'/legal', (string) $key);
                }
            }
        }

        return self::$packages[$id];
    }

    /** Paketin belgesi (derlemenin belge biçiminde; `package`: çalışma anında katılır, LegalRoutes rotasını kurar). */
    private static function document(string $folder, string $key): ?array
    {
        $def = json_decode((string) file_get_contents($folder.'/doc.json'), true);
        if (! is_array($def) || ! is_array($def['paths'] ?? null) || $def['paths'] === [] || ! is_array($def['title'] ?? null)) {
            return null;
        }
        $templates = [];
        foreach (glob($folder.'/*.html') ?: [] as $file) {
            if (preg_match('/^([a-z]{2}(?:-[A-Z]{2})?)\.html$/', basename($file), $m) && ($html = self::checked(trim((string) file_get_contents($file)))) !== null) {
                $templates[$m[1]] = $html;
            }
        }

        return $templates === [] ? null : [
            'group' => (string) ($def['group'] ?? 'general'),
            'order' => is_numeric($def['order'] ?? null) ? +$def['order'] : 50,
            'module' => $key,
            'updated' => (string) ($def['updated'] ?? ''),
            'paths' => array_map('strval', $def['paths']),
            'titles' => array_map('strval', $def['title']),
            'descriptions' => array_map('strval', (array) ($def['description'] ?? [])),
            'leads' => array_map('strval', (array) ($def['lead'] ?? [])),
            'templates' => $templates,
            'package' => true,
        ];
    }

    /** Şablon blok şablon dilinde ve satır içi stil / betik yok (CSP); değilse null. */
    private static function checked(string $html): ?string
    {
        if ($html === '' || preg_match('/\sstyle\s*=|<script\b/i', $html)) {
            return null;
        }
        try {
            Template::parse($html);
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $html;
    }

    /** @param array<string,string> $byLocale */
    private static function pick(array $byLocale, string $locale): string
    {
        return (string) ($byLocale[$locale] ?? $byLocale[Locales::default()] ?? reset($byLocale) ?: '');
    }
}
