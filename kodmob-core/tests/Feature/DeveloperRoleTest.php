<?php

namespace Tests\Feature;

use App\Core\Security\Capability;
use App\Core\Security\Roles;
use App\Modules\Auth\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Sistem Yöneticisi rolü (docs/gelistirici-rolu-raporu.md): çekirdek (sistem) ayarları yalnızca Sistem Yöneticisi'nde; müşteriye
 * verilen Yönetici işin ekranlarını, kullanıcıları ve Proje Ayarları'nı yönetir, çekirdeğe sunucu da kapalıdır.
 */
class DeveloperRoleTest extends TestCase
{
    public function test_yonetici_cekirdek_yetkileri_disinda_her_seyi_gelistirici_hepsini_alir(): void
    {
        $all = Capability::keys();
        $this->assertSame($all, Roles::capsOf(Roles::DEVELOPER));
        $admin = Roles::capsOf(Roles::ADMIN);
        $this->assertSame([], array_values(array_intersect($admin, Capability::CORE)));
        $this->assertContains(Capability::MANAGE_USERS, $admin);
        $this->assertContains(Capability::MANAGE_SETTINGS, $admin);
        $this->assertTrue(Roles::get(Roles::ADMIN)['locked']);
        $this->assertTrue(Roles::get(Roles::DEVELOPER)['locked']);
        $this->putJson('/v1/roles/admin/caps', ['caps' => $all], $this->admin())->assertStatus(409);
    }

    public function test_en_ust_rolun_adi_sistem_yoneticisi_eski_kayit_da_cevrilir(): void
    {
        $this->assertSame('Sistem Yöneticisi', Roles::get(Roles::DEVELOPER)['label']);
        // Panelde düzenlenmiş (adı tabloda duran) eski kurulum: migration eski adı çevirir, elle verilen ada dokunmaz.
        DB::table('roles')->updateOrInsert(['slug' => Roles::DEVELOPER], ['label' => 'Geliştirici', 'system' => 1]);
        $migration = require database_path('migrations/2026_12_04_000100_rename_developer_role_label.php');
        $migration->up();
        $this->assertSame('Sistem Yöneticisi', DB::table('roles')->where('slug', Roles::DEVELOPER)->value('label'));
        DB::table('roles')->where('slug', Roles::DEVELOPER)->update(['label' => 'Teknik Sorumlu']);
        $migration->up();
        $this->assertSame('Teknik Sorumlu', DB::table('roles')->where('slug', Roles::DEVELOPER)->value('label'));
    }

    public function test_musterinin_yoneticisine_cekirdek_kapali_isin_ekranlari_acik(): void
    {
        $musteri = $this->customerAdmin();
        foreach (['/v1/system/tools', '/v1/system/mail', '/v1/system/jobs', '/v1/system/openapi', '/v1/system/health', '/v1/roles', '/v1/security/sessions', '/v1/system/ai'] as $url) {
            $this->getJson($url, $musteri)->assertForbidden();
        }
        $this->getJson('/v1/users', $musteri)->assertOk();
        $this->getJson('/v1/system/tools', $this->admin())->assertOk();

        // Ayarlar: sistem kapsamlı ayar (ör. Cloudflare kenar önbelleği) listede yok, yazılamaz; proje ayarı yazılır.
        $keys = array_column($this->getJson('/v1/settings', $musteri)->assertOk()->json('items') ?? [], 'key');
        $this->assertNotContains('site.edge_ttl', $keys);
        $this->assertNotEmpty($keys, 'proje ayarları görünür');
        $system = collect($this->getJson('/v1/settings', $this->admin())->json('items'))->firstWhere('scope', 'system');
        $this->assertNotNull($system);
        // Reddedilen ayar yanıtın `errors`'unda; hiçbir ayar değişmez.
        $this->putJson('/v1/settings', ['values' => [$system['key'] => $system['value']]], $musteri)
            ->assertOk()->assertJsonPath('changed', [])->assertJson(['errors' => [$system['key'] => 'Bu ayarı değiştirme yetkiniz yok.']]);
    }

