<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Projenin Genel bakış kartlarına varsayılan sırası ve boyu (`config/project.php` `widgets`): ör. iş uygulamasında
 * "Proje modülleri" (iş sayfalarına kısayollar) en üstte. Yalnızca varsayılan düzen; kişinin kaydettiği düzen kalır.
 */
class ProjectWidgetsTest extends TestCase
{
    public function test_project_reorders_and_resizes_default_widgets(): void
    {
        config(['project.widgets' => ['modules' => ['order' => -1, 'size' => 'lg'], 'olmayan' => ['order' => 0], 'activity' => ['size' => 'dev']]]);
        $admin = $this->admin();

        $res = $this->getJson('/v1/admin/dashboard', $admin)->assertOk();
        $this->assertSame('modules', $res->json('layout.0.key'));
        $this->assertSame('lg', $res->json('layout.0.size'));
        $byKey = array_column($res->json('widgets'), null, 'key');
        $this->assertSame('lg', $byKey['modules']['size']);
        // Geçersiz boy yok sayılır.
        $this->assertContains($byKey['activity']['size'], ['sm', 'md', 'lg']);

        // Kişinin kaydettiği düzen projenin sırasından etkilenmez.
        $this->putJson('/v1/me/dashboard', ['items' => [['key' => 'activity', 'size' => 'md'], ['key' => 'modules', 'size' => 'md']]], $admin)->assertOk();
        $this->assertSame('activity', $this->getJson('/v1/admin/dashboard', $admin)->json('layout.0.key'));
    }

    public function test_without_project_widgets_catalog_order_stays(): void
    {
        config(['project.widgets' => []]);
        $layout = array_column($this->getJson('/v1/admin/dashboard', $this->admin())->assertOk()->json('layout'), 'key');
        $this->assertNotSame('modules', $layout[0]);
    }
}
