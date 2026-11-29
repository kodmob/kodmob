<?php

namespace Tests\Feature;

use App\Core\Content\Types;
use App\Core\Support\Paths;
use App\Modules\Site\Render\Router;
use App\Modules\Site\Render\SitePage;
use Tests\Support\Portfolio\ProjectType;
use Tests\Support\Portfolio\ReferenceType;
use Tests\Support\Portfolio\ServiceType;
use Tests\Support\Taxonomy\NoteType;
use Tests\Support\Taxonomy\TagType;
use Tests\Support\Taxonomy\TopicType;
use Tests\TestCase;

/**
 * Sayfalı liste (rotanın `list`'i; test manifestinde `/notlar/`, sayfa başı 2, kategori alanı `topics`): sayfa
 * adresleri, kategori sayfası, kayıt adresiyle çakışma, adresteki süzme (önbelleğe girmez), site haritası.
 */
class ListPageTest extends TestCase
{
    protected const CONTENT_TYPES = [ProjectType::class, ServiceType::class, ReferenceType::class, TopicType::class, TagType::class, NoteType::class];

    /** @return array{0:int,1:string,2:array} durum, HTML, gömülü veri */
    private function render(string $path, array $query = []): array
    {
        $router = Router::load(Paths::siteRoot());
        $match = $router->match($path);
        if ($match['kind'] === 'redirect') {
            return [$match['code'], $match['location'], []];
        }
        if ($query !== []) {
            $match['query'] = $query;
        }
        [$status, $html] = (new SitePage($router))->render($match, $path.($query ? '?'.http_build_query($query) : ''));
        $data = preg_match('#<script type="application/json" id="km-data">(.*?)</script>#s', $html, $m) ? (array) json_decode($m[1], true) : [];

        return [$status, $html, $data];
    }

    private function note(string $title, array $fields = []): int
    {
        return Types::get('notes')->save(null, ['status' => 'publish', 'i18n' => ['tr' => ['title' => $title]]] + $fields);
    }

    private function topic(string $title, int $parent = 0): int
    {
        return Types::get('topics')->save(null, ['status' => 'publish', 'parent' => $parent, 'i18n' => ['tr' => ['title' => $title]]]);
    }

    public function test_pages_have_their_own_addresses(): void
    {
        foreach (range(1, 5) as $i) {
            $this->note("Not $i");
        }

        [$status, $html, $data] = $this->render('/notlar/');
        $this->assertSame(200, $status);
        $this->assertCount(2, $data['notes']);
        $this->assertSame(['page' => 1, 'perPage' => 2, 'total' => 5, 'pages' => 3, 'base' => '/notlar/', 'word' => 'sayfa'], array_intersect_key($data['list'], array_flip(['page', 'pages', 'total', 'perPage', 'base', 'word'])));
        // Sayfalayıcı sunucuda: düz bağlantılar; ilk sayfada önceki yok.
        $this->assertStringContainsString('<span class="pager-current" aria-current="page">1</span><a href="/notlar/sayfa/2/">2</a>', $html);
        $this->assertStringContainsString('<link rel="next" href="https://kodmob.test/notlar/sayfa/2/">', $html);
        $this->assertStringNotContainsString('rel="prev"', $html);

        [$status, $html, $data] = $this->render('/notlar/sayfa/3/');
        $this->assertSame(200, $status);
        $this->assertCount(1, $data['notes']);
        $this->assertStringContainsString('<title>Sayfa 3 · ', $html);
        $this->assertStringContainsString('<a class="pager-prev" href="/notlar/sayfa/2/" rel="prev"', $html);
        $this->assertStringNotContainsString('pager-next', $html);
        $this->assertFileExists(Paths::pageCache().'/'.SitePage::cacheName('/notlar/sayfa/3/', 200, 'html'));

        // Son sayfadan sonrası bulunamadı; 1. sayfanın tek adresi var.
        $this->assertSame(404, $this->render('/notlar/sayfa/4/')[0]);
        $this->assertSame([301, '/notlar/'], array_slice($this->render('/notlar/sayfa/1/'), 0, 2));
        $this->assertSame(['kind' => 'redirect', 'location' => '/notlar/sayfa/2/', 'code' => 301], Router::load(Paths::siteRoot())->match('/notlar/sayfa/2'));

        // Yeni kayıt liste sayfalarının önbelleğini siler (sayfalar kayar).
        $this->note('Not 6');
        $this->assertFileDoesNotExist(Paths::pageCache().'/'.SitePage::cacheName('/notlar/sayfa/3/', 200, 'html'));
    }

