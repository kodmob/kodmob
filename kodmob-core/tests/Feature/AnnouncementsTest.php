<?php

namespace Tests\Feature;

use App\Core\Push\Fcm;
use App\Core\Security\Roles;
use App\Core\Settings\SettingsRegistry;
use App\Core\Support\Clock;
use App\Modules\Announcements\Announcements;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Duyurular (6.0, K39): yönetimde yazılır, app'te herkes okur; okundu kişi başına. */
class AnnouncementsTest extends TestCase
{
    public function test_manager_writes_and_everyone_reads_once(): void
    {
        $admin = $this->customerAdmin();
        $member = $this->as(Roles::MEMBER, 'uye');

        $id = $this->postJson('/v1/announcements', [
            'title' => 'Bakım çalışması', 'body' => "Cumartesi 22.00'de\nkısa bir kesinti olacak.", 'link' => '/iletisim/', 'pinned' => true,
        ], $admin)->assertCreated()->assertJsonPath('pinned', true)->json('id');

        // Üye görür: okunmamış, açılır pencere için işaretli; yazan kendi duyurusunu okumuş sayılır.
        $this->getJson('/v1/announcements', $member)->assertOk()
            ->assertJsonPath('unread', 1)->assertJsonPath('items.0.title', 'Bakım çalışması')
            ->assertJsonPath('items.0.popup', true)->assertJsonPath('items.0.body', "Cumartesi 22.00'de\nkısa bir kesinti olacak.");
        $this->getJson('/v1/announcements', $admin)->assertOk()->assertJsonPath('unread', 0);

        // Kapatınca bir daha çıkmaz.
        $this->postJson('/v1/announcements/read', ['ids' => [$id]], $member)->assertOk()->assertJsonPath('unread', 0);
        $this->getJson('/v1/announcements', $member)->assertJsonPath('items.0.read', true)->assertJsonPath('items.0.popup', false);

        // Yönetimin listesi okunma sayısıyla; işlem geçmişinde.
        $this->getJson('/v1/announcements/manage', $admin)->assertOk()
            ->assertJsonPath('items.0.reads', 2)->assertJsonPath('items.0.status', 'live')->assertJsonPath('items.0.author', 'Yönetici');
        $this->assertDatabaseHas('events', ['event_type' => 'announcements.created', 'subject_id' => $id]);

        // Düzenleme ve silme.
        $this->putJson("/v1/announcements/{$id}", ['title' => 'Bakım ertelendi', 'body' => 'Yeni tarih duyurulacak.'], $admin)
            ->assertOk()->assertJsonPath('title', 'Bakım ertelendi')->assertJsonPath('link', null);
        $this->deleteJson("/v1/announcements/{$id}", [], $admin)->assertNoContent();
        $this->getJson('/v1/announcements', $member)->assertJsonPath('items', []);
        $this->deleteJson("/v1/announcements/{$id}", [], $admin)->assertNotFound();
    }

    public function test_schedule_end_date_and_new_accounts(): void
    {
        $admin = $this->customerAdmin();
        $tomorrow = Clock::later('+1 day');
        $this->postJson('/v1/announcements', ['title' => 'Yarın', 'body' => 'Zamanlanmış duyuru.', 'starts_at' => substr($tomorrow, 0, 16)], $admin)->assertCreated();
        $this->postJson('/v1/announcements', ['title' => 'Eski', 'body' => 'Dün bitti.', 'starts_at' => Clock::later('-3 days'), 'ends_at' => substr(Clock::later('-1 day'), 0, 10)], $admin)->assertCreated();
        $this->postJson('/v1/announcements', ['title' => 'Önceki', 'body' => 'Hesaptan önce yayınlandı.', 'starts_at' => Clock::later('-2 days')], $admin)->assertCreated();

        $statuses = collect($this->getJson('/v1/announcements/manage', $admin)->json('items'))->pluck('status', 'title');
        $this->assertSame(['Yarın' => 'scheduled', 'Önceki' => 'live', 'Eski' => 'ended'], $statuses->all());

        // Yeni hesap yayındakini listede okunmamış görür, ama hesaptan önceki duyuru pencereyle açılmaz.
        $member = $this->as(Roles::MEMBER, 'yeni-uye');
        $this->getJson('/v1/announcements', $member)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.title', 'Önceki')->assertJsonPath('items.0.popup', false)->assertJsonPath('unread', 1);
        $this->postJson('/v1/announcements/read', ['all' => true], $member)->assertJsonPath('unread', 0);
        $this->assertSame(1, DB::table('announcement_reads')->where('user_id', DB::table('users')->where('username', 'yeni-uye')->value('id'))->count());
    }

