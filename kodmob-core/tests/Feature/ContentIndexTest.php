<?php

namespace Tests\Feature;

use App\Core\Content\ContentIndex;
use App\Core\Content\ContentRepository;
use App\Core\Content\Locales;
use App\Core\Content\Types;
use App\Core\Support\Clock;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * İçerik türlerinin dil indeksi (content_locales): adresle bulma, sayfalı liste ve adres benzersizliği JSON'u
 * çözmeden; indeks her yazmada eşitlenir ve kendini onarır. Ölçek: kayıt sayfasının sorgu sayısı kayıt sayısıyla
 * büyümez.
 */
class ContentIndexTest extends TestCase
{
    public function test_every_write_keeps_the_index_in_step(): void
    {
        $h = $this->admin();
        $id = $this->postJson('/v1/admin/content/projects', [
            'status' => 'publish',
            'i18n' => ['tr' => ['title' => 'Harman'], 'en' => ['title' => 'Harvest']],
            'locales' => ['tr' => ['status' => 'publish'], 'en' => ['status' => 'draft']],
        ], $h)->assertCreated()->json('id');

        $rows = DB::table('content_locales')->where('content_id', $id)->pluck('visible', 'locale')->map(fn ($v) => (bool) $v)->all();
        $this->assertTrue($rows['tr']);
        $this->assertFalse($rows['en'], 'taslaktaki dil sitede görünmez');
        $this->getJson('/v1/page-data?route=project&locale=tr&slug=harman')->assertJsonPath('entry.id', $id);
        $this->getJson('/v1/page-data?route=project&locale=en&slug=harvest')->assertJsonPath('notFound', true);

        // Kayıt taslağa: hiçbir dilde görünmez.
        $this->putJson("/v1/admin/content/projects/$id", ['status' => 'draft', 'i18n' => ['tr' => ['title' => 'Harman'], 'en' => ['title' => 'Harvest']]], $h)->assertOk();
        $this->getJson('/v1/page-data?route=project&locale=tr&slug=harman')->assertJsonPath('notFound', true);

        // Çöp: satırlar gider, adres yeniden kullanılabilir; geri alınca satırlar döner.
        $type = Types::get('projects');
        $type->delete($id);
        $this->assertSame(0, DB::table('content_locales')->where('content_id', $id)->count());
        $other = $this->postJson('/v1/admin/content/projects', ['status' => 'publish', 'i18n' => ['tr' => ['title' => 'Harman']]], $h)->json('id');
        $this->assertSame('harman', DB::table('content_locales')->where('content_id', $other)->where('locale', 'tr')->value('slug'));
        $this->assertTrue($type->untrash($id));
        $this->assertGreaterThan(0, DB::table('content_locales')->where('content_id', $id)->count());
    }

    public function test_reorder_moves_the_list_order(): void
    {
        $h = $this->admin();
        $a = $this->postJson('/v1/admin/content/projects', ['status' => 'publish', 'i18n' => ['tr' => ['title' => 'A']]], $h)->json('id');
        $b = $this->postJson('/v1/admin/content/projects', ['status' => 'publish', 'i18n' => ['tr' => ['title' => 'B']]], $h)->json('id');
        $this->assertSame([$a, $b], array_column($this->getJson('/v1/page-data?route=projects&locale=tr&needs=projects')->json('projects'), 'id'));

        $this->postJson('/v1/admin/content/projects/order', ['ids' => [$b, $a]], $h)->assertNoContent();
        $this->assertSame([$b, $a], array_column($this->getJson('/v1/page-data?route=projects&locale=tr&needs=projects')->json('projects'), 'id'));
    }

    public function test_needs_can_ask_for_the_first_few(): void
    {
        $this->seedProjects(5);
        $this->getJson('/v1/page-data?route=home&locale=tr&needs=projects:2')->assertJsonCount(2, 'projects')->assertJsonPath('projects.0.title', 'Kayıt 1');
        $this->getJson('/v1/page-data?route=home&locale=tr&needs=projects')->assertJsonCount(5, 'projects');
        // Aynı ihtiyaç iki kez: büyüğü; biçime uymayan atılır.
        $this->getJson('/v1/page-data?route=home&locale=tr&needs=projects:1,projects:3,bilinmeyen,proj%20ects')->assertJsonCount(3, 'projects');

        $type = Types::get('projects');
        $this->assertSame(5, $type->publicCount('tr'));
        $this->assertSame(['Kayıt 3', 'Kayıt 4'], array_column($type->publicList('tr', 2, 2), 'title'));
    }

    public function test_index_repairs_itself_and_can_be_rebuilt(): void
    {
        $this->seedProjects(3);
        DB::table('content_locales')->delete();
        ContentIndex::forget();

        // İlk okuma türü yeniden kurar (yükseltmeden sonra ya da yeni dil eklenince).
        $this->getJson('/v1/page-data?route=project&locale=tr&slug=kayit-2')->assertJsonPath('entry.title', 'Kayıt 2');
        $this->assertSame(3 * count(Locales::all()), DB::table('content_locales')->count());

        $this->artisan('kodmob:reindex')->expectsOutput('3 kayıt indekslendi.')->assertSuccessful();
    }

    public function test_record_page_queries_do_not_grow_with_the_type(): void
    {
        // Aranan kayıt iki ölçümde de "benzerler" listesinin (PageData::RELATED) dışında; ilk istek ısınma (ayarlar).
        $this->seedProjects(30);
        $this->getJson('/v1/page-data?route=project&locale=tr&slug=kayit-1')->assertOk();
        $few = $this->queriesFor('/v1/page-data?route=project&locale=tr&slug=kayit-28');
        $this->seedProjects(500, 31);
        $many = $this->queriesFor('/v1/page-data?route=project&locale=tr&slug=kayit-400');

        $this->assertSame($few, $many, 'kayıt sayfası türün bütün kayıtlarını okumamalı');
    }

    /** Canlı sunucunun hızı tarayıcıdan ölçülebilsin: her API yanıtı sunucu süresini taşır (ApiResponse). */
    public function test_api_responses_carry_server_timing(): void
    {
        $timing = (string) $this->getJson('/v1/page-data?route=home&locale=tr')->assertOk()->headers->get('Server-Timing');
        $this->assertMatchesRegularExpression('/^app;dur=\d+\.\d$/', $timing);
    }

    private function queriesFor(string $url): int
    {
        ContentRepository::forget();
        ContentIndex::forget();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson($url)->assertOk()->assertJsonMissingPath('notFound');
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    /** Yayında N proje (sıra 1…N), doğrudan tabloya ve indekse. */
    private function seedProjects(int $count, int $from = 1): void
    {
        $now = Clock::now();
        $rows = [];
        for ($i = $from; $i < $from + $count; $i++) {
            $rows[] = [
                'type' => 'km_project', 'status' => 'publish', 'position' => $i, 'title' => "Kayıt $i", 'created_at' => $now, 'updated_at' => $now,
                'data' => json_encode(['locales' => ['tr' => ['status' => 'publish', 'source' => null]], 'i18n' => ['tr' => ['title' => "Kayıt $i", 'slug' => "kayit-$i"]]]),
            ];
        }
        foreach (array_chunk($rows, 100) as $part) {
            DB::table('contents')->insert($part);
        }
        ContentIndex::rebuild('km_project');
        ContentRepository::forget();
    }
}
