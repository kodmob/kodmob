<?php

namespace Tests\Feature;

use App\Core\Content\Types;
use App\Core\Security\Capability;
use App\Core\Security\Roles;
use App\Core\Settings\SettingsService;
use App\Core\Support\Clock;
use App\Modules\Account\AppUrl;
use App\Modules\Content\MemberEntry;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\Portfolio\ProjectType;
use Tests\Support\Portfolio\ReferenceType;
use Tests\Support\Portfolio\ServiceType;
use Tests\Support\Taxonomy\AdType;
use Tests\Support\Taxonomy\TagType;
use Tests\Support\Taxonomy\TopicType;
use Tests\TestCase;

/**
 * Üyenin içerik girmesi (6.0 aşama 4a2, K69; Modules\Content\MemberEntry): içerik uçlarının kısa form stratejisi.
 * Yalnızca kendi kaydı, onay kuyruğu, sınır, kapalı alanlar, görsel sahipliği ve kotası.
 */
class MemberEntryTest extends TestCase
{
    protected const CONTENT_TYPES = [ProjectType::class, ServiceType::class, ReferenceType::class, TopicType::class, TagType::class, AdType::class];

    /** Üye (rolü Üye) ve oturum başlıkları; doğrulanmamış da açılabilir. */
    private function member(string $name, bool $verified = true): array
    {
        $headers = $this->as(Roles::MEMBER, $name);
        DB::table('users')->where('username', $name)->update(['email_verified_at' => $verified ? Clock::now() : null]);

        return $headers;
    }

    private function submit(array $headers, array $values, string $status = 'publish', ?int $id = null): TestResponse
    {
        $body = ['status' => $status, 'values' => $values];

        return $id ? $this->putJson("/v1/content/ads/{$id}?locale=tr", $body, $headers) : $this->postJson('/v1/content/ads?locale=tr', $body, $headers);
    }

    private function upload(array $headers): TestResponse
    {
        return $this->post('/v1/media', ['file' => UploadedFile::fake()->image('tarla.png', 40, 30), 'alt' => ''], $headers);
    }

