<?php

namespace App\Modules\Site\Legal;

/**
 * Paketlerin yasal belgelerinin rotaları, çalışma anında (paket kurulunca belgesi sitede açılır; derleme gerekmez).
 * ModulePages rota tablosuna katar (Router; Laravel'siz render.php için storage/framework/module-routes.json).
 *
 * - Adres derlemenin yasal özet sayfasının (`legal`) altında: `/yasal/` + paketin `paths`'i (o dilde yoksa İngilizcesi,
 *   o da yoksa ilki), dilin önekiyle.
 * - Kabuk derlemenin yasal belge kabuğu (km-manifest `legalShells`; vite/legal.js legalShellRoute): başlığı ve girişi
 *   LegalSsr, <head>'i Renderer (rotanın `title`, `description`) doldurur.
 * - Derlemede aynı adlı ya da aynı adresli rota varsa paketinki alınmaz (profil kendi belgesini yazmıştır).
 */
final class LegalRoutes
{
    /**
     * @param  array<string,mixed>  $manifest  km-manifest.json
     * @return list<array<string,mixed>>
     */
    public static function runtime(array $manifest): array
    {
        $shells = (array) ($manifest['legalShells'] ?? []);
        $hubs = $taken = $paths = [];
        foreach ((array) ($manifest['routes'] ?? []) as $route) {
            $taken[(string) $route['name']] = true;
            $paths[(string) ($route['path'] ?? $route['pattern'] ?? '')] = true;
            if ($route['name'] === 'legal' && isset($route['path'], $route['locale'])) {
                $hubs[(string) $route['locale']] = (string) $route['path'];
            }
        }
        $out = [];
        foreach (LegalDocs::active() as $name => $doc) {
            if (empty($doc['package']) || isset($taken[$name])) {
                continue;
            }
            foreach ($hubs as $locale => $hub) {
                $slug = (string) ($doc['paths'][$locale] ?? $doc['paths']['en'] ?? reset($doc['paths']));
                $path = $hub.$slug.'/';
                if (! isset($shells[$locale]) || isset($paths[$path])) {
                    continue;
                }
                $out[] = [
                    'name' => $name,
                    'locale' => $locale,
                    'path' => $path,
                    'shell' => (string) $shells[$locale],
                    'needs' => [],
                    'module' => (string) $doc['module'],
                    'legal' => $name,
                    'runtime' => true,
                    'sitemap' => true,
                    'title' => LegalDocs::title($doc, $locale),
                    'description' => LegalDocs::description($doc, $locale),
                    'noindex' => false,
                ];
            }
        }

        return $out;
    }
}
