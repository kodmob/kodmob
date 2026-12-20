<?php

namespace Tests\Feature;

use App\Modules\Auth\Models\User;
use Tests\TestCase;

/**
 * App'in Genel bakış'ı bloklarla (1.6; Site\Blocks\PanelZones): düzenleyicide sayfa ve bölge, veri blokları (kartın
 * blok kılıfı), taslağın önizlemesi, yayın, role göre görünürlük.
 */
class PanelZonesTest extends TestCase
{
    public function test_overview_zone_is_edited_in_the_builder_and_filtered_by_role(): void
    {
        $admin = $this->admin();
        $index = $this->getJson('/v1/admin/layouts', $admin)->assertOk();
        $page = collect($index->json('pages'))->firstWhere('name', 'app-overview');
        $this->assertTrue($page['panel']);
        $this->assertSame(['app.overview'], $page['zones']);
        $zone = $index->json('zones')['app.overview'];
        $this->assertTrue($zone['panel']);
        $this->assertContains('widget.notifications', array_column($zone['defaults'], 'type'), 'ilk bloklar app kartları');
        $def = $index->json('blocks')['widget.notifications'];
        $this->assertSame(['panel', 'data', 'notifications'], [$def['scope'], $def['category'], $def['widget']]);
        $this->assertContains('editor', array_column($index->json('roles'), 'key'));
        $this->assertNotContains('widget.notifications', array_column($this->getJson('/v1/admin/blocks', $admin)->json('items'), 'type'), 'Keşfet\'te veri bloğu yok');

        // Yayınlanmamışken app'te kişinin kart düzeni.
        $this->assertNull($this->getJson('/v1/admin/dashboard?surface=app', $admin)->json('zone'));

        $this->putJson('/v1/admin/layouts/app.overview', ['blocks' => [
            ['id' => 'k1', 'type' => 'widget.notifications', 'data' => ['size' => 'lg']],
            ['id' => 'k2', 'type' => 'widget.activity', 'roles' => [User::DEVELOPER, 'bilinmeyen rol!']],
        ]], $admin)->assertOk()->assertJsonPath('draft.1.roles', [User::DEVELOPER]);

        // Taslak düzenleyicinin çerçevesinde (önizleme anahtarı) görünür; anahtar yanlışsa kişinin düzeni.
        $token = $this->postJson('/v1/admin/layouts/preview', [], $admin)->assertOk()->json('token');
        $preview = $this->getJson('/v1/admin/dashboard?surface=app&preview='.$token, $admin)->assertOk();
        $this->assertSame(['k1', 'k2'], array_column($preview->json('zone.blocks'), 'id'));
        $html = $preview->json('zone.blocks.0.html');
        $this->assertStringContainsString('data-km-widget="notifications"', $html);
        $this->assertStringContainsString('data-size="lg"', $html);
        $this->assertNull($this->getJson('/v1/admin/dashboard?surface=app&preview=yanlis', $admin)->json('zone'));

        $this->postJson('/v1/admin/layouts/publish', ['zones' => ['app.overview']], $admin)->assertOk();
        $res = $this->getJson('/v1/admin/dashboard?surface=app', $admin)->assertOk();
        $this->assertSame(['k1', 'k2'], array_column($res->json('zone.blocks'), 'id'));
        $widgets = array_column($res->json('widgets'), null, 'key');
        $this->assertNotNull($widgets['notifications']['data']);
        $this->assertNull($widgets['recent']['data'], 'bölgede olmayan kartın verisi hesaplanmaz');

        // Rolü seçilmemiş kişi o bloğu görmez.
        $editor = $this->getJson('/v1/admin/dashboard?surface=app', $this->as('editor'))->assertOk();
        $this->assertSame(['k1'], array_column($editor->json('zone.blocks'), 'id'));
    }
}
