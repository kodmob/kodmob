<?php

namespace App\Modules\Content;

use App\Core\Content\ContentIndex;
use App\Core\Content\ContentType;
use App\Core\Content\Locales;
use App\Core\Content\Types;
use App\Core\Support\Paths;
use App\Core\Support\SiteManifest;
use App\Modules\Blog\BlogPosts;
use App\Modules\I18n\I18nSettings;
use App\Modules\I18n\LanguageReport;
use App\Modules\Site\Render\Router;
use App\Modules\Site\SiteModule;

/**
 * Bir sayfanın ihtiyaç duyduğu içerik (tek dil). Sayfa kabuğuna render.php
 * gömer; gömülmemişse (geliştirme sunucusu) tarayıcı `GET /page-data` ile ister.
 *
 * Her sayfada: `site` (iletişim, sosyal medya, yasal), diller ve profilin her sayfada istediği
 * içerik türleri (`profile.needs`; kodmob.com: hizmetler, alt bilgi listesi). Rotanın istediği ek
 * veriler (`needs`): içerik türü adları (projects, references…), posts (blog), estimate (teklif
 * hesaplayıcının fiyatları). Kayıt sayfasında (`dynamic` rota) `entry` (adresle bulunan kayıt);
 * yoksa `notFound: true`.
 */
final class PageData
{
    /** İçerik türü olmayan ihtiyaçlar. */
    public const NEEDS = ['posts', 'estimate'];

    /** Kayıt sayfasında türün listesi ("benzer projeler", "ilgili yazılar") en çok bu kadar kayıt. */
    public const RELATED = 24;

    /** Tarayıcının site içi arama dizininde tür başına en çok kayıt (K6; üstü sunucu araması, olcek-raporu V9). */
    public const SEARCH_LIMIT = 500;

    /** İhtiyaç biçimi: `ad` (hepsi) ya da `ad:sayı` (ilk n kayıt; ör. ana sayfada `posts:3`). */
    public const NEED_PATTERN = '/^([a-z0-9_-]+)(?::(\d{1,4}))?$/';

    /** Sayfalı listede sayfa başına en çok kayıt; süzme adresinde en çok alan. */
    public const PER_PAGE_MAX = 100;

    public const QUERY_FIELDS = 10;

    /** @var array<string,\Closure> rota adı → sayfa verisini veren modül (provide) */
    private static array $providers = [];

    /** Yeni açılış (AppServiceProvider): kaynakları modüllerin boot()'u yeniden yazar; kapanan modülünki kalmaz. */
    public static function reset(): void
    {
        self::$providers = [];
    }

    /**
     * Kayıt türü olmayan, adresinde `:slug` taşıyan çatı sayfasının verisini modül verir (ör. üye profili, rota
     * `member`; Modules\Members boot()). Sağlayıcı `($locale, $slug)` alır; null: bulunamadı. Dönen dizide sayfa verisi
     * ve isteğe bağlı iç anahtarlar (ziyaretçiye gitmez; Site\Render\Renderer): `_redirect` (301 adresi), `_head`
     * (`title`, `description`, `canonical`, `image`, `noindex`, `type`, `schema`), `_tags` (önbellek etiketleri),
     * `_ssr` (sunucuda yazılacak kayıt: verideki anahtarı; şablonda `$store.km.<anahtar>` kapısı ve `km:e:` işaretleri).
     *
     * @param  \Closure(string,string):?array  $provider
     */
    public static function provide(string $route, \Closure $provider): void
    {
        self::$providers[$route] = $provider;
    }

