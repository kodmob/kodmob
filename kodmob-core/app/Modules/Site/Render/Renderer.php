<?php

namespace App\Modules\Site\Render;

use App\Core\Content\Languages;
use App\Core\Content\PageCache;
use App\Core\Content\SlugHistory;
use App\Core\Content\Types;
use App\Core\Modules;
use App\Core\Support\Text;
use App\Modules\Content\PageData;
use App\Modules\Content\PageTexts;
use App\Modules\Seo\Seo;
use App\Modules\Seo\Services\Llms;
use App\Modules\Seo\Services\SeoContent;
use App\Modules\Seo\Services\SeoHead;
use App\Modules\Site\Blocks\BlockLibrary;
use App\Modules\Site\Blocks\Layouts;
use App\Modules\Site\Blocks\ZoneSsr;
use App\Modules\Site\Legal\LegalSsr;
use App\Modules\Site\Pages\PageSwitch;
use App\Modules\Site\Pages\PageType;
use Illuminate\Database\QueryException;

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
    use SiteFeeds;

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
                $moved = $this->moved($match);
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
            $resolved = ! empty($route['dynamic']) ? $this->moved($match) : null;
            if (isset($resolved['location'])) {
                return [301, '', ['Location' => $resolved['location']]];
            }
            $match = $this->router->notFound($match['locale']);
            if ($match['kind'] !== 'page') {
                return [404, 'Not found'];
            }
            $route = $match['route'];
            $layouts = $this->layouts((string) $route['name'], $preview);
            [$data, $status] = self::notFoundData($match['locale'], $resolved);
        }

        // Çalışma anında eklenen sayfa (ModulePages: modülün sayfası ya da paketin yasal belgesi): kabuk ortak derlendi.
        $runtime = ! empty($route['fragment']) || ! empty($route['runtime']);
        // Kayıt sayfasında dil karşılıkları kaydın çevirilerinden (tarayıcıdaki içerik deposu; entry.slugs).
        if ($runtime && empty($data['notFound']) && empty($data['entry']) && ! isset($data['available'])) {
            // Dil seçici bu sayfanın diğer dillerdeki adresine (kabuk dilden bağımsız derlendi).
            $data['available'] = self::availableIn(ModulePages::head($route, $match['locale'], $this->router, $match['slug'])['alternates']);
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
        $site = rtrim($this->router->manifest()['siteUrl'], '/');
        $html = $this->body($match, $data, $layouts, $scoped, $provided, $runtime, $preview);
        $html = $this->head($html, $match, $data, $provided, $runtime, $site);
        $html = isset($data['list']) ? ListPage::apply($html, $route, $data['list'], $site) : str_replace(ListPage::PAGER, '', $html);
        $html = $this->localizeAlternates($html);
        $html = PageTexts::apply($html, $match['locale'], (array) ($this->router->manifest()['texts'] ?? []));
        // Panelden kapatılan sayfalara giden bağlantılar (menü, alt bilgi, düğmeler) gizli.
        $html = PageSwitch::hideLinks($html, $match['locale'], $this->router);

        return [$status, $html];
    }

    /**
     * Kaydın adres geçmişi (SlugHistory::resolve): yeni adresi (`location`), silindiyse `gone`, başka dillerdeki
     * karşılıkları (`available`).
     */
    private function moved(array $match): ?array
    {
        $route = $match['route'];

        return SlugHistory::resolve((string) $route['dynamic'], $match['locale'], $match['slug'], fn (string $locale, string $slug) => $this->router->url($route['name'], $locale, $slug));
    }

    /**
     * 404 sayfasının verisi: kayıt silinmişse 410 ("içerik kaldırıldı" metniyle), başka dillerde varsa "şu dillerde
     * mevcut" (dil seçici de bunlara gider).
     *
     * @return array{0:array,1:int} veri, durum kodu
     */
    private static function notFoundData(string $locale, ?array $resolved): array
    {
        $data = PageData::build('notFound', $locale);
        $status = isset($resolved['gone']) ? 410 : 404;
        if ($status === 410) {
            $data['gone'] = true;
        }
        if (! empty($resolved['available'])) {
            $data['available'] = self::availableIn($resolved['available']);
        }

        return [$data, $status];
    }

    /**
     * Dil seçicinin "şu dillerde mevcut" listesi.
     *
     * @param  array<string,string>  $hrefs  dil → adres
     * @return list<array{code:string,label:string,url:string}>
     */
    private static function availableIn(array $hrefs): array
    {
        return array_map(
            static fn (string $code, string $href) => ['code' => $code, 'label' => (string) (Languages::find($code)['native'] ?? $code), 'url' => $href],
            array_keys($hrefs),
            $hrefs
        );
    }

    /**
     * Sayfanın gövdesi: kabuk, modülün parçası ve yuvaları, bölgeler, yasal belgeler; kayıt ve liste öğeleri sunucuda
     * HTML'e (JS çalıştırmayan botlar için); veri `#km-data`'ya.
     *
     * @param  array{head:mixed,tags:list<string>,ssr:string}  $provided  modülün verdiği sayfanın başlığı, etiketleri, SSR anahtarı
     */
    private function body(array $match, array $data, array $layouts, array $scoped, array $provided, bool $runtime, bool $preview): string
    {
        $route = $match['route'];
        $locale = $match['locale'];
        $html = $this->router->shell($match['shell'], $locale);
        // Modülün sayfası (ModulePages): genel kabuğa modülün parçası, stili ve betiği; bölgeleri aşağıda çizilir.
        if (! empty($route['fragment'])) {
            $html = ModulePages::apply($html, $route, $locale, $this->router);
            if (! empty($route['pattern']) && ! empty($data['entry'])) {
                $html = ModulePages::named($html, (string) $route['name'], (string) ($route['dynamic'] ?? ''));
            }
        } elseif ($runtime && empty($data['notFound'])) {
            $html = ModulePages::named($html, (string) $route['name']);
        }
        // Derlenmiş sayfanın çalışma anındaki rotalara bağlantısı (`km://route/contactNotice`: paketin yasal belgesi).
        $html = ModulePages::routeLinks($html, $locale, $this->router);
        // Tarayıcının rota bilgisine paket rotaları (adres, kayıt kalıbı, liste → kayıt rotası).
        $html = ModulePages::clientRoutes($html, $locale, $this->router);
        // Bölgeler önce: blokların liste şablonları (Son yazılar) aşağıda ListSsr'dan geçer.
        $html = ZoneSsr::apply($html, $layouts, $locale, $this->router, $preview, $scoped);
        // Yuvalar (`<!--km:slot ad-->`): açık modüllerin başka sayfaya kattığı parçalar (Hesabım'ın bölümleri, profilin
        // düğmeleri, İletişim bloğunun formu). Bölgelerden sonra: bloğun içindeki yuva da dolar.
        $html = ModulePages::fillSlots($html, $locale, $this->router);
        // Yasal belgeler (Site\Legal): metin, içindekiler, yan menü; açık modüllere ve Proje Ayarları › Yasal'a göre.
        $html = LegalSsr::apply($html, $route, $locale, $this->router);
        // Kayıt sayfası: başlık ve metin sunucuda HTML'e (JS çalıştırmayan botlar için).
        if (! empty($route['pattern']) && ! empty($data['entry'])) {
            $html = EntrySsr::apply($html, $data['entry']);
        } elseif ($provided['ssr'] !== '' && is_array($data[$provided['ssr']] ?? null)) {
            $html = EntrySsr::apply($html, $data[$provided['ssr']], $provided['ssr']);
        }
        // Liste öğeleri (projeler, blog, ana sayfa kartları) de sunucuda; Alpine açılınca yerine geçer.
        $html = ListSsr::apply($html, $data, fn (string $name, string $slug) => $this->router->url($name, $locale, $slug));

        return str_replace(self::DATA_TAG, '<script type="application/json" id="km-data">'.self::json($data).'</script>', $html);
    }

    /**
     * Sayfanın `<head>`'i: kayıt sayfası (entryHead), modülün verdiği başlık (providedHead), çalışma anındaki sayfa
     * (moduleHead) ya da derlenmiş sabit sayfa (SeoHead::staticPage).
     *
     * @param  array{head:mixed,tags:list<string>,ssr:string}  $provided
     */
    private function head(string $html, array $match, array $data, array $provided, bool $runtime, string $site): string
    {
        $route = $match['route'];
        $locale = $match['locale'];
        if (! empty($route['pattern']) && ! empty($data['entry'])) {
            [$title, $head, $seo] = $this->entryHead($route, $locale, $data['entry']);

            return self::withHead($html, $title, $head, $locale, $site, $seo['noindex']);
        }
        if (is_array($provided['head']) && empty($data['notFound'])) {
            [$title, $head] = $this->providedHead($provided['head'], $locale, $site);
            $html = self::withHead($html, $title, $head, $locale, $site, ! empty($provided['head']['noindex']));

            return $runtime && (! empty($provided['head']['noindex']) || ! empty($route['noindex'])) ? self::noindex($html) : $html;
        }
        if ($runtime && empty($data['notFound'])) {
            [$title, $head, $noindex] = $this->moduleHead($route, $locale, $match['slug'], $site);
            $html = self::withHead($html, $title, $head, $locale, $site, $noindex, false);

            return $noindex ? self::noindex($html) : $html;
        }

        return empty($route['pattern']) ? SeoHead::staticPage($html, $route, $locale, $site) : $html;
    }

    /** Başlık ve `<head>` etiketleri yerine; SEO modülünün kayıt sayfası düzenlemeleri (SeoHead::entryPage). */
    private static function withHead(string $html, string $title, string $head, string $locale, string $site, bool $noindex, ?bool $image = null): string
    {
        $html = preg_replace('#<title>.*?</title>#s', '<title>'.self::e($title).'</title>', $html, 1) ?? $html;
        $html = str_replace('<!--km:head-->', $head, $html);

        return SeoHead::entryPage($html, $locale, $site, $noindex, $image ?? str_contains($head, 'og:image'));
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

        $tags[] = '<script type="application/ld+json">'.self::json(['@context' => 'https://schema.org', '@graph' => $this->entryGraph($route, $locale, $entry, $canonical, $description, $image)]).'</script>';

        return [$title, implode("\n  ", $tags), $seo];
    }

    /**
     * Kayıt sayfasının yapılandırılmış verisi (JSON-LD `@graph`): yazıda BlogPosting, kayıtta türün kancası
     * (`structuredData`, yoksa CreativeWork) ve kırıntı yolu.
     *
     * @return list<array<string,mixed>>
     */
    private function entryGraph(array $route, string $locale, array $entry, string $canonical, string $description, string $image): array
    {
        $m = $this->router->manifest();
        $site = rtrim($m['siteUrl'], '/');
        $s = $m['strings'][$locale];
        $kind = (string) $route['dynamic'];
        $isPost = $kind === 'post';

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

        return $graph;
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
