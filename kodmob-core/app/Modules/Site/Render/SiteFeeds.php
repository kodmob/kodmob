<?php

namespace App\Modules\Site\Render;

use App\Core\Content\ContentRepository;
use App\Core\Content\ContentType;
use App\Core\Content\MediaPayload;
use App\Core\Content\Record;
use App\Core\Content\Types;
use App\Core\Support\Clock;
use App\Core\Support\SiteManifest;
use App\Modules\Blog\BlogPosts;
use App\Modules\Seo\Seo;
use App\Modules\Seo\Services\Llms;
use App\Modules\Seo\Services\PageMeta;
use App\Modules\Seo\Services\SeoMeta;
use Illuminate\Support\Facades\DB;

/**
 * Sayfa dışındaki çıktılar: site haritası (tek dosya ya da parçalar ve dizini, XSL görünümü), blog RSS'i
 * ve llms.txt. Renderer'ın parçası (yöntemleri onun).
 */
trait SiteFeeds
{
    /**
     * Site haritası. Kendi sayfası olan türlerin yayındaki kayıtları toplamı SITEMAP_PART'ı aşmıyorsa tek dosya
     * (`$part` boş); aşıyorsa /sitemap.xml parçaların dizini olur: `pages` (sabit sayfalar ve blog) ve tür başına
     * SITEMAP_PART kayıtlık `<kayıt adı>-<n>` (her parça yalnızca kendi kayıtlarını okur). Bilinmeyen parça: boş
     * metin (404).
     */
    public function sitemap(string $part = ''): string
    {
        $parts = $this->sitemapParts();
        if ($part === '') {
            return $parts === [] ? $this->urlset(null) : $this->sitemapIndex($parts);
        }

        return in_array($part, $parts, true) ? $this->urlset($part) : '';
    }

    /**
     * Site haritasındaki bütün sayfa adresleri, parçalar dahil (IndexNow'a elle gönderim); en çok `$limit`.
     *
     * @return list<string>
     */
    public function sitemapUrls(int $limit): array
    {
        $urls = [];
        foreach ($this->sitemapParts() ?: [null] as $part) {
            preg_match_all('#<url>\s*<loc>([^<]+)</loc>#', $this->urlset($part), $m);
            array_push($urls, ...array_map(static fn ($u) => html_entity_decode($u, ENT_XML1), $m[1]));
            if (count($urls) >= $limit) {
                break;
            }
        }

        return array_slice($urls, 0, $limit);
    }

    /** @return list<string> parça adları; site küçükse boş (tek dosya) */
    private function sitemapParts(): array
    {
        $counts = [];
        foreach (Types::paged() as $kind => $type) {
            $counts[$kind] = DB::table('contents')->where('type', $type->postType())->where('status', 'publish')->whereNull('deleted_at')->count();
        }
        if (array_sum($counts) <= self::SITEMAP_PART) {
            return [];
        }
        $parts = ['pages'];
        foreach ($counts as $kind => $count) {
            for ($n = 1; $n <= (int) ceil($count / self::SITEMAP_PART); $n++) {
                $parts[] = $kind.'-'.$n;
            }
        }

        return $parts;
    }

    /**
     * Kategori sayfalarının dillerdeki adresleri; liste sayfası site haritasındaysa (`$static`).
     *
     * @param  array<string,array<string,string>>  $static  rota adı → dil → adres
     * @return list<array<string,string>>
     */
    private function termPages(array $static): array
    {
        $out = [];
        foreach ($this->router->manifest()['routes'] as $route) {
            $list = $route['list'] ?? null;
            if (! is_array($list) || empty($list['terms']) || isset($out[$route['name']]) || ! isset($static[$route['name']])) {
                continue;
            }
            $taxonomy = Types::get((string) ($list['type'] ?? ''))?->taxonomyOf((string) $list['terms']);
            $out[$route['name']] = [];
            foreach ($taxonomy?->records(true) ?? [] as $record) {
                $alternates = [];
                foreach ($static[$route['name']] as $locale => $path) {
                    $slug = (string) ($taxonomy->localize($record, (string) $locale)['slug'] ?? '');
                    if ($slug !== '' && $path !== $this->router->homeOf((string) $locale)) {
                        $alternates[$locale] = $path.rawurlencode($slug).'/';
                    }
                }
                if ($alternates !== []) {
                    $out[$route['name']][] = $alternates;
                }
            }
        }

        return array_merge(...array_values($out));
    }

    /** @param list<string> $parts */
    private function sitemapIndex(array $parts): string
    {
        $site = rtrim($this->router->manifest()['siteUrl'], '/');
        $rows = array_map(function (string $part) use ($site) {
            $lastmod = $this->partLastmod($part);

            return '  <sitemap><loc>'.self::x($site.'/sitemap-'.$part.'.xml').'</loc>'.($lastmod !== null ? '<lastmod>'.self::x($lastmod).'</lastmod>' : '').'</sitemap>';
        }, $parts);

        return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<sitemapindex xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\" xmlns:xhtml=\"http://www.w3.org/1999/xhtml\">\n".$this->sitemapViewer()."\n".implode("\n", $rows)."\n</sitemapindex>\n";
    }

