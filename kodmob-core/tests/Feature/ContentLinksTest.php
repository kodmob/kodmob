<?php

namespace Tests\Feature;

use App\Core\Content\ContentLinks;
use App\Core\Content\MediaPayload;
use App\Core\Content\Types;
use App\Core\Settings\SettingsService;
use App\Core\Support\Clock;
use App\Modules\Media\MediaLibrary;
use App\Modules\Media\MediaUsage;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\Portfolio\ProjectType;
use Tests\Support\Portfolio\ReferenceType;
use Tests\Support\Portfolio\ServiceType;
use Tests\Support\Taxonomy\AdType;
use Tests\Support\Taxonomy\TagType;
use Tests\Support\Taxonomy\TopicType;
use Tests\TestCase;

/**
 * İlişkiler (`content_links`, V6) ve görselin kullanıldığı yerler (MediaUsage, V7): ters yön sorgu, silmeden önce
 * denetim, kullanılmayan görseller, çöpteki kaydın görseli.
 */
class ContentLinksTest extends TestCase
{
    protected const CONTENT_TYPES = [ProjectType::class, ServiceType::class, ReferenceType::class, TopicType::class, TagType::class, AdType::class];

    private function image(string $name): int
    {
        $path = tempnam(sys_get_temp_dir(), 'kmimg');
        $gd = imagecreatetruecolor(400, 300);
        imagepng($gd, $path);
        $id = (new MediaLibrary)->storeFile($path, $name.'.png');
        @unlink($path);
        MediaPayload::saveAlts($id, ['tr' => $name]);

        return $id;
    }

