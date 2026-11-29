<?php

namespace Tests\Feature;

use App\Core\Security\Roles;
use Tests\TestCase;

/**
 * Projenin hazır rollere verdiği ad ve açıklama (`config/project.php` `roles`): çatının rolleri siteye göre adlandırılır
 * ("Editör: projeler, hizmetler, blog…"); işin başka olduğu projede kullanıcı formu yanıltmasın. `false`: rol yeni
 * kullanıcıya önerilmez, kullanıcısı yoksa Roller'de görünmez. Yetkiler ve kilitli roller değişmez.
 */
class ProjectRolesTest extends TestCase
{
    private function projectRoles(array $roles): void
    {
        config(['project.roles' => $roles]);
        Roles::forget();
    }

    public function test_project_renames_and_hides_default_roles(): void
    {
        $this->projectRoles([
            'editor' => ['label' => 'Personel', 'description' => 'Alış ve satış girer.', 'caps' => ['km_manage_system']],
            'sales' => false,
            // Kilitli roller projenin ayarıyla değişmez.
            'admin' => ['label' => 'Patron'],
            'yok' => ['label' => 'Tanımsız'],
        ]);
        $admin = $this->admin();

        $roles = collect($this->getJson('/v1/users/options', $admin)->assertOk()->json('roles'))->keyBy('value');
        $this->assertSame('Personel', $roles['editor']['label']);
        $this->assertSame('Alış ve satış girer.', $roles['editor']['description']);
        $this->assertTrue($roles['sales']['hidden']);
        $this->assertFalse($roles['editor']['hidden']);
        $this->assertSame('Yönetici', $roles['admin']['label']);
        $this->assertArrayNotHasKey('yok', $roles->all());
        // Ad değişir, yetkiler değişmez: projenin ayarı rol yetkisi vermez.
        $this->assertNotContains('km_manage_system', Roles::capsOf('editor'));

        // Kullanıcısı olmayan gizli rol Roller'de yok; kullanıcısı olunca görünür (yetkisi düzenlenebilsin).
        $slugs = fn () => array_column($this->getJson('/v1/roles', $admin)->assertOk()->json('roles'), 'slug');
        $this->assertNotContains('sales', $slugs());
        $this->postJson('/v1/users', ['username' => 'satisci', 'email' => 'satis@kodmob.test', 'display_name' => 'Satışçı', 'role' => 'sales', 'password' => 'Satis-sifre-2026'], $admin)
            ->assertCreated();
        $this->assertContains('sales', $slugs());
    }

    public function test_without_project_roles_defaults_stay(): void
    {
        $this->projectRoles([]);
        $roles = collect($this->getJson('/v1/users/options', $this->admin())->assertOk()->json('roles'))->keyBy('value');
        $this->assertSame('Editör', $roles['editor']['label']);
        $this->assertFalse($roles['sales']['hidden']);
    }
}