    /**
     * `$list`: sayfalı liste (rotanın `list`'i + istek; Router::listed): `type`, `perPage`, `terms` (kategori alanı),
     * `facets` (sayımı verilecek filtre alanları), `page`, `term` (kategori adresi), `query` (adresteki süzme).
     */
    public static function build(string $route, string $locale, string $slug = '', array $needs = [], ?array $list = null): array
    {
        $locale = Locales::normalize($locale);
        $kind = self::kindOf($route);
        // Modülün verdiği sayfa (provide): içerik türünün kaydı aranmaz.
        $provider = self::$providers[$route] ?? null;
        if ($provider !== null) {
            $kind = null;
        }
        $types = Types::all();
        $limits = self::limits($needs);
        $limits = array_filter($limits, static fn ($limit, $need) => in_array($need, self::NEEDS, true) || isset($types[$need]), ARRAY_FILTER_USE_BOTH);
        $page = $kind !== null && $kind !== 'post' ? Types::page($kind) : null;
        if ($page !== null) {
            $limits = self::merge($limits, $page->name(), self::RELATED);
        }
        if ($kind === 'post') {
            $limits = self::merge($limits, 'posts', self::RELATED);
        }

        $data = [
            'site' => SiteModule::payload(),
            // Yayındaki diller: dil seçici ve öneri bandı pasif dili göstermez (i18n/client.js isLive).
            'languages' => Locales::active(),
            // Dil önerisi bandı (Çoklu Dil > Ziyaretçi; tek dilli modda kapalı).
            'langBanner' => I18nSettings::banner(),
        ];
        foreach (self::everyPage() as $name) {
            if (isset($types[$name])) {
                $data[$name] = $types[$name]->publicList($locale);
            }
        }
        if ($list !== null) {
            $listing = self::listing($list, $locale);
            if ($listing === null) {
                return $data + ['notFound' => true];
            }
            $data = $listing + $data;
        }
        foreach ($limits as $need => $limit) {
            if ($need === 'posts') {
                $data['posts'] ??= (new BlogPosts)->publicList($locale, $limit);
            } elseif ($need === 'estimate') {
                $data['estimate'] = EstimateConfig::get();
            } else {
                $data[$need] ??= $types[$need]->publicList($locale, $limit);
            }
        }

        if ($kind === 'post') {
            $data['entry'] = $slug !== '' ? (new BlogPosts)->findBySlug($slug, $locale) : null;
        } elseif ($kind !== null) {
            $record = $slug !== '' ? $page?->findBySlug($slug, $locale) : null;
            $data['entry'] = $record ? $page->localize($record, $locale) : null;
        }
        if ($provider !== null) {
            $provided = $slug !== '' ? $provider($locale, $slug) : null;
            $data = $provided === null ? $data + ['notFound' => true] : $provided + $data;
        }
        // 404: "sık ziyaret edilenler" (Çoklu Dil > Ziyaretçi; boşsa sayfadaki varsayılan bölümler).
        if (strtolower($route) === 'notfound') {
            $data['popular'] = LanguageReport::popular()[$locale] ?? [];
        }
        if (array_key_exists('entry', $data) && $data['entry'] === null) {
            $data['notFound'] = true;
        }

        return $data;
    }