    public function test_links_reverse_queries_and_media_usage(): void
    {
        $h = $this->admin();
        $ads = Types::get('ads');
        [$cover, $inline, $spare, $logo, $blog] = array_map($this->image(...), ['kapak', 'metin', 'bos', 'logo', 'blog']);
        // Metindeki görsel ara boyutun adresiyle de tanınır.
        $row = MediaLibrary::find($inline);
        $src = MediaLibrary::url($row, (string) (array_values($row['sizes'])[0]['file'] ?? $row['file']));

        $first = $ads->save(null, ['status' => 'publish', 'cover' => $cover, 'i18n' => ['tr' => ['title' => 'Tarla', 'body' => '<p>Bak <img src="'.$src.'" alt="Metin"> <img src="https://dis.example/a.png" alt="Dış"></p>']]]);
        $second = $ads->save(null, ['status' => 'draft', 'cover' => $cover, 'related' => $first, 'i18n' => ['tr' => ['title' => 'Teklif']]]);
        $this->assertEqualsCanonicalizing(
            [['body', 'media', $inline], ['cover', 'media', $cover]],
            DB::table('content_links')->where('content_id', $first)->get()->map(fn ($r) => [$r->field, $r->kind, (int) $r->target_id])->all(),
        );

        // Ters yön: bu kayda bağlananlar (taslak da), çöptekiler yok.
        $this->assertSame([$second], array_map(fn ($r) => $r->id, $ads->linkedTo('related', $first)));
        $this->assertSame([], $ads->linkedTo('related', $second));

        // Ayar ve blog kapağı da kullanım sayılır.
        SettingsService::instance()->set('seo.default_image', $logo);
        $now = Clock::now();
        DB::table('posts')->insert(['locale' => 'tr', 'slug' => 'yazi', 'title' => 'Yazı', 'excerpt' => '', 'html' => '', 'cover_id' => $blog, 'status' => 'publish', 'published_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        $this->assertSame([$cover => true, $inline => true, $logo => true, $blog => true], MediaUsage::used([$cover, $inline, $spare, $logo, $blog]));
        $places = MediaUsage::where($cover);
        $this->assertSame(['İlan: Teklif', 'İlan: Tarla'], array_map(fn ($p) => $p['source'].': '.$p['title'], $places));
        $this->assertStringStartsWith('/yonetim/', (string) $places[0]['url']);
        $this->assertSame('SEO ayarı', MediaUsage::where($logo)[0]['source']);
        $this->assertSame('Blog yazısı', MediaUsage::where($blog)[0]['source']);

        // Panel: işaret, "Kullanılmayanlar", yerler.
        $list = $this->getJson('/v1/admin/media', $h)->assertOk()->json('items');
        $this->assertSame([$spare], array_column(array_filter($list, fn ($i) => ! $i['used']), 'id'));
        $this->getJson('/v1/admin/media?unused=1', $h)->assertOk()->assertJsonPath('total', 1)->assertJsonPath('items.0.id', $spare);
        $this->getJson("/v1/admin/media/{$cover}/usage", $h)->assertOk()->assertJsonCount(2, 'places');

        // Kullanılan görsel silinmez; kullanılmayan dosyalarıyla silinir.
        $this->deleteJson("/v1/admin/media/{$cover}", [], $h)->assertStatus(409)->assertJsonPath('code', 'km_media_in_use');
        $file = MediaLibrary::filePath(MediaLibrary::find($spare));
        $this->assertFileExists($file);
        $this->deleteJson("/v1/admin/media/{$spare}", [], $h)->assertNoContent();
        $this->assertFileDoesNotExist($file);
        $this->assertFalse(DB::table('media')->where('id', $spare)->exists());

        // Çöpteki kaydın görseli kullanılıyor sayılır (geri alınca yerinde olsun); kalıcı silinince bağ gider.
        $ads->delete($first);
        $this->assertSame([$second], array_map(fn ($r) => $r->id, $ads->linkedTo('related', $first)), 'bağlanılan kayıt çöpte, bağlayan durur');
        $this->assertTrue(MediaUsage::inUse($inline));
        $this->assertTrue(MediaUsage::where($inline)[0]['trashed']);
        DB::table('contents')->where('id', $first)->delete();
        $this->assertFalse(MediaUsage::inUse($inline));

        // Toplu temizlik: bir günden eski kullanılmayanlar.
        $this->postJson('/v1/admin/media/purge', [], $h)->assertOk()->assertJsonPath('deleted', 0)->assertJsonPath('remaining', 0);
        DB::table('media')->where('id', $inline)->update(['created_at' => Clock::later('-2 days')]);
        $this->postJson('/v1/admin/media/purge', [], $h)->assertOk()->assertJsonPath('deleted', 1);
        $this->assertFalse(DB::table('media')->where('id', $inline)->exists());
        $this->assertTrue(DB::table('media')->where('id', $cover)->exists());

        // Yeniden kurulum aynı bağları yazar.
        DB::table('content_links')->delete();
        Artisan::call('kodmob:reindex');
        $this->assertSame([['cover', 'media', $cover], ['related', 'content', $first]], DB::table('content_links')->where('content_id', $second)->orderBy('field')->get()->map(fn ($r) => [$r->field, $r->kind, (int) $r->target_id])->all());
        $this->assertSame([$cover => 1], ContentLinks::counts(ContentLinks::MEDIA, [$cover]));
    }

    public function test_used_image_can_be_deleted_and_shows_placeholder(): void
    {
        $h = $this->admin();
        $ads = Types::get('ads');
        [$cover, $logo, $blog] = array_map($this->image(...), ['kapak', 'logo', 'blog']);
        $id = $ads->save(null, ['status' => 'publish', 'cover' => $cover, 'i18n' => ['tr' => ['title' => 'Tarla']]]);
        SettingsService::instance()->set('seo.default_image', $logo);
        $now = Clock::now();
        $post = DB::table('posts')->insertGetId(['locale' => 'tr', 'slug' => 'yazi', 'title' => 'Yazı', 'excerpt' => '', 'html' => '', 'cover_id' => $blog, 'status' => 'publish', 'published_at' => $now, 'created_at' => $now, 'updated_at' => $now]);

        // force olmadan reddedilir (yerleriyle); force ile silinir, tek tek kaldırmak gerekmez.
        $this->deleteJson("/v1/admin/media/{$cover}", [], $h)->assertStatus(409)->assertJsonCount(1, 'details.places');
        foreach ([$cover, $logo, $blog] as $media) {
            $this->deleteJson("/v1/admin/media/{$media}?force=1", [], $h)->assertNoContent();
            $this->assertFalse(DB::table('media')->where('id', $media)->exists());
        }

        // Kayıttaki kimlik kalır; sayfada "resim yok" görseli. Görsel ayarı varsayılana döner.
        $this->assertSame($cover, (int) DB::table('content_links')->where('content_id', $id)->where('kind', 'media')->value('target_id'));
        $this->getJson('/v1/admin/content/ads', $h)->assertOk()->assertJsonPath('items.0.image.src', MediaPayload::PLACEHOLDER);
        $this->assertSame(MediaPayload::PLACEHOLDER, MediaPayload::shown($cover)['src']);
        $this->assertSame(0, SettingsService::instance()->int('seo.default_image'));
        $this->assertSame((int) $blog, (int) DB::table('posts')->where('id', $post)->value('cover_id'));
        $this->assertNull(MediaPayload::image($blog), 'paylaşım görseli ve site haritası silineni atlar');
        $this->assertNull(MediaPayload::shown(0));
    }
}
