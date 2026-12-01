<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Çakışma koruması (Core\Http\EditGuard): panel kaydı açtığı sürümü `If-Match` ile gönderir; arada başkası kaydettiyse
 * 412 `km_edit_conflict` (kim, ne zaman) ve hiçbir şey yazılmaz. Başlıksız istek eskisi gibi (API, Jarvis); `*` bilerek
 * üstüne yazar.
 */
class EditConflictTest extends TestCase
{
    private function body(string $title): array
    {
        return ['status' => 'draft', 'locales' => ['tr' => ['status' => 'publish']], 'i18n' => ['tr' => ['title' => $title, 'slug' => 'cakisma']]];
    }

    public function test_second_save_on_an_old_version_is_stopped_with_who_and_when(): void
    {
        $admin = $this->admin();
        $ayse = $this->as('editor', 'ayse');
        $created = $this->postJson('/v1/admin/content/pages', $this->body('İlk'), $admin)->assertCreated();
        $id = $created->json('id');
        $opened = $created->json('modified');
        $url = "/v1/admin/content/pages/{$id}";

        // İkisi de aynı sürümü açtı; Ayşe önce kaydeder (sürüm aynı: geçer).
        $this->travel(5)->seconds();
        $saved = $this->putJson($url, $this->body('Ayşe'), $ayse + ['If-Match' => "\"{$opened}\""])->assertOk();
        $this->assertNotSame($opened, $saved->json('modified'));

        // Yönetici eski sürümle kaydetmeye çalışır: durur, Ayşe'nin metni kalır.
        $this->travel(5)->seconds();
        $this->putJson($url, $this->body('Yönetici'), $admin + ['If-Match' => "\"{$opened}\""])
            ->assertStatus(412)
            ->assertJsonPath('code', 'km_edit_conflict')
            ->assertJsonPath('details.by', 'Ayse')
            ->assertJsonPath('details.self', false)
            ->assertJsonPath('details.modified', $saved->json('modified'));
        $this->assertSame('Ayşe', $this->getJson($url, $admin)->json('i18n.tr.title'));

        // Bilerek üstüne yazma (`*`) ve başlıksız istek (API) eskisi gibi kaydeder.
        $this->putJson($url, $this->body('Üstüne'), $admin + ['If-Match' => '*'])->assertOk()->assertJsonPath('i18n.tr.title', 'Üstüne');
        $this->putJson($url, $this->body('API'), $admin)->assertOk()->assertJsonPath('i18n.tr.title', 'API');
    }

    public function test_current_version_passes_and_own_change_from_another_tab_is_reported(): void
    {
        $admin = $this->admin();
        $created = $this->postJson('/v1/admin/content/pages', $this->body('İlk'), $admin)->assertCreated();
        $url = '/v1/admin/content/pages/'.$created->json('id');

        $this->travel(5)->seconds();
        $saved = $this->putJson($url, $this->body('İkinci'), $admin + ['If-Match' => '"'.$created->json('modified').'"'])->assertOk();
        // Güncel sürümle sürdürmek serbest; eski sekmedeki sürüm kişinin kendisini gösterir.
        $this->travel(5)->seconds();
        $this->putJson($url, $this->body('Üçüncü'), $admin + ['If-Match' => '"'.$saved->json('modified').'"'])->assertOk();
        $this->putJson($url, $this->body('Eski sekme'), $admin + ['If-Match' => '"'.$created->json('modified').'"'])
            ->assertStatus(412)->assertJsonPath('details.self', true);
    }
}
