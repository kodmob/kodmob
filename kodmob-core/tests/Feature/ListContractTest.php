<?php

namespace Tests\Feature;

use App\Core\Http\ListQuery;
use App\Core\Http\ListResult;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Liste sözleşmesi (6.2): `paged` uçlar sorguyu doğrular ve ListResult döner; içerik listesi süzgeç, arama, çeviri
 * durumu ve sıralamayı sunucuda yapar; blog dil grubu başına tek satırdır; Sırala kipi ve ilişki seçicisi sınırlı.
 */
class ListContractTest extends TestCase
{
    private function project(array $h, string $title, string $status = 'publish'): int
    {
        return $this->postJson('/v1/content/projects', ['status' => $status, 'i18n' => ['tr' => ['title' => $title, 'tagline' => 'Tarım', 'summary' => $title.' özeti']]], $h)->assertCreated()->json('id');
    }

    /** Sayım sorgusu temel sorgunun seçtiği sütunları taşımaz (MySQL only_full_group_by: `s.*` + GROUP BY reddedilir). */
    public function test_facet_counts_ignore_the_base_select(): void
    {
        Schema::create('list_probe', static function ($t) {
            $t->id();
            $t->string('kind');
        });
        DB::table('list_probe')->insert([['kind' => 'a'], ['kind' => 'a'], ['kind' => 'b']]);
        $list = ListResult::fromQuery(
            static fn () => DB::table('list_probe as p')->leftJoin('list_probe as o', 'o.id', '=', 'p.id')->select('p.*'),
            new ListQuery, ['id' => 'p.id'], 'id', [], ['kind' => 'p.kind'], key: 'p.id'
        );
        $this->assertSame(['a' => 2, 'b' => 1], $list->facets['kind'] ?? null);
    }

    public function test_paged_query_is_validated_and_capped(): void
    {
        $h = $this->admin();
        $this->getJson('/v1/history?page=abc', $h)->assertStatus(422)->assertJsonStructure(['details' => ['fields' => ['page']]]);
        $this->getJson('/v1/history?order=up', $h)->assertStatus(422)->assertJsonStructure(['details' => ['fields' => ['order']]]);
        $this->getJson('/v1/users?sort=parola', $h)->assertStatus(422)->assertJsonStructure(['details' => ['fields' => ['sort']]]);
        $this->getJson('/v1/history?per_page=5000', $h)->assertOk()->assertJsonPath('per_page', 100);
    }

    public function test_content_list_pages_filters_and_counts_on_the_server(): void
    {
        $h = $this->admin();
        $this->project($h, 'Harman');
        $this->project($h, 'Tarla');
        $draft = $this->project($h, 'Sera', 'draft');

        $page = $this->getJson('/v1/content/projects?per_page=2&sort=order&order=asc', $h)->assertOk();
        $this->assertSame(3, $page->json('total'));
        $this->assertSame(2, $page->json('pages'));
        $this->assertCount(2, $page->json('items'));
        $this->assertEquals(['publish' => 2, 'draft' => 1], $page->json('facets.status'));

        $this->assertSame([$draft], array_column($this->getJson('/v1/content/projects?status=draft', $h)->json('items'), 'id'));
        $this->assertSame(['Tarla'], array_column($this->getJson('/v1/content/projects?q=tarla', $h)->json('items'), 'title'));
        // Çeviri durumu dil indeksinden: yalnızca Türkçesi olan kayıt İngilizcede eksik.
        $this->assertSame(3, $this->getJson('/v1/content/projects?translation=missing', $h)->json('total'));
        $this->assertSame(0, $this->getJson('/v1/content/projects?translation=complete', $h)->json('total'));
        $this->getJson('/v1/content/projects?sort=owner', $h)->assertStatus(422);

        // Sırala kipi: bütün kayıtlar başlıkla, sırasıyla.
        $this->assertSame(['Harman', 'Tarla', 'Sera'], array_column($this->getJson('/v1/content/projects/order', $h)->assertOk()->json('items'), 'title'));
    }

    public function test_blog_list_has_one_row_per_translation_group(): void
    {
        $h = $this->admin();
        $tr = $this->postJson('/v1/content/posts', ['status' => 'publish', 'title' => 'Merhaba Dünya', 'locale' => 'tr', 'html' => '<p>Selam</p>'], $h)->assertCreated()->json();
        $en = $this->postJson("/v1/content/posts/{$tr['id']}/translations", ['locale' => 'en', 'mode' => 'copy'], $h)->assertCreated()->json('item');
        $this->postJson('/v1/content/posts', ['status' => 'draft', 'title' => 'Tek dilli', 'locale' => 'tr', 'html' => '<p>Bir</p>'], $h)->assertCreated();

        $list = $this->getJson('/v1/content/posts', $h)->assertOk();
        $this->assertSame(2, $list->json('total'));
        $row = collect($list->json('items'))->firstWhere('id', $tr['id']);
        $this->assertSame(['tr', 'en'], array_column($row['languages'], 'code'));
        $this->assertSame(1, $list->json('facets.locale.en'));

        // Dil süzgecinde satır o dildeki yazı.
        $this->assertSame([$en['id']], array_column($this->getJson('/v1/content/posts?locale=en', $h)->json('items'), 'id'));
        $this->assertSame(['Tek dilli'], array_column($this->getJson('/v1/content/posts?q=tek', $h)->json('items'), 'title'));

        // Kaynak değişince çeviri "güncellenmeli": gövde okunmadan, metin özetinden.
        $en['status'] = 'publish';
        $en['translation_current'] = true;
        $this->putJson("/v1/content/posts/{$en['id']}", $en, $h)->assertOk();
        $tr['html'] = '<p>Selam, yeni</p>';
        $this->putJson("/v1/content/posts/{$tr['id']}", $tr, $h)->assertOk();
        $this->assertSame([$tr['id']], array_column($this->getJson('/v1/content/posts?translation=stale', $h)->json('items'), 'id'));
    }

    public function test_relation_options_search_and_keep_the_picked(): void
    {
        $h = $this->admin();
        $first = $this->project($h, 'Harman');
        $this->project($h, 'Tarla');

        $this->assertSame(['Tarla'], array_column($this->getJson('/v1/options/projects?q=tar', $h)->assertOk()->json('items'), 'label'));
        $picked = $this->getJson("/v1/options/projects?q=tar&ids={$first}", $h)->json('items');
        $this->assertSame(['Tarla', 'Harman'], array_column($picked, 'label'));
        $this->assertFalse($this->getJson('/v1/options/projects', $h)->json('more'));
    }
}