    /**
     * Sayfalı liste: istenen sayfanın kayıtları (türün adında) ve `list` (sayfa, sayfa sayısı, toplam, kategori,
     * süzme, kategori sayımları, filtre alanlarının değerleri). Bilinmeyen kategori ya da son sayfadan sonrası: null
     * (bulunamadı). Projede olmayan tür: boş (sayfa her zamanki gibi çizilir).
     */
    private static function listing(array $list, string $locale): ?array
    {
        $name = (string) ($list['type'] ?? '');
        $perPage = max(1, min(self::PER_PAGE_MAX, (int) ($list['perPage'] ?? 24)));
        $page = max(1, (int) ($list['page'] ?? 1));
        $slug = (string) ($list['term'] ?? '');
        $meta = ['type' => $name, 'page' => $page, 'perPage' => $perPage, 'term' => null, 'query' => []];
        if ($name === 'posts') {
            // Blogun kategorisi yok; yalnızca sayfa.
            if ($slug !== '') {
                return null;
            }
            $posts = new BlogPosts;
            $total = $posts->publicCount($locale);
            $items = $posts->publicList($locale, $perPage, ($page - 1) * $perPage);
        } elseif (($type = Types::get($name)) !== null) {
            [$filter, $sort, $meta['query']] = self::fromQuery($type, (array) ($list['query'] ?? []), $locale);
            $field = (string) ($list['terms'] ?? '');
            $taxonomy = $field !== '' ? $type->taxonomyOf($field) : null;
            if ($slug !== '') {
                $record = $taxonomy?->findBySlug($slug, $locale);
                $term = $record !== null ? $taxonomy->localize($record, $locale) : null;
                if ($term === null) {
                    return null;
                }
                // Adresteki kategori, süzmedeki aynı alanın yerine.
                $filter[$field] = [$record->id];
                $meta['term'] = ['id' => $record->id, 'slug' => (string) ($term['slug'] ?? $slug), 'title' => (string) ($term['title'] ?? '')];
            }
            $total = $type->publicCount($locale, $filter);
            $items = $type->publicList($locale, $perPage, ($page - 1) * $perPage, $filter, $sort);
            // Süzme hapları: her alanın sayımı öteki alanların seçimiyle.
            if ($taxonomy !== null) {
                $meta['counts'] = $type->termCounts($locale, $field, array_diff_key($filter, [$field => 1]));
                $meta['terms'] = self::termChips($taxonomy, $locale, $meta['counts'], (int) ($meta['term']['id'] ?? 0));
            }
            foreach (array_slice(array_filter((array) ($list['facets'] ?? []), 'is_string'), 0, self::QUERY_FIELDS) as $facet) {
                if ($type->filterColumn($facet) !== null) {
                    $def = $type->shared()[$facet];
                    // Süzme arayüzü için (ui/list-filter): alanın adı, biçimi ve seçeneklerin etiketi.
                    $meta['facets'][$facet] = $type->valueStats($locale, $facet, array_diff_key($filter, [$facet => 1])) + [
                        'label' => (string) ($def['label'] ?? $facet),
                        'kind' => $type->filterColumn($facet) === 'num' ? 'range' : 'choice',
                        'money' => $def['type'] === 'money',
                        'options' => array_map('strval', (array) ($def['options'] ?? [])),
                    ];
                }
            }
        } else {
            return [];
        }
        $pages = max(1, (int) ceil($total / $perPage));
        if ($page > $pages) {
            return null;
        }

        return [$name => $items, 'list' => $meta + ['total' => $total, 'pages' => $pages]];
    }

    /**
     * Adresteki süzme → listFilter girdisi: `alan=değer` (virgülle birden çok; biri), sayı alanında `min-max` (`1000-`,
     * `-5000`; para alanında para birimiyle, kuruşa çevrilir), kategori alanında kategorilerin adresleri; `sort=-alan`.
     * Türde olmayan ya da süzülmeyen alan, biçimi tutmayan değer atılır.
     *
     * @return array{0:array<string,mixed>,1:?string,2:array<string,string>} süzme, sıra, kullanılan süzme (adres için)
     */
    /**
     * Kategori hapları (ui/list-filter): kategorinin sırasıyla adı, adresi, üstü ve kayıt sayısı; kaydı olmayan atlanır
     * (seçili kategori ve üstleri kalır).
     *
     * @param  array<int,int>  $counts
     * @return list<array{id:int,slug:string,title:string,parent:int,count:int}>
     */
    private static function termChips(ContentType $taxonomy, string $locale, array $counts, int $active): array
    {
        $ancestry = $taxonomy->parentField() !== null ? $taxonomy->ancestry() : [];
        $keep = $active > 0 ? [$active, ...($ancestry[$active] ?? [])] : [];
        $out = [];
        foreach (ContentIndex::entries($taxonomy->postType(), $locale, 500) as $entry) {
            if (($counts[$entry['id']] ?? 0) > 0 || in_array($entry['id'], $keep, true)) {
                $out[] = $entry + ['parent' => (int) ($ancestry[$entry['id']][0] ?? 0), 'count' => (int) ($counts[$entry['id']] ?? 0)];
            }
        }

        return $out;
    }

