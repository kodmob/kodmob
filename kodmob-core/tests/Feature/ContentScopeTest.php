<?php

namespace Tests\Feature;

use App\Core\Content\ContentScope;
use App\Core\Security\Capability;
use App\Core\Security\Roles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Kapsam politikası (6.0 aşama 3c, K6, K45): kişi kendi kayıtlarını, "herkesin içeriği" yetkisiyle hepsini. */
class ContentScopeTest extends TestCase
{
    private function body(string $title): array
    {
        return ['status' => 'draft', 'title' => $title, 'locale' => 'tr', 'html' => '<p>Metin</p>'];
    }

    public function test_author_sees_and_changes_only_own_posts(): void
    {
        $ayse = $this->as('author', 'ayse');
        $ali = $this->as('author', 'ali');
        $editor = $this->as('editor');

        $mine = $this->postJson('/v1/admin/content/posts', $this->body('Ayşe yazdı'), $ayse)->assertCreated()->json('id');
        $other = $this->postJson('/v1/admin/content/posts', $this->body('Ali yazdı'), $ali)->assertCreated()->json('id');
        $legacy = (int) DB::table('posts')->insertGetId(['locale' => 'tr', 'translation_group' => 'g-eski', 'slug' => 'eski', 'title' => 'Sahipsiz',
            'excerpt' => '', 'html' => '', 'cover_id' => 0, 'category' => '', 'status' => 'draft', 'published_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame([$mine], array_column($this->getJson('/v1/admin/content/posts', $ayse)->assertOk()->json('items'), 'id'));
        $this->getJson("/v1/admin/content/posts/$mine", $ayse)->assertOk()->assertJsonPath('title', 'Ayşe yazdı');

        // Başkasının kaydı ve sahipsiz kayıt yokmuş gibi: okuma, yazma, çeviri bağlama.
        foreach ([$other, $legacy] as $id) {
            $this->getJson("/v1/admin/content/posts/$id", $ayse)->assertNotFound();
            $this->putJson("/v1/admin/content/posts/$id", $this->body('Ele geçirme'), $ayse)->assertNotFound();
            $this->postJson("/v1/admin/content/posts/$id/unlink", [], $ayse)->assertNotFound();
        }
        $this->postJson("/v1/admin/content/posts/$mine/link", ['post_id' => $other], $ayse)->assertNotFound();
        $this->getJson("/v1/seo/meta/post/$other", $ayse)->assertNotFound();
        $this->getJson("/v1/seo/meta/post/$mine", $ayse)->assertOk();
        $this->assertSame('Ali yazdı', DB::table('posts')->where('id', $other)->value('title'));

        // Editör herkesinkini görür ve düzenler.
        $all = array_column($this->getJson('/v1/admin/content/posts', $editor)->assertOk()->json('items'), 'id');
        sort($all);
        $this->assertSame([$mine, $other, $legacy], $all);
        $this->putJson("/v1/admin/content/posts/$other", $this->body('Editör düzeltti'), $editor)->assertOk();
        $this->assertContains(Capability::ALL_CONTENT, Roles::capsOf('editor'));
        $this->assertNotContains(Capability::ALL_CONTENT, Roles::capsOf('author'));
    }

    public function test_relation_options_show_published_and_own_records(): void
    {
        $ayse = $this->as('author', 'ayse');
        $ali = $this->as('author', 'ali');
        $editor = $this->as('editor');
        $this->postJson('/v1/admin/content/posts', $this->body('Ayşe taslağı'), $ayse)->assertCreated();
        $this->postJson('/v1/admin/content/posts', $this->body('Ali taslağı'), $ali)->assertCreated();
        $this->postJson('/v1/admin/content/posts', ['status' => 'publish'] + $this->body('Yayındaki'), $editor)->assertCreated();

        $labels = fn (array $as) => array_column($this->getJson('/v1/options/posts', $as)->assertOk()->json('items'), 'label');
        $mine = $labels($ayse);
        sort($mine);
        $this->assertSame(['Ayşe taslağı', 'Yayındaki'], $mine);
        $this->assertCount(3, $labels($editor));
    }

    public function test_overview_and_delete_stay_in_the_scope(): void
    {
        // Elle kurulan rol: Genel bakış, blog, silme; "herkesin içeriği" yok.
        $role = Roles::create(['label' => 'Kendi yazıları', 'caps' => [Capability::ACCESS_PANEL, Capability::VIEW_OVERVIEW, Capability::MANAGE_POSTS, Capability::DELETE_CONTENT]]);
        $ayse = $this->as($role['slug'], 'ayse');
        $ali = $this->as('author', 'ali');
        $mine = $this->postJson('/v1/admin/content/posts', $this->body('Ayşe yazdı'), $ayse)->assertCreated()->json('id');
        $other = $this->postJson('/v1/admin/content/posts', $this->body('Ali taslağı'), $ali)->assertCreated()->json('id');

        // Genel bakış › Son değişenler: başkasının taslağının adı görünmez.
        $widgets = array_column($this->getJson('/v1/admin/dashboard?surface=app', $ayse)->assertOk()->json('widgets'), null, 'key');
        $this->assertSame(['Ayşe yazdı'], array_column($widgets['recent']['data']['items'], 'title'));

        // Silinenler'e taşıma: başkasının kaydı yokmuş gibi.
        $this->postJson('/v1/records/hide', ['type' => 'post', 'id' => $other], $ayse)->assertNotFound();
        $this->assertNull(DB::table('posts')->where('id', $other)->value('deleted_at'));
        $this->postJson('/v1/records/hide', ['type' => 'post', 'id' => $mine], $ayse)->assertOk();
    }

    public function test_panel_records_belong_to_their_creator(): void
    {
        $role = Roles::create(['label' => 'Proje yazarı', 'caps' => [Capability::ACCESS_PANEL, 'km_manage_projects']]);
        $zeynep = $this->as($role['slug'], 'zeynep');
        $can = $this->as($role['slug'], 'can');
        $admin = $this->admin();

        $old = $this->postJson('/v1/admin/content/projects', ['status' => 'draft', 'i18n' => ['tr' => ['title' => 'Yöneticinin projesi']]], $admin)->assertCreated()->json('id');
        $mine = $this->postJson('/v1/admin/content/projects', ['status' => 'draft', 'i18n' => ['tr' => ['title' => 'Zeynep\'in projesi']]], $zeynep)->assertCreated()->json('id');
        $this->assertSame(['user', $this->userId('zeynep')], [DB::table('contents')->where('id', $mine)->value('owner_type'), (int) DB::table('contents')->where('id', $mine)->value('owner_id')]);
        // Herkesin içeriğini gören de eklediği kaydın sahibidir.
        $this->assertSame($this->userId('yonetici'), (int) DB::table('contents')->where('id', $old)->value('owner_id'));

        $this->assertSame([$mine], array_column($this->getJson('/v1/admin/content/projects', $zeynep)->assertOk()->json('items'), 'id'));
        $this->assertSame([], $this->getJson('/v1/admin/content/projects', $can)->assertOk()->json('items'));
        $this->getJson("/v1/admin/content/projects/$mine", $can)->assertNotFound();
        $this->deleteJson("/v1/admin/content/projects/$old", [], $zeynep)->assertNotFound();
        // Sıralama herkesin kayıtlarına dokunur.
        $this->postJson('/v1/admin/content/projects/order', ['ids' => [$mine, $old]], $zeynep)->assertForbidden()->assertJsonPath('details.capability', Capability::ALL_CONTENT);
        $this->assertCount(2, $this->getJson('/v1/admin/content/projects', $admin)->assertOk()->json('items'));
    }

    public function test_upgrade_keeps_stored_content_roles_seeing_everything(): void
    {
        $writer = Roles::create(['label' => 'İçerikçi', 'caps' => [Capability::ACCESS_PANEL, 'km_manage_projects']]);
        $support = Roles::create(['label' => 'Destek', 'caps' => [Capability::ACCESS_PANEL, Capability::VIEW_USERS]]);
        Roles::setCaps('author', [Capability::ACCESS_PANEL, Capability::MANAGE_POSTS, Capability::MANAGE_MEDIA]);

        $this->assertSame([$writer['slug']], ContentScope::grantToStoredRoles());
        $this->assertContains(Capability::ALL_CONTENT, Roles::capsOf($writer['slug']));
        $this->assertNotContains(Capability::ALL_CONTENT, Roles::capsOf($support['slug']));
        $this->assertNotContains(Capability::ALL_CONTENT, Roles::capsOf('author'));
        $this->assertSame([], ContentScope::grantToStoredRoles());
    }

    public function test_media_library_is_scoped_to_uploader(): void
    {
        $ayse = $this->as('author', 'ayse');
        $ali = $this->as('author', 'ali');
        $editor = $this->as('editor');
        $upload = function (array $h, string $name): int {
            $path = tempnam(sys_get_temp_dir(), 'km').'.png';
            $image = imagecreatetruecolor(40, 30);
            imagepng($image, $path);

            return (int) $this->post('/v1/admin/media', ['file' => new UploadedFile($path, $name, 'image/png', null, true), 'alts' => ['tr' => $name]], $h)->assertCreated()->json('id');
        };
        $mine = $upload($ayse, 'ayse.png');
        $other = $upload($ali, 'ali.png');

        $this->assertSame([$mine], array_column($this->getJson('/v1/admin/media', $ayse)->assertOk()->json('items'), 'id'));
        $this->assertCount(2, $this->getJson('/v1/admin/media', $editor)->assertOk()->json('items'));
        $this->putJson("/v1/admin/media/$other", ['alts' => ['tr' => 'Değişti']], $ayse)->assertNotFound();
        $this->getJson("/v1/admin/media/$other/usage", $ayse)->assertNotFound();
        $this->deleteJson("/v1/admin/media/$other", [], $ayse)->assertNotFound();
        $this->putJson("/v1/admin/media/$mine", ['alts' => ['tr' => 'Benim']], $ayse)->assertOk();

        // Temizlik de kapsamda: kendi kullanılmayan görselleri.
        DB::table('media')->update(['created_at' => now()->subDays(3)]);
        $this->postJson('/v1/admin/media/purge', [], $ayse)->assertOk()->assertJsonPath('deleted', 1);
        $this->assertSame([$other], DB::table('media')->pluck('id')->map(static fn ($id) => (int) $id)->all());
    }

    /** 6.0 (K37, K68): içerik uçları kaynağın adresinde yönetim yetkisi istemez; eski `admin/` adresi yönetime girene. */
    public function test_content_addresses_open_without_manage_access(): void
    {
        // Yönetime giremeyen tek hazır rol Üye; proje ona app'te bir türün yetkisini vermiş olsun (rol düzenleyicisi her role
        // yönetime girişi ekler, bu yüzden doğrudan tabloya).
        DB::table('roles')->updateOrInsert(['slug' => Roles::MEMBER], ['label' => 'Üye', 'caps' => json_encode(['km_manage_projects', Capability::MANAGE_MEDIA]), 'created_at' => now(), 'updated_at' => now()]);
        Roles::forget();
        $zeynep = $this->as(Roles::MEMBER, 'zeynep');
        $admin = $this->admin();

        $this->getJson('/v1/schema/projects', $zeynep)->assertOk();
        $id = $this->postJson('/v1/content/projects', ['status' => 'draft', 'i18n' => ['tr' => ['title' => 'App\'ten']]], $zeynep)->assertCreated()->json('id');
        $this->assertSame([$id], array_column($this->getJson('/v1/content/projects', $zeynep)->assertOk()->json('items'), 'id'));
        $item = $this->getJson("/v1/content/projects/$id", $zeynep)->assertOk()->json();
        $item['i18n']['tr']['title'] = 'App\'ten düzeltildi';
        $this->putJson("/v1/content/projects/$id", $item, $zeynep)->assertOk();
        $this->getJson('/v1/media', $zeynep)->assertOk();
        $this->postJson('/v1/media', ['file' => UploadedFile::fake()->image('kapak.jpg', 40, 40)], $zeynep)->assertCreated();

        // Eski adres yönetime girebilene (6.x boyunca takma ad); yönetici iki adresi de kullanır.
        $this->getJson('/v1/admin/content/projects', $zeynep)->assertForbidden();
        $this->getJson('/v1/admin/content/projects', $admin)->assertOk();
        $this->getJson("/v1/content/projects/$id", $admin)->assertOk()->assertJsonPath('i18n.tr.title', 'App\'ten düzeltildi');

        // Yetkisi olmayan türün uçları kapalı.
        $this->getJson('/v1/content/pages', $zeynep)->assertForbidden();
        // Silme ayrı yetki (app'te de).
        $this->deleteJson("/v1/content/projects/$id", [], $zeynep)->assertForbidden()->assertJsonPath('details.capability', Capability::DELETE_CONTENT);
        $this->deleteJson("/v1/content/projects/$id", [], $admin)->assertNoContent();
    }
}