    public function test_member_submits_and_editor_reviews(): void
    {
        $admin = $this->admin();
        $this->assertContains(Capability::SUBMIT_CONTENT, Roles::capsOf(Roles::MEMBER));
        $veli = $this->member('veli', verified: false);
        $this->submit($veli, ['title' => 'Elma'])->assertStatus(403)->assertJsonPath('code', 'km_member_unverified');

        $ayse = $this->member('ayse');
        // App kişinin kısa formla girdiği türleri /auth/me'den bilir (Kayıtlarım; yönetebilen kişide boş).
        $this->getJson('/v1/auth/me', $ayse)->assertOk()->assertJsonPath('entry_types', ['ads']);
        $this->getJson('/v1/auth/me', $admin)->assertOk()->assertJsonPath('entry_types', []);
        // Kısa form: üyeye kapalı alanlar (öne çıkan, başka kayda bağ, adres) yok; sınır ve onay.
        $schema = $this->getJson('/v1/schema/ads?locale=tr', $ayse)->assertOk()->assertJsonPath('entry', true)
            ->assertJsonPath('limit', 2)->assertJsonPath('review', true)->assertJsonPath('days', 30)->json();
        $this->assertSame(['cover', 'topics', 'price', 'title', 'body'], array_column($schema['fields'], 'name'));
        // Üye girişi olmayan tür ve yönetimin işleri kapalı.
        $this->getJson('/v1/content/projects', $ayse)->assertForbidden();
        $this->getJson('/v1/admin/content/ads', $ayse)->assertForbidden();

        $id = $this->submit($ayse, ['title' => 'Organik elma', 'price' => '150,50', 'body' => '<p>Taze</p><script>alert(1)</script>', 'featured' => true])
            ->assertCreated()->assertJsonPath('status', 'pending')->assertJsonPath('url', null)->json('id');
        $record = Types::get('ads')->get($id);
        $this->assertTrue($record->ownedBy('user', $this->userId('ayse')));
        $this->assertFalse($record->data['featured'], 'üyeye kapalı alan yazılmaz');
        $this->assertStringNotContainsString('script', $record->data['i18n']['tr']['body']);
        $this->assertSame(15050, $record->data['price']);
        $this->assertSame([], Types::get('ads')->publicList('tr'), 'onaysız kayıt sitede yok');
        foreach (["/v1/content/ads/{$id}/review", '/v1/content/ads/order'] as $url) {
            $this->postJson($url, ['decision' => 'approve', 'ids' => [$id]], $ayse)->assertForbidden();
        }

        // Yönetim: bildirim, onay kuyruğu, ret gerekçesi.
        $this->assertDatabaseHas('notifications', ['type' => 'content.pending', 'title' => 'Onay bekliyor: Organik elma']);
        // Bağlantı app'teki kayıt (4e, K85: yönetimin düzenleyicisi kalktı).
        $this->assertMatchesRegularExpression('#/app/icerik/[a-z0-9-]+/'.$id.'$#', (string) DB::table('notifications')->where('type', 'content.pending')->value('url'));
        $row = collect($this->getJson('/v1/content/ads', $admin)->assertOk()->json('items'))->firstWhere('id', $id);
        $this->assertSame('pending', $row['status']);
        $this->postJson("/v1/content/ads/{$id}/review", ['decision' => 'reject', 'note' => 'Görsel ekleyin.'], $admin)->assertOk()->assertJsonPath('status', 'rejected');

        // Karar sahibine app'in zilinde, gerekçesiyle; bağlantı app'teki Kayıtlarım (4b2).
        $rejected = DB::table('notifications')->where('user_id', $this->userId('ayse'))->where('type', 'content.reviewed')->first();
        $this->assertNotNull($rejected);
        $this->assertSame(['app', 'Kaydınız yayına alınmadı: Organik elma', 'Görsel ekleyin.', 'warning'], [$rejected->surface, $rejected->title, $rejected->message, $rejected->tone]);
        $this->assertSame(AppUrl::content('ads'), $rejected->url);
        $this->assertMatchesRegularExpression('#/app/icerik/[a-z0-9-]+$#', $rejected->url);

        // Üye gerekçeyi görür; yönetim öne çıkan yapar, üye düzenleyince korunur, onay yenilenir.
        $this->getJson('/v1/content/ads?locale=tr', $ayse)->assertOk()->assertJsonPath('items.0.note', 'Görsel ekleyin.');
        Types::get('ads')->save($id, ['status' => 'rejected', 'featured' => true] + Types::get('ads')->adminItem($id));
        $this->submit($ayse, ['title' => 'Organik elma', 'price' => 160], 'publish', $id)->assertOk()->assertJsonPath('status', 'pending')->assertJsonPath('note', '');
        $this->assertTrue(Types::get('ads')->get($id)->data['featured']);
        $this->assertNull(Types::get('ads')->get($id)->reviewNote);
        $this->getJson("/v1/content/ads/{$id}?locale=tr", $ayse)->assertOk()->assertJsonPath('values.title', 'Organik elma');

        $item = $this->postJson("/v1/content/ads/{$id}/review", ['decision' => 'approve'], $admin)->assertOk()->assertJsonPath('status', 'publish')->json();
        $this->assertEqualsWithDelta(strtotime(Clock::later('+30 days')), strtotime($item['expires_at']), 120);
        $this->assertSame(['Organik elma'], array_column(Types::get('ads')->publicList('tr'), 'title'));
        $this->assertDatabaseHas('notifications', ['user_id' => $this->userId('ayse'), 'type' => 'content.reviewed', 'surface' => 'app', 'title' => 'Kaydınız yayında: Organik elma', 'tone' => 'success']);
        $this->assertSame(0, DB::table('notifications')->where('user_id', $this->userId('yonetici'))->where('type', 'content.reviewed')->count(), 'kararı veren bildirim almaz');

        // Yayındaki kaydı düzenlemek onayı yeniler; onay kapalıysa doğrudan yayında.
        $this->submit($ayse, ['title' => 'Organik elma (indirim)'], 'publish', $id)->assertJsonPath('status', 'pending');
        SettingsService::instance()->set(MemberEntry::REVIEW, false);
        $this->submit($ayse, ['title' => 'Organik elma (indirim)'], 'publish', $id)->assertJsonPath('status', 'publish');
        $this->submit($ayse, ['title' => 'Satıldı'], 'draft', $id)->assertJsonPath('status', 'draft');

        // Başkasının kaydı görünmez, değişmez, silinmez.
        $mehmet = $this->member('mehmet');
        $this->getJson("/v1/content/ads/{$id}?locale=tr", $mehmet)->assertNotFound();
        $this->submit($mehmet, ['title' => 'Kapıldı'], 'publish', $id)->assertNotFound();
        $this->deleteJson("/v1/content/ads/{$id}", [], $mehmet)->assertNotFound();
        $this->getJson('/v1/content/ads?locale=tr', $mehmet)->assertOk()->assertJsonCount(0, 'items');

        // Kendi kaydını siler (silme yetkisi aranmaz).
        $this->deleteJson("/v1/content/ads/{$id}", [], $ayse)->assertNoContent();
        $this->assertNull(Types::get('ads')->find($id), 'kayıt Silinenler\'e gider');
    }

