<?php

namespace Tests\Feature;

use App\Core\Database\BackupPart;
use App\Core\Settings\SettingsService;
use App\Core\Support\Clock;
use App\Modules\Blog\BlogPosts;
use App\Modules\Content\Transfer\Context;
use App\Modules\Content\Transfer\PartUnit;
use App\Modules\Media\MediaLibrary;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Aktarım (Modules\Content\Transfer; docs/aktarim-raporu.md): seçerek dışa aktarma, plan (eklenecek / güncellenecek /
 * aynı / hedefte daha yeni), birleştirerek içe aktarma (K1 hedefteki fazlalık kalır, K2 dosyadaki geçer), görsel ve
 * gövdedeki görselin taşınması, ikinci yüklemenin değişiklik yapmaması, modül parçasının doğal anahtarı, bağı ve
 * hedefe ait sütunları, biçim denetimi ve yetki.
 */
class TransferTest extends TestCase
{
    private function png(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'km').'.png';
        $image = imagecreatetruecolor(200, 120);
        imagefill($image, 0, 0, imagecolorallocate($image, 200, 60, 30));
        imagepng($image, $path);

        return $path;
    }

    private function file(string $json): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'kmt').'.json';
        file_put_contents($path, $json);

        return new UploadedFile($path, 'aktarim.json', 'application/json', null, true);
    }

    private function title(int $id): string
    {
        return (string) DB::table('contents')->where('id', $id)->value('title');
    }

    public function test_export_plan_and_merge_import_round_trip(): void
    {
        $h = $this->admin();
        $media = $this->post('/v1/admin/media', ['file' => new UploadedFile($this->png(), 'kapak.png', 'image/png', null, true), 'alts' => ['tr' => 'Kapak']], $h)->assertCreated()->json();
        $a = $this->postJson('/v1/admin/content/projects', ['status' => 'publish', 'cover' => $media['id'], 'i18n' => ['tr' => ['title' => 'Maden Sahası']]], $h)->assertCreated()->json('id');
        $b = $this->postJson('/v1/admin/content/projects', ['status' => 'publish', 'i18n' => ['tr' => ['title' => 'GES Sahası']]], $h)->assertCreated()->json('id');
        $url = MediaLibrary::url(MediaLibrary::find($media['id']), MediaLibrary::find($media['id'])['file']);
        (new BlogPosts)->restore(['locale' => 'tr', 'title' => 'Drone ile ölçüm', 'slug' => 'drone-ile-olcum', 'status' => 'publish', 'html' => '<p>Metin</p><p><img src="'.$url.'" alt="Kapak"></p>']);
        SettingsService::instance()->set('seo.default_image', $media['id']);
        DB::table('seo_redirects')->insert(['source' => '/yozgat-drone-haritalama/', 'target' => '/drone-haritalama/yozgat/', 'code' => 301, 'is_regex' => false, 'active' => true, 'note' => '', 'position' => 1, 'created_at' => Clock::now()]);

        $units = collect($this->getJson('/v1/admin/transfer/units', $h)->assertOk()->json('items'))->keyBy('key');
        $this->assertSame(2, $units['content:projects']['count']);
        $this->assertSame('content', $units['content:projects']['group']);
        foreach (['settings', 'posts', 'layouts', 'seo', 'legal', 'texts'] as $key) {
            $this->assertTrue($units->has($key), $key);
        }

        $query = http_build_query(['only' => ['content:projects', 'posts', 'settings', 'seo']]);
        $json = $this->get('/v1/admin/transfer/export?'.$query, $h)->assertOk()->streamedContent();
        $package = json_decode($json, true);
        $this->assertSame('kodmob-transfer', $package['format']);
        // Sitenin yazılış sırasıyla (önce ayarlar ve içerik).
        $this->assertSame(['settings', 'content:projects', 'posts', 'seo'], array_keys($package['units']));
        $this->assertSame(['maden-sahasi', 'ges-sahasi'], array_keys($package['units']['content:projects']['rows']));
        $this->assertSame($media['file'] ?? MediaLibrary::find($media['id'])['file'], $package['units']['content:projects']['rows']['maden-sahasi']['data']['cover']);
        $this->assertStringContainsString('km-media:', $package['units']['posts']['rows']['tr:drone-ile-olcum']['html']);
        $this->assertArrayHasKey(MediaLibrary::find($media['id'])['file'], $package['media']);
        $this->assertDatabaseHas('events', ['event_type' => 'transfer.exported']);

        // "Canlı" bu arada değişti: A'nın başlığı, B silindi, yalnızca hedefte C, yönlendirme gitti.
        $this->travel(5)->minutes();
        $this->putJson("/v1/admin/content/projects/{$a}", ['status' => 'publish', 'cover' => $media['id'], 'i18n' => ['tr' => ['title' => 'Maden Sahası', 'slug' => 'maden-sahasi', 'summary' => 'Canlıda eklenen özet']]], $h)->assertOk();
        $this->deleteJson("/v1/admin/content/projects/{$b}", [], $h)->assertNoContent();
        $c = $this->postJson('/v1/admin/content/projects', ['status' => 'publish', 'i18n' => ['tr' => ['title' => 'Yalnızca Canlıda']]], $h)->assertCreated()->json('id');
        DB::table('seo_redirects')->delete();

        $plan = collect($this->post('/v1/admin/transfer/plan', ['file' => $this->file($json)], $h + ['Accept' => 'application/json'])->assertOk()->json('units'))->keyBy('key');
        $this->assertSame([1, 1, 0, 1], [$plan['content:projects']['add'], $plan['content:projects']['update'], $plan['content:projects']['same'], $plan['content:projects']['newer']]);
        $this->assertSame(['ges-sahasi'], $plan['content:projects']['samples']['add']);
        $this->assertSame(1, $plan['posts']['same']);
        $this->assertSame(1, $plan['seo']['add']);

        $result = $this->post('/v1/admin/transfer/import', ['file' => $this->file($json)], $h + ['Accept' => 'application/json'])->assertOk()->json();
        $this->assertSame(['add' => 1, 'update' => 1], array_intersect_key($result['units']['content:projects'], ['add' => 0, 'update' => 0]));
        $this->assertNotSame('', $result['snapshot']);
        $this->assertSame([], $result['media']['failed']);

        // K2: dosyadaki geçti (canlıda eklenen özet gitti); K1: yalnızca canlıdaki C kaldı; B yeniden var.
        $this->assertSame('', (string) (json_decode((string) DB::table('contents')->where('id', $a)->value('data'), true)['i18n']['tr']['summary'] ?? ''));
        $this->assertSame('Yalnızca Canlıda', $this->title($c));
        $this->assertSame(1, DB::table('contents')->where('type', 'km_project')->whereNull('deleted_at')->where('title', 'GES Sahası')->count());
        $this->assertDatabaseHas('seo_redirects', ['source' => '/yozgat-drone-haritalama/', 'target' => '/drone-haritalama/yozgat/']);
        $this->assertSame($media['id'], (int) SettingsService::instance()->get('seo.default_image'), 'aynı görsel yeniden kullanıldı');
        $this->assertDatabaseHas('events', ['event_type' => 'transfer.imported']);

        // İkinci yükleme: hepsi aynı.
        $again = collect($this->post('/v1/admin/transfer/plan', ['file' => $this->file($json)], $h + ['Accept' => 'application/json'])->assertOk()->json('units'));
        $this->assertSame(0, $again->sum('add') + $again->sum('update'));
    }

    public function test_module_part_uses_natural_keys_refs_and_target_owned_columns(): void
    {
        Schema::create('tr_services', function (Blueprint $t) {
            $t->id();
            $t->string('slug');
            $t->string('name');
        });
        Schema::create('tr_pages', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('service_id');
            $t->string('place');
            $t->string('note')->default('');
            $t->string('status')->default('draft');
        });
        $part = new BackupPart('bolgeler', 'Bölge sayfaları', ['tr_services', 'tr_pages'],
            keys: ['tr_services' => ['slug'], 'tr_pages' => ['service_id', 'place']],
            refs: ['tr_pages' => ['service_id' => 'tr_services']],
            transferReset: ['tr_pages' => ['status' => 'queued']]);
        $this->assertTrue($part->transferable());
        $this->assertFalse((new BackupPart('eski', 'Anahtarsız', ['tr_pages']))->transferable());

        $s = DB::table('tr_services')->insertGetId(['slug' => 'drone-maden-olcumu', 'name' => 'Drone maden ölçümü']);
        DB::table('tr_pages')->insert(['service_id' => $s, 'place' => 'yozgat', 'note' => 'yerel not', 'status' => 'publish']);
        $unit = new PartUnit($part);
        $rows = $unit->rows(new Context(false));
        $pageKey = 'tr_pages|['.json_encode('tr_services|["drone-maden-olcumu"]').',"yozgat"]';
        $this->assertArrayHasKey($pageKey, $rows, 'anahtar kimlik değil bağlı satırın anahtarı');
        $this->assertSame('tr_services|["drone-maden-olcumu"]', $rows[$pageKey]['service_id']);
        $this->assertArrayNotHasKey('status', $rows[$pageKey], 'hedefe ait sütun taşınmaz');

        // "Başka site": tablolar boş, hizmet farklı kimlikle.
        DB::table('tr_pages')->delete();
        DB::table('tr_services')->delete();
        DB::table('tr_services')->insert(['id' => 50, 'slug' => 'baska', 'name' => 'Başka']);
        $ctx = new Context(false);
        foreach ($rows as $key => $row) {
            $unit->write($key, $row, false, $ctx);
        }
        $service = (int) DB::table('tr_services')->where('slug', 'drone-maden-olcumu')->value('id');
        $page = DB::table('tr_pages')->first();
        $this->assertSame([$service, 'yozgat', 'yerel not', 'queued'], [(int) $page->service_id, $page->place, $page->note, $page->status]);

        // Var olanı güncellerken hedefe ait sütuna dokunulmaz.
        DB::table('tr_pages')->update(['status' => 'publish']);
        $rows[$pageKey]['note'] = 'yeni not';
        $unit->write($pageKey, $rows[$pageKey], true, new Context(false));
        $this->assertSame(['yeni not', 'publish'], [(string) DB::table('tr_pages')->value('note'), (string) DB::table('tr_pages')->value('status')]);
        $this->assertSame(1, DB::table('tr_pages')->count());
    }

    public function test_rejects_other_files_and_needs_backup_rights(): void
    {
        $h = $this->admin();
        $this->post('/v1/admin/transfer/plan', ['file' => $this->file('{"format":"kodmob-backup","version":1}')], $h + ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('code', 'transfer_format');
        $this->post('/v1/admin/transfer/plan', ['file' => $this->file('bozuk')], $h + ['Accept' => 'application/json'])->assertStatus(422)->assertJsonPath('code', 'transfer_invalid');
        $this->post('/v1/admin/transfer/plan', ['file' => $this->file('{"format":"kodmob-transfer","version":99,"units":{}}')], $h + ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('code', 'transfer_version');
        $this->post('/v1/admin/transfer/import', [], $h + ['Accept' => 'application/json'])->assertStatus(422);

        $editor = $this->as('editor', 'editor');
        $this->getJson('/v1/admin/transfer/units', $editor)->assertForbidden();
    }
}