    private static function fromQuery(ContentType $type, array $query, string $locale): array
    {
        $filter = [];
        $used = [];
        $sort = null;
        foreach (array_slice($query, 0, self::QUERY_FIELDS, true) as $key => $raw) {
            $key = (string) $key;
            if (! is_string($raw) || ($raw = trim(mb_substr($raw, 0, 200))) === '') {
                continue;
            }
            if ($key === 'q') {
                // Arama: sözcükler kaydın metninde (ContentType::listFilter).
                if (ContentIndex::words($raw) !== []) {
                    [$filter['q'], $used['q']] = [$raw, $raw];
                }

                continue;
            }
            if ($key === 'sort') {
                if ($type->listFilter([], $raw)->sort !== null) {
                    [$sort, $used['sort']] = [$raw, $raw];
                }

                continue;
            }
            $parts = array_slice(array_values(array_filter(array_map('trim', explode(',', $raw)), static fn ($v) => $v !== '')), 0, 20);
            if (($taxonomy = $type->taxonomyOf($key)) !== null) {
                $wanted = array_values(array_filter(array_map(static fn ($s) => $taxonomy->findBySlug($s, $locale)?->id, $parts)));
            } elseif (($column = $type->filterColumn($key)) === 'num') {
                $scale = ($type->shared()[$key]['type'] ?? '') === 'money' ? 100 : 1;
                if (preg_match('/^(\d{0,12})-(\d{0,12})$/', $raw, $m) && $m[0] !== '-') {
                    $wanted = array_filter(['min' => $m[1] !== '' ? (int) $m[1] * $scale : null, 'max' => $m[2] !== '' ? (int) $m[2] * $scale : null], static fn ($v) => $v !== null);
                } else {
                    $wanted = array_map(static fn ($v) => (int) $v * $scale, array_values(array_filter($parts, static fn ($v) => (bool) preg_match('/^\d{1,12}$/', $v))));
                }
            } elseif ($column === 'str') {
                $wanted = $parts;
            } else {
                continue;
            }
            if ($wanted !== []) {
                [$filter[$key], $used[$key]] = [$wanted, $raw];
            }
        }

        return [$filter, $sort, $used];
    }

    /**
     * Site içi arama dizininin içerik kısmı (sayfalar tarayıcıda eklenir). Her kayıt kendi adresini
     * (`url`) ve kayıt adını (`type`: service, project, post; sonuç etiketi) taşır: her sayfada gelen
     * türler (kodmob.com: hizmetler) kendi adındaki sayfanın bölümüne (#anahtar), kendi sayfası olan
     * türler (projeler) ve blog kayıt sayfasına gider.
     */
    public static function search(string $locale): array
    {
        $locale = Locales::normalize($locale);
        $router = Router::load(Paths::siteRoot());
        $routes = SiteManifest::pageRoutes();
        $out = [];
        foreach (self::everyPage() as $name) {
            if ($type = Types::get($name)) {
                $section = $router?->url($name, $locale);
                $out[$name] = array_map(static function ($s) use ($type, $section) {
                    $key = (string) ($s['key'] ?? $s['id']);

                    return ['key' => $key, 'title' => $s['title'], 'text' => $s['text'] ?? $s['summary'] ?? '', 'type' => $type->recordKind(), 'url' => $section !== null ? $section.'#'.$key : null];
                }, $type->publicList($locale, self::SEARCH_LIMIT));
            }
        }
        foreach (Types::paged() as $kind => $type) {
            $out[$type->name()] = array_map(static fn ($entry) => $type->searchItem($entry) + ['type' => $kind, 'url' => $router?->url($routes[$kind], $locale, (string) $entry['slug'])], $type->publicList($locale, self::SEARCH_LIMIT));
        }
        $out['posts'] = array_map(static fn ($p) => ['slug' => $p['slug'], 'title' => $p['title'], 'text' => $p['excerpt'], 'type' => 'post', 'url' => $router?->url($routes['post'] ?? 'post', $locale, (string) $p['slug'])], (new BlogPosts)->publicList($locale, self::SEARCH_LIMIT));
        // Dizine sığmayan türler (K6: ~500 kaydın üstü): tarayıcı bunları sunucuda da arar (searchRecords, GET /site-search).
        $out['server'] = array_values(array_map(static fn (ContentType $t) => $t->name(), array_filter(Types::paged(), static fn (ContentType $t) => $t->publicCount($locale) > self::SEARCH_LIMIT)));

        return $out;
    }