    public function test_quota_and_own_images(): void
    {
        $ayse = $this->member('ayse');
        $this->submit($ayse, ['title' => 'Bir'])->assertCreated();
        $this->submit($ayse, ['title' => 'İki'])->assertCreated();
        $this->submit($ayse, ['title' => 'Üç'])->assertStatus(422)->assertJsonPath('code', 'km_member_quota');
        $draft = $this->submit($ayse, ['title' => 'Üç'], 'draft')->assertCreated()->json('id');
        $this->submit($ayse, ['title' => 'Üç'], 'publish', $draft)->assertStatus(422);

        // Görsel: kendi yüklediği kullanılır (alt metni başlıktan), başkasınınki kullanılamaz; kota.
        $own = $this->upload($ayse)->assertCreated()->json('id');
        $this->assertSame(MemberEntry::ORIGIN, DB::table('media')->where('id', $own)->value('origin'));
        $this->getJson('/v1/media', $ayse)->assertOk()->assertJsonPath('items.0.id', $own);
        $this->submit($ayse, ['title' => 'Üç', 'cover' => $own], 'draft', $draft)->assertOk();
        $this->assertSame('Üç', json_decode((string) DB::table('media')->where('id', $own)->value('alts'), true)['tr'] ?? '');
        $mehmet = $this->member('mehmet');
        $this->submit($mehmet, ['title' => 'Çalıntı', 'cover' => $own], 'draft')->assertStatus(422)
            ->assertJsonPath('details.fields.cover', 'Yalnızca kendi yüklediğiniz görselleri ekleyebilirsiniz.');
        $this->getJson('/v1/media', $mehmet)->assertOk()->assertJsonCount(0, 'items');
        SettingsService::instance()->set(MemberEntry::MEDIA_LIMIT, 1);
        $this->upload($mehmet)->assertCreated();
        $this->upload($mehmet)->assertStatus(422)->assertJsonPath('code', 'km_member_media_quota');
        // App'in Medya'sı (4c, K79–K80): kendi görselinin alt metni ve kullanıldığı yer (bağlantıyı yüzey kurar);
        // kullanılan görseli zorla da silemez, başkasınınkine dokunamaz; toplu temizlik ve adresten indirme kapalı.
        $this->putJson("/v1/media/{$own}", ['alts' => ['tr' => 'Tarla']], $ayse)->assertOk();
        $this->getJson("/v1/media/{$own}/usage", $ayse)->assertOk()
            ->assertJsonPath('places.0.type', 'ads')->assertJsonPath('places.0.id', $draft)->assertJsonPath('places.0.title', 'Üç');
        $this->deleteJson("/v1/media/{$own}?force=1", [], $ayse)->assertStatus(409)
            ->assertJsonPath('code', 'km_media_in_use')
            ->assertJsonPath('message', 'Bu görsel kullanılıyor (İlan: Üç). Silmek için önce oradan kaldırın.');
        $this->putJson("/v1/media/{$own}", ['alts' => ['tr' => 'Çalıntı']], $mehmet)->assertNotFound();
        $this->getJson("/v1/media/{$own}/usage", $mehmet)->assertNotFound();
        $this->deleteJson("/v1/media/{$own}", [], $mehmet)->assertNotFound();
        $this->postJson('/v1/media/purge', [], $ayse)->assertForbidden();
        $this->postJson('/v1/media/url', ['url' => 'https://example.com/a.png'], $ayse)->assertForbidden();
        $spare = DB::table('media')->where('user_id', DB::table('users')->where('username', 'mehmet')->value('id'))->value('id');
        $this->deleteJson("/v1/media/{$spare}", [], $mehmet)->assertNoContent();
        $this->upload($mehmet)->assertCreated(); // silinen kotayı boşaltır

        // Hiçbir kayda bağlanmamış, iki günden eski kısa form yüklemeleri temizlenir; kayıttaki kalır.
        DB::table('media')->update(['created_at' => Clock::later('-3 days')]);
        $this->assertSame(1, MemberEntry::orphans());
        $this->assertTrue(DB::table('media')->where('id', $own)->exists());
    }
}
