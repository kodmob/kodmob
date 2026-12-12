<?php

namespace Tests\Feature;

use App\Core\Security\Capability;
use App\Core\Security\Roles;
use App\Modules\Notifications\NotificationService;
use Tests\TestCase;

/** Bildirimler sayfası: sayfalı liste, süzgeçler, okundu / okunmadı, silme; herkes yalnızca kendisininkini görür; iki zil (K56). */
class NotificationsTest extends TestCase
{
    public function test_page_filters_by_status_and_kind(): void
    {
        $admin = $this->admin();
        $me = $this->userId('yonetici');
        $service = new NotificationService;
        for ($i = 1; $i <= 3; $i++) {
            $service->create($me, 'brief.received', "Talep $i");
        }
        $order = $service->create($me, 'commerce.order_placed', 'Sipariş');
        $service->create($me, 'seo.broken_link', 'Kırık bağlantı');
        $service->markRead($me, [$order]);

        $page = $this->getJson('/v1/notifications?counts=1&limit=2', $admin)->assertOk();
        $page->assertJsonPath('total', 5)->assertJsonPath('unread', 4)->assertJsonCount(2, 'items');
        $page->assertJsonPath('items.0.title', 'Kırık bağlantı');
        $this->assertSame(['brief' => 3, 'commerce' => 1, 'seo' => 1], array_column($page->json('kinds'), 'count', 'key'));
        $this->assertSame('Talepler', $page->json('kinds.0.label'));

        // "Daha fazla": imleçle sonraki dilim (sayılar yalnızca ilk dilimde), son dilimde next yok.
        $second = $this->getJson('/v1/notifications?counts=1&limit=2&cursor='.$page->json('next'), $admin)->assertOk();
        $second->assertJsonPath('items.0.title', 'Talep 3')->assertJsonMissingPath('total')->assertJsonMissingPath('kinds');
        $third = $this->getJson('/v1/notifications?limit=2&cursor='.$second->json('next'), $admin)->assertJsonCount(1, 'items');
        $this->assertSame(['Talep 1', null], [$third->json('items.0.title'), $third->json('next')]);
        $this->getJson('/v1/notifications?cursor=bozuk*', $admin)->assertStatus(422)->assertJsonStructure(['details' => ['fields' => ['cursor']]]);
        $this->getJson('/v1/notifications?limit=sifir', $admin)->assertStatus(422);

        $this->getJson('/v1/notifications?counts=1&kind=brief', $admin)->assertJsonPath('total', 3);
        $this->getJson('/v1/notifications?counts=1&status=read', $admin)->assertJsonPath('total', 1)->assertJsonPath('items.0.title', 'Sipariş');
        $this->getJson('/v1/notifications?counts=1&status=unread&kind=commerce', $admin)->assertJsonPath('total', 0);
        // Geçersiz tür adı süzgeç sayılmaz.
        $this->getJson('/v1/notifications?counts=1&kind=%25', $admin)->assertJsonPath('total', 5);
        // Zil sayıları istemez.
        $this->getJson('/v1/notifications', $admin)->assertOk()->assertJsonMissingPath('total')->assertJsonPath('unread', 4)->assertJsonPath('next', null);
    }

    public function test_unread_and_delete_touch_only_own_notifications(): void
    {
        $admin = $this->admin();
        $editor = $this->as('editor');
        $me = $this->userId('yonetici');
        $other = $this->userId('editor');
        $service = new NotificationService;
        $a = $service->create($me, 'brief.received', 'A');
        $service->create($me, 'brief.received', 'B');
        $foreign = $service->create($other, 'brief.received', 'Editörün');

        $this->postJson('/v1/notifications/read', ['all' => true], $admin)->assertJsonPath('unread', 0);
        $this->postJson('/v1/notifications/unread', ['ids' => [$a, $foreign]], $admin)->assertOk()->assertJsonPath('unread', 1);
        $this->postJson('/v1/notifications/delete', ['ids' => [$foreign]], $admin)->assertJsonPath('deleted', 0);

        // Okunmuşların hepsi: B gider, okunmamış A kalır.
        $this->postJson('/v1/notifications/delete', ['read' => true], $admin)->assertJsonPath('deleted', 1)->assertJsonPath('unread', 1);
        $this->assertSame(['A'], array_column($this->getJson('/v1/notifications', $admin)->json('items'), 'title'));
        $this->postJson('/v1/notifications/delete', ['ids' => [$a]], $admin)->assertJsonPath('deleted', 1);
        $this->getJson('/v1/notifications?counts=1', $admin)->assertJsonPath('total', 0);

        $this->assertSame(['Editörün'], array_column($this->getJson('/v1/notifications', $editor)->json('items'), 'title'));
    }

    public function test_system_notifications_ring_in_manage_personal_ones_in_the_app(): void
    {
        $admin = $this->admin();
        $member = $this->as(Roles::MEMBER, 'uye');
        $me = $this->userId('yonetici');
        NotificationService::notifyCapable(Capability::MANAGE_USERS, 'account.pending', 'Yeni kayıt onay bekliyor');
        $service = new NotificationService;
        $service->create($me, 'task.assigned', 'Size görev atandı');
        $service->create($this->userId('uye'), 'order.shipped', 'Siparişiniz kargoda');

        $titles = fn (string $query, array $h) => array_column($this->getJson('/v1/notifications'.$query, $h)->assertOk()->json('items'), 'title');
        $this->assertSame(['Yeni kayıt onay bekliyor'], $titles('?surface=manage', $admin), 'yetkiye gönderilen: yönetimin zili');
        $this->assertSame(['Size görev atandı'], $titles('?surface=app', $admin), 'kişiye gönderilen: app\'in zili');
        $this->assertSame(['Size görev atandı', 'Yeni kayıt onay bekliyor'], $titles('', $admin), 'yüzeysiz: ikisi (6.0 öncesi istemciler)');
        $this->getJson('/v1/notifications?surface=app&counts=1', $admin)->assertJsonPath('total', 1)->assertJsonPath('unread', 1)->assertJsonPath('kinds.0.key', 'task');

        // "Hepsini okundu say" ve "okunmuşları sil" kendi yüzeyinde kalır.
        $this->postJson('/v1/notifications/read', ['all' => true, 'surface' => 'app'], $admin)->assertJsonPath('unread', 0);
        $this->getJson('/v1/notifications?surface=manage', $admin)->assertJsonPath('unread', 1);
        $this->postJson('/v1/notifications/delete', ['read' => true, 'surface' => 'manage'], $admin)->assertJsonPath('deleted', 0);
        $this->postJson('/v1/notifications/delete', ['read' => true, 'surface' => 'app'], $admin)->assertJsonPath('deleted', 1)->assertJsonPath('unread', 0);
        $this->getJson('/v1/notifications', $admin)->assertJsonPath('unread', 1);

        // Üye (yönetime giremez) kendi zilini okur, cihazını yönetir; yönetimin açılış verisi kapalı kalır.
        $this->assertSame(['Siparişiniz kargoda'], $titles('?surface=app', $member));
        $this->postJson('/v1/notifications/read', ['all' => true, 'surface' => 'app'], $member)->assertOk()->assertJsonPath('unread', 0);
        $this->getJson('/v1/push', $member)->assertOk()->assertJsonPath('devices', 0);
        $this->getJson('/v1/me', $member)->assertForbidden();
    }
}