    /**
     * Tarayıcıda okunabilir görünüm (public/assets/sitemap/sitemap.js): XML'i tabloya çevirir. XSLT kullanılmaz (Chrome 2026
     * Kasım'da kaldırdı); XHTML ad alanındaki betiği tarayıcı çalıştırır, arama motoru tanımadığı öğeyi yok sayar.
     * `data-site`: başlıkta gösterilen site adı.
     */
    private function sitemapViewer(): string
    {
        $name = (string) ($this->router->manifest()['strings'][$this->router->defaultLocale()]['siteName'] ?? '');

        return '  <xhtml:script src="/assets/sitemap/sitemap.js" defer="defer" data-site="'.self::x($name).'"/>';
    }

    /** Parçanın son değişikliği (türün parçası: kayıtlarının en yenisi); sabit sayfalarda tarih uydurulmaz. */
    private function partLastmod(string $part): ?string
    {
        foreach (Types::paged() as $kind => $type) {
            if (preg_match('/^'.preg_quote($kind, '/').'-(\d+)$/', $part, $hit)) {
                $ids = DB::table('contents')->where('type', $type->postType())->where('status', 'publish')->whereNull('deleted_at')
                    ->orderBy('id')->offset(((int) $hit[1] - 1) * self::SITEMAP_PART)->limit(self::SITEMAP_PART)->pluck('id');
                $latest = $ids->isEmpty() ? null : DB::table('contents')->whereIn('id', $ids)->max('updated_at');

                return $latest !== null ? Clock::atom((string) $latest) : null;
            }
        }

        return null;
    }

    /**
     * Türün site haritasındaki kayıtları: hepsi (`$chunk` null) ya da kimlik sırasıyla n. parça.
     *
     * @return list<Record>
     */
    private static function sitemapRecords(ContentType $type, ?int $chunk): array
    {
        if ($chunk === null) {
            return $type->records(true);
        }
        $ids = DB::table('contents')->where('type', $type->postType())->where('status', 'publish')->whereNull('deleted_at')
            ->orderBy('id')->offset(($chunk - 1) * self::SITEMAP_PART)->limit(self::SITEMAP_PART)->pluck('id')->map(fn ($id) => (int) $id)->all();

        return ContentRepository::many($type->postType(), $ids);
    }

    /** `$part`: null bütün site (tek dosya), `pages` ya da `<kayıt adı>-<n>`. */
    private function urlset(?string $part): string
    {
        $m = $this->router->manifest();
        $site = rtrim($m['siteUrl'], '/');
        $rows = [];
        // SEO modülü (site haritası) açıksa: son değişiklik ve görseller; noindex sayfalar haritaya girmez.
        $extras = Seo::on('sitemap');
        $images = $extras && (bool) Seo::setting('seo.sitemap_images');
        $noindex = Seo::on('meta') ? SeoMeta::noindexSet() : [];
        $pageMeta = Seo::on('meta') ? PageMeta::all() : [];
        $router = $this->router;
        $default = $router->defaultLocale();
        // Yalnızca yayındaki diller; birden çok dil varsa x-default varsayılan dildeki karşılık.
        $add = static function (array $alternates, ?string $lastmod = null, array $pictures = []) use (&$rows, $site, $extras, $images, $router, $default) {
            $alternates = array_filter($alternates, static fn ($code) => $router->isActive((string) $code), ARRAY_FILTER_USE_KEY);
            $xDefault = count($alternates) > 1 ? ($alternates[$default] ?? reset($alternates)) : null;
            foreach ($alternates as $href) {
                $links = '';
                foreach ($alternates as $code => $alt) {
                    $links .= "\n    <xhtml:link rel=\"alternate\" hreflang=\"".self::x($router->hreflang((string) $code)).'" href="'.self::x($site.$alt).'"/>';
                }
                if ($xDefault !== null) {
                    $links .= "\n    <xhtml:link rel=\"alternate\" hreflang=\"x-default\" href=\"".self::x($site.$xDefault).'"/>';
                }
                if ($extras && $lastmod) {
                    $links .= "\n    <lastmod>".self::x($lastmod).'</lastmod>';
                }
                if ($images) {
                    foreach (array_slice($pictures, 0, 20) as $picture) {
                        $links .= "\n    <image:image><image:loc>".self::x(str_starts_with($picture, 'http') ? $picture : $site.$picture).'</image:loc></image:image>';
                    }
                }
                $rows[] = '  <url>'."\n    <loc>".self::x($site.$href).'</loc>'.$links."\n  </url>";
            }
        };

        $static = [];
        foreach ($m['routes'] as $route) {
            if (! empty($route['path']) && ! empty($route['sitemap']) && empty($pageMeta[$route['name']][$route['locale']]['noindex']) && ! self::routeOff($route)) {
                $static[$route['name']][$route['locale']] = $route['path'];
            }
        }
        $pages = $part === null || $part === 'pages';
        foreach ($pages ? $static : [] as $alternates) {
            $add($alternates);
        }
        // Sayfalı listenin kategori sayfaları (`/ilanlar/meyve/`; rotanın `list.terms`'i): kategori o dilde yayındaysa.
        foreach ($pages ? $this->termPages($static) : [] as $alternates) {
            $add($alternates);
        }
        foreach ($this->recordEntries($part, $noindex, $images) as [$alternates, $lastmod, $pictures]) {
            $add($alternates, $lastmod, $pictures);
        }
        foreach ($pages ? $this->postEntries($noindex, $images) : [] as [$alternates, $lastmod, $pictures]) {
            $add($alternates, $lastmod, $pictures);
        }

        $ns = $images ? ' xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"' : '';

        return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\" xmlns:xhtml=\"http://www.w3.org/1999/xhtml\"{$ns}>\n".$this->sitemapViewer()."\n".implode("\n", $rows)."\n</urlset>\n";
    }