    /**
     * Sunucu araması (K6, V9): kendi sayfası olan türlerde sözcüklerin hepsi kaydın metninde (tam metin indeksi;
     * Core\Database\Sql::search). `$types`: yalnızca bu türler (API adı); boşsa hepsi. En çok `$limit` sonuç.
     *
     * @param  list<string>  $types
     * @return list<array{title:string,text:string,type:string,url:string|null}>
     */
    public static function searchRecords(string $query, string $locale, array $types = [], int $limit = 20): array
    {
        $locale = Locales::normalize($locale);
        if (ContentIndex::words($query) === []) {
            return [];
        }
        $router = Router::load(Paths::siteRoot());
        $routes = SiteManifest::pageRoutes();
        $out = [];
        foreach (Types::paged() as $kind => $type) {
            if (($types !== [] && ! in_array($type->name(), $types, true)) || count($out) >= $limit) {
                continue;
            }
            foreach ($type->publicList($locale, $limit - count($out), 0, ['q' => $query]) as $entry) {
                $out[] = $type->searchItem($entry) + ['type' => $kind, 'url' => $router?->url($routes[$kind], $locale, (string) $entry['slug'])];
            }
        }

        return $out;
    }

    /**
     * İhtiyaçlar → ad → sınır (null: hepsi). Aynı ad iki kez gelirse büyüğü (biri sınırsızsa sınırsız) kalır.
     *
     * @param  list<string>  $needs
     * @return array<string,int|null>
     */
    public static function limits(array $needs): array
    {
        $out = [];
        foreach ($needs as $need) {
            if (preg_match(self::NEED_PATTERN, (string) $need, $m)) {
                $out = self::merge($out, $m[1], isset($m[2]) ? max(1, (int) $m[2]) : null);
            }
        }

        return $out;
    }

    /** @param array<string,int|null> $limits @return array<string,int|null> */
    private static function merge(array $limits, string $need, ?int $limit): array
    {
        if (! array_key_exists($need, $limits)) {
            $limits[$need] = $limit;
        } elseif ($limits[$need] !== null) {
            $limits[$need] = $limit === null ? null : max($limits[$need], $limit);
        }

        return $limits;
    }

    /** Rotanın kayıt adı (`dynamic`); kayıt sayfası değilse null. Eski çağrılar rota adını verir. */
    private static function kindOf(string $route): ?string
    {
        foreach (SiteManifest::pageRoutes() as $kind => $name) {
            if ($name === $route) {
                return $kind;
            }
        }

        return null;
    }

    /**
     * Her sayfada gelen içerik türleri: profilin `needs`'i. Profili olmayan eski derleme (canlıda çekirdek
     * derlemeden önce yüklenirse) eskisi gibi hizmetleri alır.
     *
     * @return list<string>
     */
    public static function everyPage(): array
    {
        $profile = SiteManifest::profile();

        return $profile === [] ? ['services'] : ($profile['needs'] ?? []);
    }
}