    public function test_gelistirici_hesabina_ve_rolune_yalnizca_gelistirici_dokunur(): void
    {
        $this->admin('gelistirici');
        $musteri = $this->customerAdmin();
        $dev = $this->userId('gelistirici');
        $this->postJson('/v1/users', ['username' => 'yeni', 'email' => 'yeni@kodmob.test', 'display_name' => 'Yeni', 'role' => 'developer', 'password' => 'Yeni-sifre-2026'], $musteri)
            ->assertForbidden();
        $this->putJson("/v1/users/{$dev}", ['display_name' => 'Değişti'], $musteri)->assertForbidden();
        $this->postJson("/v1/users/{$dev}/deactivate", [], $musteri)->assertForbidden();
        // Müşterinin Yönetici'si Yönetici açabilir (işletmenin ikinci yöneticisi).
        $this->postJson('/v1/users', ['username' => 'ortak', 'email' => 'ortak@kodmob.test', 'display_name' => 'Ortak', 'role' => 'admin', 'password' => 'Guclu-Parola-8814'], $musteri)
            ->assertCreated();
    }

    public function test_kurulum_ekrani_gelistiriciyi_ve_istege_bagli_musterinin_yoneticisini_acar(): void
    {
        DB::table('users')->delete();
        $token = str_repeat('k7', 16);
        config(['kodmob.setup_token' => $token]);
        $gelistirici = ['token' => $token, 'username' => 'gelistirici', 'email' => 'dev@kodmob.test', 'password' => 'Gizli-sifre-2026', 'password_confirmation' => 'Gizli-sifre-2026'];

        // Yönetici bilgisi eksik / hatalıysa hiçbir hesap açılmaz (ikisi birlikte).
        $this->post('/v1/setup?token='.$token, $gelistirici + ['manager_username' => 'musteri', 'manager_email' => 'yanlis', 'manager_password' => 'Musteri-2026x', 'manager_password_confirmation' => 'Musteri-2026x'])
            ->assertOk()->assertSee('Müşterinin Yönetici hesabı: geçerli bir e-posta adresi yazın.');
        $this->assertSame(0, DB::table('users')->count());
        $this->post('/v1/setup?token='.$token, $gelistirici + ['manager_username' => 'gelistirici', 'manager_email' => 'm@kodmob.test', 'manager_password' => 'Musteri-2026x', 'manager_password_confirmation' => 'Musteri-2026x'])
            ->assertOk()->assertSee('kullanıcı adı geliştiricininkinden farklı olmalı');
        $this->assertSame(0, DB::table('users')->count());

        $this->post('/v1/setup?token='.$token, $gelistirici + ['manager_username' => 'musteri', 'manager_display_name' => 'Müşteri', 'manager_email' => 'm@kodmob.test', 'manager_password' => 'Musteri-2026x', 'manager_password_confirmation' => 'Musteri-2026x'])
            ->assertOk()->assertSee('Kurulum tamam.')->assertSee('musteri');
        $this->assertSame(['gelistirici' => Roles::DEVELOPER, 'musteri' => Roles::ADMIN], DB::table('users')->orderBy('id')->pluck('role', 'username')->all());
        $this->postJson('/v1/auth/token', ['username' => 'musteri', 'password' => 'Musteri-2026x'])->assertOk();
    }

    public function test_kurulum_ekrani_yalnizca_gelistiriciyle_de_tamamlanir(): void
    {
        DB::table('users')->delete();
        $token = str_repeat('k8', 16);
        config(['kodmob.setup_token' => $token]);
        $this->post('/v1/setup?token='.$token, ['username' => 'gelistirici', 'email' => 'dev@kodmob.test', 'password' => 'Gizli-sifre-2026', 'password_confirmation' => 'Gizli-sifre-2026', 'manager_username' => ''])
            ->assertOk()->assertSee('Kurulum tamam.');
        $this->assertSame(['gelistirici' => Roles::DEVELOPER], DB::table('users')->pluck('role', 'username')->all());
    }

    public function test_var_olan_kurulumda_en_eski_yonetici_gelistirici_olur(): void
    {
        DB::table('users')->delete();
        foreach (['ilk', 'ikinci'] as $ad) {
            User::query()->create(['username' => $ad, 'email' => "{$ad}@kodmob.test", 'display_name' => $ad, 'password' => 'Gizli-sifre-2026', 'role' => User::ADMIN, 'status' => User::ACTIVE]);
        }
        $migration = require database_path('migrations/2026_11_24_000200_add_developer_role.php');
        $migration->up();
        $this->assertSame(['ilk' => 'developer', 'ikinci' => 'admin'], DB::table('users')->orderBy('id')->pluck('role', 'username')->all());
        $migration->up();
        $this->assertSame(1, DB::table('users')->where('role', 'developer')->count(), 'ikinci çalıştırmada değişmez');
    }
}