    /**
     * Kendi sayfası olan türlerin kayıtları (ör. projeler): dil → adres, son değişiklik, görseller (türün görsel
     * alanlarından). `$part`: null bütün kayıtlar, `<kayıt adı>-<n>` o parça; başka parça boş.
     *
     * @param  array<string,true>  $noindex
     * @return iterable<array{0:array<string,string>,1:?string,2:list<string>}>
     */
    private function recordEntries(?string $part, array $noindex, bool $images): iterable
    {
        $pageRoutes = SiteManifest::pageRoutes();
        foreach (Types::paged() as $kind => $type) {
            $chunk = null;
            if ($part !== null) {
                if (! preg_match('/^'.preg_quote($kind, '/').'-(\d+)$/', $part, $hit)) {
                    continue;
                }
                $chunk = (int) $hit[1];
            }
            foreach (self::sitemapRecords($type, $chunk) as $record) {
                if (isset($noindex[$kind.':'.$record->id])) {
                    continue;
                }
                $alternates = [];
                foreach ($type->slugs($record->data) as $code => $slug) {
                    if ($url = $this->router->url($pageRoutes[$kind], $code, $slug)) {
                        $alternates[$code] = $url;
                    }
                }
                $pictures = [];
                if ($images) {
                    foreach ($type->imagesOf($record->data) as $id) {
                        if ($id > 0 && ($src = MediaPayload::image($id, 'large')['src'] ?? '')) {
                            $pictures[] = $src;
                        }
                    }
                }
                yield [$alternates, Clock::atom($record->updatedAt), $pictures];
            }
        }
    }

    /**
     * Yazılar, çeviri grubuyla (dil → adres), grubun son değişikliği ve kapak görselleri.
     *
     * @param  array<string,true>  $noindex
     * @return iterable<array{0:array<string,string>,1:?string,2:list<string>}>
     */
    private function postEntries(array $noindex, bool $images): iterable
    {
        foreach ((new BlogPosts)->sitemapGroups() as $group) {
            $alternates = [];
            $lastmod = null;
            $pictures = [];
            foreach ($group as $code => $post) {
                if (isset($noindex['post:'.$post['id']])) {
                    continue;
                }
                if ($url = $this->router->url('post', $code, $post['slug'])) {
                    $alternates[$code] = $url;
                    $lastmod = max((string) $lastmod, (string) Clock::atom($post['updated_at']));
                    if ($images && $post['cover_id'] && ($src = MediaPayload::image((int) $post['cover_id'], 'large')['src'] ?? '')) {
                        $pictures[$src] = $src;
                    }
                }
            }
            if ($alternates) {
                yield [$alternates, $lastmod, array_values($pictures)];
            }
        }
    }

    /** /llms.txt ve /llms-full.txt (SEO modülü llms açıkken). */
    public function llms(bool $full): string
    {
        return Llms::build($full);
    }

    public function rss(string $locale): string
    {
        $m = $this->router->manifest();
        $site = rtrim($m['siteUrl'], '/');
        $s = $m['strings'][$locale];
        $blog = $site.$this->router->url('blog', $locale);
        $items = [];
        foreach ((new BlogPosts)->publicList($locale) as $post) {
            $url = self::x($site.$this->router->url('post', $locale, $post['slug']));
            $items[] = "    <item>\n      <title>".self::x($post['title'])."</title>\n      <link>{$url}</link>\n      <guid isPermaLink=\"true\">{$url}</guid>\n      <pubDate>".gmdate(DATE_RSS, (int) strtotime($post['date']))."</pubDate>\n      <description>".self::x($post['excerpt'])."</description>\n    </item>";
        }

        return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<rss version=\"2.0\" xmlns:atom=\"http://www.w3.org/2005/Atom\">\n  <channel>\n"
            .'    <title>'.self::x($s['blogTitle'])."</title>\n"
            .'    <link>'.self::x($blog)."</link>\n"
            .'    <atom:link href="'.self::x($blog.'feed.xml')."\" rel=\"self\" type=\"application/rss+xml\"/>\n"
            .'    <description>'.self::x($s['blogDescription'])."</description>\n"
            ."    <language>{$locale}</language>\n"
            .implode("\n", $items)."\n  </channel>\n</rss>\n";
    }
}