    public function test_category_page_and_record_address_share_the_path(): void
    {
        $meyve = $this->topic('Meyve');
        $elma = $this->topic('Elma', $meyve);
        $this->note('Elma notu', ['topics' => [$elma]]);
        $this->note('Meyve notu', ['topics' => [$meyve]]);
        $this->note('Başka not');

        // Üst kategori alt kategorinin kayıtlarını da gösterir; başlıkta kategorinin adı.
        [$status, $html, $data] = $this->render('/notlar/meyve/');
        $this->assertSame(200, $status);
        $this->assertSame(2, $data['list']['total']);
        $this->assertSame(['id' => $meyve, 'slug' => 'meyve', 'title' => 'Meyve'], $data['list']['term']);
        $this->assertSame('/notlar/meyve/', $data['list']['base']);
        $this->assertStringContainsString('<title>Meyve · ', $html);
        $this->assertSame(1, $this->render('/notlar/elma/')[2]['list']['total']);
        // Kategori sayımları (haplar): bütün liste üzerinden değil, öteki alanların seçimiyle.
        $this->assertSame(2, $data['list']['counts'][$meyve]);
        // Süzme arayüzünün kategori hapları (ui/list-filter): sırayla, üstüyle, sayısıyla; kategorisiz liste adresi.
        $this->assertSame([
            ['id' => $meyve, 'slug' => 'meyve', 'title' => 'Meyve', 'parent' => 0, 'count' => 2],
            ['id' => $elma, 'slug' => 'elma', 'title' => 'Elma', 'parent' => $meyve, 'count' => 1],
        ], $data['list']['terms']);
        $this->assertSame('/notlar/', $data['list']['root']);

        // Kategori değil, kayıt: aynı yerdeki kayıt sayfası çizilir; ikisi de değilse 404.
        [$status, , $data] = $this->render('/notlar/baska-not/');
        $this->assertSame(200, $status);
        $this->assertSame('Başka not', $data['entry']['title']);
        $this->assertArrayNotHasKey('list', $data);
        $this->assertSame(404, $this->render('/notlar/yok/')[0]);

        // Kategori sayfaları site haritasında.
        [, $xml] = (new SitePage(Router::load(Paths::siteRoot())))->render(['kind' => 'sitemap', 'part' => ''], '/sitemap.xml');
        $this->assertStringContainsString('<loc>https://kodmob.test/notlar/meyve/</loc>', $xml);
        $this->assertStringContainsString('<loc>https://kodmob.test/notlar/elma/</loc>', $xml);
    }

    /** Adresteki süzme: denetlenir, önbelleğe girmez, arama motoruna kapalıdır; sayfalayıcı süzmeyi korur. */
    public function test_query_filter_narrows_without_caching(): void
    {
        $this->note('Ucuz', ['price' => 100000, 'city' => 'konya']);
        $this->note('Orta', ['price' => 250000, 'city' => 'konya']);
        $this->note('Pahalı', ['price' => 500000, 'city' => 'konya']);
        $this->note('İzmir', ['price' => 300000, 'city' => 'izmir']);

        // Fiyat para biriminde (kuruşa çevrilir); bilinmeyen alan ve süzülmeyen alan (`note`) atılır.
        $query = ['city' => 'konya', 'price' => '2000-', 'sort' => '-price', 'yok' => 'x', 'note' => 'gizli'];
        [$status, $html, $data] = $this->render('/notlar/', $query);
        $this->assertSame(200, $status);
        $this->assertSame(['Pahalı', 'Orta'], array_column($data['notes'], 'title'));
        $this->assertSame(['city' => 'konya', 'price' => '2000-', 'sort' => '-price'], $data['list']['query']);
        $this->assertStringContainsString('<meta name="robots" content="noindex, follow">', $html);
        $this->assertFileDoesNotExist(Paths::pageCache().'/'.SitePage::cacheName('/notlar/?'.http_build_query($query), 200, 'html'));
        $this->assertFileDoesNotExist(Paths::pageCache().'/'.SitePage::cacheName('/notlar/', 200, 'html'));
        // Filtre alanının sayımı öteki alanların seçimiyle (il seçiliyken bütün iller, fiyat süzmesiyle).
        $this->assertSame(['izmir' => 1, 'konya' => 2], $this->sortedKeys($data['list']['facets']['city']['values']));
        // Süzme arayüzü için alanın adı, biçimi, seçeneklerin etiketi; fiyat aralığı kuruşta (kendi süzmesi hariç, Konya'nınki).
        $this->assertSame(['label' => 'İl', 'kind' => 'choice', 'money' => false, 'options' => ['konya' => 'Konya', 'izmir' => 'İzmir']],
            array_intersect_key($data['list']['facets']['city'], array_flip(['label', 'kind', 'money', 'options'])));
        $this->assertSame(['min' => 100000, 'max' => 500000, 'kind' => 'range', 'money' => true], array_intersect_key($data['list']['facets']['price'], array_flip(['min', 'max', 'kind', 'money'])));

        // Sayfalayıcı süzmeyi taşır.
        [, $html] = $this->render('/notlar/', ['city' => 'konya']);
        $this->assertStringContainsString('<a href="/notlar/sayfa/2/?city=konya">2</a>', $html);

        // Tarayıcının yedek isteği (geliştirme sunucusu) aynı biçimde.
        $this->getJson('/v1/page-data?route=notes&locale=tr&page=2&filter[city]=konya')->assertOk()
            ->assertJsonPath('list.page', 2)->assertJsonPath('list.total', 3)->assertJsonCount(1, 'notes');
    }