    public function test_feed_is_cursor_paged_with_pinned_first(): void
    {
        $admin = $this->customerAdmin();
        $member = $this->as(Roles::MEMBER, 'uye');
        DB::table('users')->where('username', 'uye')->update(['created_at' => Clock::later('-1 day')]);
        foreach (['Birinci', 'İkinci', 'Üçüncü'] as $i => $title) {
            $this->postJson('/v1/announcements', ['title' => $title, 'body' => 'Sıradaki duyuru.', 'pinned' => $i === 0, 'starts_at' => substr(Clock::later('-'.(3 - $i).' minutes'), 0, 16)], $admin)->assertCreated();
        }
        $this->postJson('/v1/announcements', ['title' => 'Eski', 'body' => 'Hesaptan önce.', 'starts_at' => Clock::later('-2 days')], $admin)->assertCreated();

        // Sabitlenen üstte, sonra yeniden eskiye; dilimler kaymadan, son dilimde next yok.
        $first = $this->getJson('/v1/announcements?limit=2', $member)->assertOk()->assertJsonPath('unread', 4);
        $this->assertSame(['Birinci', 'Üçüncü'], array_column($first->json('items'), 'title'));
        $last = $this->getJson('/v1/announcements?limit=2&cursor='.$first->json('next'), $member)->assertOk();
        $this->assertSame(['İkinci', 'Eski'], array_column($last->json('items'), 'title'));
        $this->assertNull($last->json('next'));

        // Açılır pencere yalnızca hesaptan sonra yayına girenleri ister.
        $this->assertSame(['Birinci', 'Üçüncü', 'İkinci'], array_column($this->getJson('/v1/announcements?popup=1', $member)->json('items'), 'title'));
    }

    public function test_validation_and_permission(): void
    {
        $admin = $this->customerAdmin();
        $this->postJson('/v1/announcements', ['title' => 'a', 'body' => '', 'link' => '//kotu.example', 'ends_at' => '2020-01-01'], $admin)
            ->assertStatus(422)->assertJsonStructure(['details' => ['fields' => ['title', 'body', 'link']]]);
        $this->postJson('/v1/announcements', ['title' => 'Geçmiş bitiş', 'body' => 'Bitiş yayından önce.', 'ends_at' => '2020-01-01'], $admin)
            ->assertStatus(422)->assertJsonStructure(['details' => ['fields' => ['ends_at']]]);
        $this->postJson('/v1/announcements', ['title' => 'Dış bağlantı', 'body' => 'Tam adres olur.', 'link' => 'https://example.com/a'], $admin)->assertCreated();

        // Yetkisi olmayan yazamaz, yönetimin listesini göremez; okumak herkesin.
        $member = $this->as(Roles::MEMBER, 'uye');
        $this->postJson('/v1/announcements', ['title' => 'Üye', 'body' => 'Yazamaz.'], $member)->assertForbidden();
        $this->getJson('/v1/announcements/manage', $member)->assertForbidden();
        $this->getJson('/v1/announcements', $member)->assertOk()->assertJsonPath('unread', 1);
        $this->getJson('/v1/announcements')->assertUnauthorized();
    }

    public function test_push_goes_once_when_live(): void
    {
        $admin = $this->customerAdmin();
        $now = $this->postJson('/v1/announcements', ['title' => 'Hemen', 'body' => 'Yayında bildirilir.'], $admin)->assertCreated()->json('id');
        $later = $this->postJson('/v1/announcements', ['title' => 'Yarın', 'body' => 'Zamanı gelince.', 'starts_at' => substr(Clock::later('+1 day'), 0, 16)], $admin)->assertCreated()->json('id');
        $this->assertNotNull(DB::table('announcements')->where('id', $now)->value('announced_at'));
        $this->assertNull(DB::table('announcements')->where('id', $later)->value('announced_at'));

        // Zamanı gelince beş dakikalık görev bir kez bildirir.
        Carbon::setTestNow(Carbon::now()->addDays(2));
        $this->assertSame(1, Announcements::announceDue());
        $this->assertSame(0, Announcements::announceDue());
        Carbon::setTestNow();
    }

    public function test_firebase_box_lives_in_announcements(): void
    {
        $definition = SettingsRegistry::get(Fcm::CREDENTIALS);
        $this->assertSame('Duyurular', $definition->group);
        $this->assertSame('system', $definition->scope());
    }
}
