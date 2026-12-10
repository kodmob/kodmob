<?php

namespace App\Modules\Site\Render;

use App\Core\Content\ContentRepository;
use App\Core\Content\ContentType;
use App\Core\Content\Languages;
use App\Core\Content\MediaPayload;
use App\Core\Content\PageCache;
use App\Core\Content\Record;
use App\Core\Content\SlugHistory;
use App\Core\Content\Types;
use App\Core\Modules;
use App\Core\Support\Clock;
use App\Core\Support\SiteManifest;
use App\Core\Support\Text;
use App\Modules\Blog\BlogPosts;
use App\Modules\Content\PageData;
use App\Modules\Content\PageTexts;
use App\Modules\Seo\Seo;
use App\Modules\Seo\Services\Llms;
use App\Modules\Seo\Services\PageMeta;
use App\Modules\Seo\Services\SeoContent;
use App\Modules\Seo\Services\SeoHead;
use App\Modules\Seo\Services\SeoMeta;
use App\Modules\Site\Blocks\BlockLibrary;
use App\Modules\Site\Blocks\Layouts;
use App\Modules\Site\Blocks\ZoneSsr;
use App\Modules\Site\Legal\LegalSsr;
use App\Modules\Site\Pages\PageSwitch;
use App\Modules\Site\Pages\PageType;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Sayfa kabuğunu (dist'teki HTML) içerikle tamamlar: veri sayfaya JSON olarak
 * gömülür (`#km-data`; içeriği Alpine çizer), panelden değiştirilen sayfa
 * metinleri yerleştirilir (Content\PageTexts), detay sayfalarına başlık,
 * açıklama, canonical, hreflang, Open Graph ve JSON-LD eklenir. Ayrıca
 * sitemap.xml, blog RSS'i ve llms.txt üretir. Giriş noktası: public/render.php → SitePage.
 *
 * Diller: hreflang, x-default, og:locale:alternate ve site haritası yalnızca yayındaki
 * dilleri gösterir (Router::activeLocales; dil kaydı). Statik kabuklar derlemedeki bütün
 * dillerin bağlantısını taşır; pasif dilinki burada çıkarılır.
 *
 * SEO modülü açıksa (Modules\Seo) başlık/açıklama düzenlemeleri, noindex, canonical,
 * paylaşım görseli, doğrulama etiketleri ve kurum şeması da burada uygulanır (SeoHead).
 */
final class Renderer
{
    private const DATA_TAG = '<script type="application/json" id="km-data">null</script>';

    /** Site haritasının parçası başına kayıt (dil başına bir adres: 10 dile kadar 50 bin adres sınırının altında). */
    public const SITEMAP_PART = 5000;

    /** @var list<string> son çizilen sayfanın önbellek etiketleri (PageCache) */
    private array $tags = [];

    public function __construct(private readonly Router $router) {}

    /**
     * Son çizilen sayfanın önbellek etiketleri: gösterdiği listeler (`need.<ad>`), kayıt sayfasında kaydın kendisi
     * (`entry.<kayıt adı>.<kimlik>`), 404'te `derived`. Kayıt sayfasının kendi türünün listesi ("benzerler",
     * PageData::RELATED) bilerek etiketlenmez: yeni kayıt o türün bütün kayıt sayfalarını silmesin; o liste
     * önbelleğin süresiyle (1 gün) tazelenir. Rotanın `needs`'inde ya da her sayfada geliyorsa etiketlenir.
     *
     * @return list<string>
     */
    public function tags(): array
    {
        return $this->tags;
    }

    /**
     * Kayıt bulunamazsa adres geçmişine bakılır (Core\Content\SlugHistory): adresi değişen kayıt
     * 301 ile yeni adresine, silinen kaydın adresi 410 (404 sayfasıyla) döner.
     *
     * @return array{0:int,1:string,2?:array<string,string>} durum kodu, HTML, başlıklar
     */
    public function page(array $match, bool $preview = false): array
    {
        $route = $match['route'];
        // Sayfa düzenleyicinin bölgeleri (Site\Blocks): blokların veri ihtiyacı sayfanınkine eklenir (Son yazılar → posts).
        $layouts = $this->layouts((string) $route['name'], $preview);
        $needs = array_values(array_unique([...(array) ($route['needs'] ?? []), ...ZoneSsr::needs($layouts, $preview)]));
        // Sayfalı liste (rotanın `list`'i): istenen sayfa, adresteki kategori ve süzme (Router::listed, render.php).
        $list = is_array($route['list'] ?? null) ? ['page' => 1, 'term' => '', ...($match['list'] ?? []), 'query' => (array) ($match['query'] ?? [])] + $route['list'] : null;
        // Projede kapalı aracın sayfası (rotanın `module`'ü; Araç Pazarı) ya da panelden kapatılan sayfa: bulunamadı.
        $data = self::routeOff($route) ? ['notFound' => true] : PageData::build($route['name'], $match['locale'], $match['slug'], $needs, $list);
        // Kategori adresi sanılan kayıt adresi (`/ilanlar/:slug/` kalıbıyla aynı yer): kategori yoksa kayıt sayfası.
        if (! empty($data['notFound']) && isset($match['or'])) {
            // Son kalıplar zinciri (Router::findLast): adresi değişmiş kayıt sıradakine düşmeden yeni adresine.
            if (! empty($route['last']) && ! empty($route['dynamic'])) {
                $moved = SlugHistory::resolve((string) $route['dynamic'], $match['locale'], $match['slug'], fn (string $locale, string $slug) => $this->router->url($route['name'], $locale, $slug));
                if (isset($moved['location'])) {
                    return [301, '', ['Location' => $moved['location']]];
                }
            }

            return $this->page($match['or'], $preview);
        }
        // Modülün verdiği sayfa (PageData::provide): eski adres yönlenir; iç anahtarlar ziyaretçiye gitmez.
        if (isset($data['_redirect'])) {
            return [301, '', ['Location' => (string) $data['_redirect']]];
        }
        $provided = ['head' => $data['_head'] ?? null, 'tags' => (array) ($data['_tags'] ?? []), 'ssr' => (string) ($data['_ssr'] ?? '')];
        unset($data['_head'], $data['_tags'], $data['_ssr']);
        $status = $match['status'];
        $scoped = [];
        if (($route['dynamic'] ?? '') === 'page') {
            [$data, $layouts, $scoped] = $this->blockPage($data, $layouts, $match, $needs, $preview);
        }

        if (! empty($data['notFound'])) {
            $resolved = ! empty($route['dynamic'])
                ? SlugHistory::resolve((string) $route['dynamic'], $match['locale'], $match['slug'], fn (string $locale, string $slug) => $this->router->url($route['name'], $locale, $slug))
                : null;
            if (isset($resolved['location'])) {
                return [301, '', ['Location' => $resolved['location']]];
            }
            $match = $this->router->notFound($match['locale']);
            if ($match['kind'] !== 'page') {
                return [404, 'Not found'];
            }
            $route = $match['route'];
            $layouts = $this->layouts((string) $route['name'], $preview);
            $data = PageData::build('notFound', $match['locale']);
            $status = isset($resolved['gone']) ? 410 : 404;
            if ($status === 410) {
                // 404 sayfası "içerik kaldırıldı" metniyle.
                $data['gone'] = true;
            }
            // Kayıt başka dillerde var: 404 sayfasında "şu dillerde mevcut" (dil seçici de bunlara gider).
            if (! empty($resolved['available'])) {
                $data['available'] = array_map(
                    static fn (string $code, string $href) => ['code' => $code, 'label' => (string) (Languages::find($code)['native'] ?? $code), 'url' => $href],
                    array_keys($resolved['available']),
                    $resolved['available']
                );
            }
        }

        // Çalışma anında eklenen sayfa (ModulePages: modülün sayfası ya da paketin yasal belgesi): kabuk ortak derlendi.
        $runtime = ! empty($route['fragment']) || ! empty($route['runtime']);
        // Kayıt sayfasında dil karşılıkları kaydın çevirilerinden (tarayıcıdaki içerik deposu; entry.slugs).
        if ($runtime && empty($data['notFound']) && empty($data['entry']) && ! isset($data['available'])) {
            // Dil seçici bu sayfanın diğer dillerdeki adresine (kabuk dilden bağımsız derlendi).
            $alternates = ModulePages::head($route, $match['locale'], $this->router, $match['slug'])['alternates'];
            $data['available'] = array_map(
                static fn (string $code, string $href) => ['code' => $code, 'label' => (string) (Languages::find($code)['native'] ?? $code), 'url' => $href],
                array_keys($alternates),
                $alternates
            );
        }
        if (isset($data['list'])) {
            // Sayfalayıcının adresleri ön yüzde de kurulabilsin (ListPage::url ile aynı).
            $data['list'] += [
                'base' => ListPage::url($route, $data['list'], 1),
                // Kategorisiz liste adresi (kategori hapları buna kategori adresini ekler; ui/list-filter).
                'root' => ListPage::url($route, ['term' => null] + $data['list'], 1),
                'word' => (string) ($route['list']['page'] ?? 'page'),
            ];
        }
        $this->tags = [...$this->tagsOf($route, $needs, $data, $status), ...(empty($data['notFound']) ? $provided['tags'] : [])];
        $html = $this->router->shell($match['shell'], $match['locale']);
        // Modülün sayfası (ModulePages): genel kabuğa modülün parçası, stili ve betiği; bölgeleri aşağıda çizilir.
        if (! empty($route['fragment'])) {
            $html = ModulePages::apply($html, $route, $match['locale'], $this->router);
            if (! empty($route['pattern']) && ! empty($data['entry'])) {
                $html = ModulePages::named($html, (string) $route['name'], (string) ($route['dynamic'] ?? ''));
            }
        } elseif ($runtime && empty($data['notFound'])) {
            $html = ModulePages::named($html, (string) $route['name']);
        }
        // Derlenmiş sayfanın çalışma anındaki rotalara bağlantısı (`km://route/contactNotice`: paketin yasal belgesi).
        $html = ModulePages::routeLinks($html, $match['locale'], $this->router);
        // Tarayıcının rota bilgisine paket rotaları (adres, kayıt kalıbı, liste → kayıt rotası).
        $html = ModulePages::clientRoutes($html, $match['locale'], $this->router);
        // Bölgeler önce: blokların liste şablonları (Son yazılar) aşağıda ListSsr'dan geçer.
        $html = ZoneSsr::apply($html, $layouts, $match['locale'], $this->router, $preview, $scoped);
        // Yuvalar (`<!--km:slot ad-->`): açık modüllerin başka sayfaya kattığı parçalar (Hesabım'ın bölümleri, profilin
        // düğmeleri, İletişim bloğunun formu). Bölgelerden sonra: bloğun içindeki yuva da dolar.
        $html = ModulePages::fillSlots($html, $match['locale'], $this->router);
        // Yasal belgeler (Site\Legal): metin, içindekiler, yan menü; açık modüllere ve Proje Ayarları › Yasal'a göre.
        $html = LegalSsr::apply($html, $route, $match['locale'], $this->router);
        // Kayıt sayfası: başlık ve metin sunucuda HTML'e (JS çalıştırmayan botlar için).
        if (! empty($route['pattern']) && ! empty($data['entry'])) {
            $html = EntrySsr::apply($html, $data['entry']);
        } elseif ($provided['ssr'] !== '' && is_array($data[$provided['ssr']] ?? null)) {
            $html = EntrySsr::apply($html, $data[$provided['ssr']], $provided['ssr']);
        }
        // Liste öğeleri (projeler, blog, ana sayfa kartları) de sunucuda; Alpine açılınca yerine geçer.
        $html = ListSsr::apply($html, $data, fn (string $name, string $slug) => $this->router->url($name, $match['locale'], $slug));
        $html = str_replace(self::DATA_TAG, '<script type="application/json" id="km-data">'.self::json($data).'</script>', $html);
        $site = rtrim($this->router->manifest()['siteUrl'], '/');
        if (! empty($route['pattern']) && ! empty($data['entry'])) {
            [$title, $head, $seo] = $this->entryHead($route, $match['locale'], $data['entry']);
            $html = preg_replace('#<title>.*?</title>#s', '<title>'.self::e($title).'</title>', $html, 1) ?? $html;
            $html = str_replace('<!--km:head-->', $head, $html);
            $html = SeoHead::entryPage($html, $match['locale'], $site, $seo['noindex'], str_contains($head, 'og:image'));
        } elseif (is_array($provided['head']) && empty($data['notFound'])) {
            [$title, $head] = $this->providedHead($provided['head'], $match['locale'], $site);
            $html = preg_replace('#<title>.*?</title>#s', '<title>'.self::e($title).'</title>', $html, 1) ?? $html;
            $html = str_replace('<!--km:head-->', $head, $html);
            $html = SeoHead::entryPage($html, $match['locale'], $site, ! empty($provided['head']['noindex']), str_contains($head, 'og:image'));
            if ($runtime && (! empty($provided['head']['noindex']) || ! empty($route['noindex']))) {
                $html = self::noindex($html);
            }
        } elseif ($runtime && empty($data['notFound'])) {
            [$title, $head, $noindex] = $this->moduleHead($route, $match['locale'], $match['slug'], $site);
            $html = preg_replace('#<title>.*?</title>#s', '<title>'.self::e($title).'</title>', $html, 1) ?? $html;
            $html = str_replace('<!--km:head-->', $head, $html);
            $html = SeoHead::entryPage($html, $match['locale'], $site, $noindex, false);
            if ($noindex) {
                $html = self::noindex($html);
            }
        } elseif (empty($route['pattern'])) {
            $html = SeoHead::staticPage($html, $route, $match['locale'], $site);
        }
        $html = isset($data['list']) ? ListPage::apply($html, $route, $data['list'], $site) : str_replace(ListPage::PAGER, '', $html);
        $html = $this->localizeAlternates($html);
        $html = PageTexts::apply($html, $match['locale'], (array) ($this->router->manifest()['texts'] ?? []));
        // Panelden kapatılan sayfalara giden bağlantılar (menü, alt bilgi, düğmeler) gizli.
        $html = PageSwitch::hideLinks($html, $match['locale'], $this->router);

        return [$status, $html];
    }

    /**
     * @param  list<string>  $needs  rotanın ve bölgelerin ihtiyaçları
     * @return list<string>
     */
    private function tagsOf(array $route, array $needs, array $data, int $status): array
    {
        $kind = (string) ($route['dynamic'] ?? '');
        $own = $kind === 'post' ? 'posts' : ($kind !== '' ? Types::page($kind)?->name() : null);
        $hard = [...array_keys(PageData::limits($needs)), ...PageData::everyPage()];
        $tags = [];
        foreach ([...array_keys(Types::all()), 'posts'] as $name) {
            if (array_key_exists($name, $data) && ($name !== $own || in_array($name, $hard, true))) {
                $tags[] = 'need.'.$name;
            }
        }
        if ($kind !== '' && ! empty($data['entry']['id'])) {
            $tags[] = 'entry.'.$kind.'.'.(int) $data['entry']['id'];
        }
        // Gösterilen kayıtların kategori adları (`terms` alanı): kategori değişince bu sayfa da tazelenir.
        foreach ([...array_map(static fn ($t) => substr($t, 5), array_filter($tags, static fn ($t) => str_starts_with($t, 'need.'))), ...($own !== null && ! empty($data['entry']) ? [$own] : [])] as $name) {
            foreach (Types::get($name)?->shared() ?? [] as $field => $definition) {
                if (($definition['type'] ?? '') === 'terms' && ($taxonomy = Types::forPostType((string) ($definition['postType'] ?? ''))) !== null) {
                    $tags[] = 'need.'.$taxonomy->name();
                }
            }
        }
        $tags = array_values(array_unique($tags));
        if ($status !== 200) {
            $tags[] = PageCache::DERIVED;
        }

        return $tags;
    }

    /**
     * Modülün verdiği sayfanın <head>'i (PageData::provide `_head`): açıklama, kanonik adres, paylaşım kartı, yapısal veri.
     *
     * @param  array<string,mixed>  $head
     * @return array{0:string,1:string} sayfa başlığı, etiketler
     */
    private function providedHead(array $head, string $locale, string $site): array
    {
        $s = $this->router->manifest()['strings'][$locale];
        $name = (string) ($head['title'] ?? '');
        $description = (string) ($head['description'] ?? '');
        $canonical = (string) ($head['canonical'] ?? '');
        $canonical = str_starts_with($canonical, '/') ? $site.$canonical : $canonical;
        $image = (string) ($head['image'] ?? '');
        $image = str_starts_with($image, '/') ? $site.$image : $image;
        $tags = ['<meta name="description" content="'.self::e($description).'">'];
        if ($canonical !== '') {
            $tags[] = '<link rel="canonical" href="'.self::e($canonical).'">';
        }
        $tags[] = '<meta property="og:type" content="'.self::e((string) ($head['type'] ?? 'website')).'">';
        $tags[] = '<meta property="og:site_name" content="'.self::e($s['siteName']).'">';
        $tags[] = '<meta property="og:title" content="'.self::e($name).'">';
        $tags[] = '<meta property="og:description" content="'.self::e($description).'">';
        if ($canonical !== '') {
            $tags[] = '<meta property="og:url" content="'.self::e($canonical).'">';
        }
        $tags[] = '<meta property="og:locale" content="'.self::e($this->router->og($locale)).'">';
        if ($image !== '') {
            $tags[] = '<meta property="og:image" content="'.self::e($image).'">';
            $tags[] = '<meta name="twitter:card" content="summary">';
        }
        if (is_array($head['schema'] ?? null)) {
            $schema = $head['schema'] + ['url' => $canonical ?: null, 'image' => $image ?: null];
            $tags[] = '<script type="application/ld+json">'.self::json(['@context' => 'https://schema.org'] + array_filter($schema, static fn ($v) => $v !== null && $v !== '')).'</script>';
        }

        return [$name.$s['titleSuffix'], implode("\n  ", $tags)];
    }

    /**
     * Modülün sayfasının <head>'i (ModulePages; modül PageData ile kendisi vermediyse): rotanın başlığı ve açıklaması,
     * kanonik adres, yayındaki dillerdeki karşılıkları.
     *
     * @return array{0:string,1:string,2:bool} sayfa başlığı, etiketler, noindex
     */
    private function moduleHead(array $route, string $locale, string $slug, string $site): array
    {
        $head = ModulePages::head($route, $locale, $this->router, $slug);
        [$title, $tags] = $this->providedHead(['title' => $head['title'], 'description' => $head['description'], 'canonical' => $head['canonical']], $locale, $site);
        $links = [];
        foreach ($head['alternates'] as $code => $href) {
            $links[] = '<link rel="alternate" hreflang="'.self::e($this->router->hreflang((string) $code)).'" href="'.self::e($site.$href).'">';
        }
        if (count($head['alternates']) > 1) {
            $default = $head['alternates'][$this->router->defaultLocale()] ?? reset($head['alternates']);
            $links[] = '<link rel="alternate" hreflang="x-default" href="'.self::e($site.$default).'">';
        }

        return [$title, implode("\n  ", [$tags, ...$links]), $head['noindex']];
    }

    /** @return array{0:string,1:string,2:array} sayfa başlığı, <head> etiketleri, çözülmüş SEO */
    private function entryHead(array $route, string $locale, array $entry): array
    {
        $m = $this->router->manifest();
        $site = rtrim($m['siteUrl'], '/');
        $s = $m['strings'][$locale];
        $kind = (string) $route['dynamic'];
        $isPost = $kind === 'post';

        // Varsayılan: yazı başlık + özet, kayıt türün kancasından (proje "Başlık · Kısa tanım" + özet);
        // SEO modülü düzenlemeleri.
        $seo = SeoContent::resolve($kind, $entry, $locale);
        $name = $seo['title'];
        $title = $name.$s['titleSuffix'];
        $description = $seo['description'];
        $canonical = $site.$this->router->url($route['name'], $locale, $entry['slug']);
        if ($seo['canonical'] !== '') {
            $canonical = str_starts_with($seo['canonical'], '/') ? $site.$seo['canonical'] : $seo['canonical'];
        }
        $image = $seo['image'] !== '' ? (str_starts_with($seo['image'], 'http') ? $seo['image'] : $site.$seo['image'])
            : (! empty($entry['cover']['src']) ? $site.$entry['cover']['src'] : '');

        $tags = [
            '<meta name="description" content="'.self::e($description).'">',
            '<link rel="canonical" href="'.self::e($canonical).'">',
        ];
        // Kaydın yayındaki dillerdeki karşılıkları; x-default varsayılan dildeki (yoksa ilki).
        $alternates = [];
        foreach ($entry['slugs'] as $code => $slug) {
            if ($this->router->isActive((string) $code) && ($href = $this->router->url($route['name'], (string) $code, (string) $slug)) !== null) {
                $alternates[(string) $code] = $site.$href;
            }
        }
        foreach ($alternates as $code => $href) {
            $tags[] = '<link rel="alternate" hreflang="'.self::e($this->router->hreflang((string) $code)).'" href="'.self::e($href).'">';
        }
        if (count($alternates) > 1) {
            $tags[] = '<link rel="alternate" hreflang="x-default" href="'.self::e($alternates[$this->router->defaultLocale()] ?? reset($alternates)).'">';
        }
        $tags[] = '<meta property="og:type" content="'.($isPost ? 'article' : 'website').'">';
        $tags[] = '<meta property="og:site_name" content="'.self::e($s['siteName']).'">';
        $tags[] = '<meta property="og:title" content="'.self::e($name).'">';
        $tags[] = '<meta property="og:description" content="'.self::e($description).'">';
        $tags[] = '<meta property="og:url" content="'.self::e($canonical).'">';
        $tags[] = '<meta property="og:locale" content="'.self::e($this->router->og($locale)).'">';
        foreach (array_keys($alternates) as $code) {
            if ($code !== $locale && $this->router->og((string) $code) !== '') {
                $tags[] = '<meta property="og:locale:alternate" content="'.self::e($this->router->og((string) $code)).'">';
            }
        }
        if ($image !== '') {
            $tags[] = '<meta property="og:image" content="'.self::e($image).'">';
            $tags[] = '<meta name="twitter:card" content="summary_large_image">';
        }
        if ($isPost) {
            $tags[] = '<meta property="article:published_time" content="'.self::e($entry['date']).'">';
        }

        // Kırıntı yolunun ortası: kaydın listesi (rotanın `fallback`'i; adı derlemenin metinlerinden).
        $list = $isPost ? 'blog' : (string) ($route['fallback'] ?? 'home');
        $listUrl = $site.$this->router->url($list, $locale);
        $page = ['url' => $canonical, 'description' => $description, 'image' => $image, 'locale' => $locale, 'organization' => $site.'/#organization'];
        $graph = [
            $isPost ? [
                '@type' => 'BlogPosting',
                'headline' => $entry['title'],
                'description' => $description,
                'url' => $canonical,
                'inLanguage' => $locale,
                'datePublished' => $entry['date'],
                'dateModified' => $entry['modified'],
                'image' => $image ?: null,
                'author' => ['@type' => 'Person', 'name' => $entry['author']],
                'publisher' => ['@id' => $site.'/#organization'],
                'mainEntityOfPage' => $canonical,
            ] : (Types::page($kind)?->structuredData($entry, $page) ?? ['@type' => 'CreativeWork', 'name' => $entry['title'] ?? '', 'url' => $canonical]),
            [
                '@type' => 'BreadcrumbList',
                // Listesi ana sayfa olan kayıt (blok sayfası) iki basamak.
                'itemListElement' => $list === 'home' ? [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => $s['home'], 'item' => $site.$this->router->url('home', $locale)],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => $entry['title'], 'item' => $canonical],
                ] : [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => $s['home'], 'item' => $site.$this->router->url('home', $locale)],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => $s['lists'][$list] ?? $s[$list] ?? '', 'item' => $listUrl],
                    ['@type' => 'ListItem', 'position' => 3, 'name' => $entry['title'], 'item' => $canonical],
                ],
            ],
        ];
        $graph[0] = array_filter($graph[0], static fn ($v) => $v !== null && $v !== '');
        $tags[] = '<script type="application/ld+json">'.self::json(['@context' => 'https://schema.org', '@graph' => $graph]).'</script>';

        return [$title, implode("\n  ", $tags), $seo];
    }

    /**
     * Blok sayfası (Site\Pages\PageType): içeriği sayfaya özel bölgede (`page.main@<kimlik>`). Önizlemede taslak sayfa
     * da açılır. Blokların veri ihtiyacı (Son yazılar → posts) sayfanınkinde yoksa veri yeniden kurulur.
     *
     * @return array{0:array,1:array<string,?list<array>>,2:array<string,string>} veri, bölgeler, bölge → kayıt bölgesi
     */
    private function blockPage(array $data, array $layouts, array $match, array $needs, bool $preview): array
    {
        if (! empty($data['notFound']) && $preview && ($entry = (new PageType)->previewBySlug($match['slug'], $match['locale']))) {
            $data['entry'] = $entry;
            unset($data['notFound']);
        }
        $id = (int) ($data['entry']['id'] ?? 0);
        if ($id <= 0 || ! array_key_exists(PageType::ZONE, $layouts)) {
            return [$data, $layouts, []];
        }
        $key = PageType::zone($id);
        try {
            $layouts[PageType::ZONE] = Layouts::forRender([$key], $preview)[$key];
        } catch (QueryException) {
            $layouts[PageType::ZONE] = null;
        }
        $more = array_diff(ZoneSsr::needs([PageType::ZONE => $layouts[PageType::ZONE] ?? []], $preview), $needs);
        if ($more) {
            $entry = $data['entry'];
            $data = PageData::build((string) $match['route']['name'], $match['locale'], $match['slug'], [...$needs, ...$more]);
            $data['entry'] = $entry;
            unset($data['notFound']);
        }

        return [$data, $layouts, [PageType::ZONE => $key]];
    }

    /**
     * Rotanın bölgelerindeki bloklar (Site\Blocks\Layouts). Tablo henüz yoksa (sürüm yüklendi, kurulum adresi
     * çalışmadı) bölgeler kabuktaki varsayılanla kalır; sayfa yine üretilir.
     *
     * @return array<string,?list<array>>
     */
    private function layouts(string $route, bool $preview): array
    {
        $zones = BlockLibrary::zonesFor($route);
        try {
            return Layouts::forRender($zones, $preview);
        } catch (QueryException) {
            return array_fill_keys($zones, null);
        }
    }

    /** Rota projede kapalı bir modüle mi ait (`module`: sms, bir paketin anahtarı…; Core\Modules, Araç Pazarı). */
    public static function moduleOff(array $route): bool
    {
        return ! empty($route['module']) && ! Modules::enabled((string) $route['module']);
    }

    /** Rota ziyaretçiye kapalı mı: modülü kapalı ya da sayfa panelden pasife alınmış (Site\Pages\PageSwitch). */
    public static function routeOff(array $route): bool
    {
        return self::moduleOff($route) || PageSwitch::isOff((string) ($route['name'] ?? ''));
    }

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
        // Kendi sayfası olan türlerin kayıtları (ör. projeler); görseller türün görsel alanlarından.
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
                $add($alternates, Clock::atom($record->updatedAt), $pictures);
            }
        }
        foreach ($pages ? (new BlogPosts)->sitemapGroups() : [] as $group) {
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
                $add($alternates, $lastmod, array_values($pictures));
            }
        }

        $ns = $images ? ' xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"' : '';

        return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\" xmlns:xhtml=\"http://www.w3.org/1999/xhtml\"{$ns}>\n".$this->sitemapViewer()."\n".implode("\n", $rows)."\n</urlset>\n";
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

    /**
     * Statik kabuktaki dil etiketleri dil kaydına uydurulur (derleme bütün dilleri, dil koduyla yazar):
     * pasif dilin hreflang ve og:locale:alternate etiketi çıkar; tek dil kalırsa x-default da çıkar;
     * panelde hreflang ya da Open Graph kodu değiştirilmişse (ör. `en` → `en-GB`) o yazılır.
     */
    private function localizeAlternates(string $html): string
    {
        foreach ((array) ($this->router->manifest()['locales'] ?? []) as $code => $info) {
            $code = (string) $code;
            $q = preg_quote($code, '#');
            $builtOg = (string) ($info['og'] ?? '');
            if (! $this->router->isActive($code)) {
                $html = preg_replace('#\s*<link rel="alternate" hreflang="'.$q.'" href="[^"]*">#', '', $html) ?? $html;
                if ($builtOg !== '') {
                    $html = preg_replace('#\s*<meta property="og:locale:alternate" content="'.preg_quote($builtOg, '#').'">#', '', $html) ?? $html;
                }

                continue;
            }
            if (($hreflang = $this->router->hreflang($code)) !== $code) {
                $html = preg_replace('#(<link rel="alternate" hreflang=")'.$q.'(" href=)#', '${1}'.self::e($hreflang).'${2}', $html) ?? $html;
            }
            if ($builtOg !== '' && ($og = $this->router->og($code)) !== $builtOg) {
                $html = preg_replace('#(<meta property="og:locale(?::alternate)?" content=")'.preg_quote($builtOg, '#').'(">)#', '${1}'.self::e($og).'${2}', $html) ?? $html;
            }
        }
        if (preg_match_all('#<link rel="alternate" hreflang="(?!x-default)[^"]*"#', $html) <= 1) {
            $html = preg_replace('#\s*<link rel="alternate" hreflang="x-default" href="[^"]*">#', '', $html) ?? $html;
        }

        return $html;
    }

    /** `<script>` içine güvenli JSON: `<` kaçırılır (</script>, <!-- etkisiz). */
    private static function json(mixed $value): string
    {
        return str_replace('<', '<', Text::json($value));
    }

    /**
     * Modülün sayfası dizinlenmesin (rotanın ya da modülün verdiği <head>'in `noindex`'i): SEO modülünden bağımsız. Genel
     * kabuk sitenin dizinlenme ayarıyla derlenir; sayfanın kendi kararı burada.
     */
    private static function noindex(string $html): string
    {
        return preg_replace('#<meta name="robots" content="[^"]*">#', '<meta name="robots" content="noindex, nofollow">', $html, 1) ?? $html;
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function x(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