    /**
     * Sunucu araması (V9): `?q=` listede sözcüklerin hepsi (ön ek, aksansız; seçimin etiketi de aranır), sayımlar
     * aramayla; sitenin araması (`/site-search`) kendi sayfası olan türlerde.
     */
    public function test_search_narrows_list_and_site_search(): void
    {
        $this->note('Organik Çiğ Süt', ['city' => 'konya']);
        $this->note('Elma Bahçesi', ['city' => 'izmir']);
        $this->note('Süt Ürünleri', ['city' => 'izmir']);

        [, $html, $data] = $this->render('/notlar/', ['q' => 'süt']);
        $this->assertSame(2, $data['list']['total']);
        $this->assertSame(['q' => 'süt'], $data['list']['query']);
        $this->assertStringContainsString('noindex', $html);
        $this->assertSame(['Organik Çiğ Süt'], array_column($this->render('/notlar/', ['q' => 'cig SUT'])[2]['notes'], 'title'));
        $this->assertSame(['Elma Bahçesi'], array_column($this->render('/notlar/', ['q' => 'elm'])[2]['notes'], 'title'), 'ön ek');
        $this->assertSame(['Organik Çiğ Süt'], array_column($this->render('/notlar/', ['q' => 'süt konya'])[2]['notes'], 'title'), 'seçimin etiketi');
        $this->assertSame(['izmir' => 1, 'konya' => 1], $this->sortedKeys($this->render('/notlar/', ['q' => 'süt'])[2]['list']['facets']['city']['values']));
        $this->assertSame(0, $this->render('/notlar/', ['q' => 'armut'])[2]['list']['total']);
        $this->assertArrayNotHasKey('q', $this->render('/notlar/', ['q' => '%%'])[2]['list']['query'], 'sözcüksüz arama atılır');

        // Kayıt değişince arama metni de değişir (Organik Çiğ Süt → Armut).
        $id = Types::get('notes')->records(false)[0]->id;
        Types::get('notes')->save($id, ['status' => 'publish', 'city' => 'izmir', 'i18n' => ['tr' => ['title' => 'Armut']]]);
        $this->assertSame(1, $this->render('/notlar/', ['q' => 'armut'])[2]['list']['total']);

        $items = $this->getJson('/v1/site-search?q=sut&locale=tr')->assertOk()->json('items');
        $this->assertSame(['Süt Ürünleri'], array_column($items, 'title'));
        $this->assertSame('note', $items[0]['type']);
        $this->assertStringStartsWith('/notlar/', (string) $items[0]['url']);
        $this->getJson('/v1/site-search?q=sut&locale=tr&types=projects')->assertOk()->assertJsonCount(0, 'items');
        $this->getJson('/v1/site-search?q=&locale=tr')->assertOk()->assertJsonCount(0, 'items');
    }

    /** @param array<string,int> $values @return array<string,int> */
    private function sortedKeys(array $values): array
    {
        ksort($values);

        return $values;
    }
}
