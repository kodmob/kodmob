<?php

namespace Tests\Feature;

use App\Core\Security\Capability;
use App\Core\Security\Roles;
use App\Modules\Auth\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Tek kimlik (6.0 aşama 3a, K8): üye ile panel kullanıcısı `users`'ta; dış hesaplar `user_identities`'de; hazır rol Üye.
 */
class IdentityTest extends TestCase
{
    public function test_a_person_may_have_no_email_or_password(): void
    {
        // Telefonla ya da dış hesapla gelen kişi: e-postası ve şifresi yok.
        $user = User::query()->create(['username' => 'telefonlu', 'display_name' => 'Telefonlu', 'role' => Roles::MEMBER, 'status' => User::ACTIVE,
            'phone' => '+905321112233', 'phone_verified_at' => now(), 'consent_at' => now(), 'locale' => 'tr', 'profile' => ['bio' => 'Merhaba'], 'privacy' => ['searchable' => false]]);
        $fresh = User::query()->findOrFail($user->id);
        $this->assertNull($fresh->email);
        $this->assertNull($fresh->getAuthPassword());
        $this->assertSame(['bio' => 'Merhaba'], $fresh->profile);
        $this->assertNotNull($fresh->phone_verified_at);
        $this->assertNull($fresh->email_verified_at);

        // E-posta yine tekil; boş e-posta birden çok kişide olabilir.
        User::query()->create(['username' => 'ikinci', 'display_name' => 'İkinci', 'role' => Roles::MEMBER, 'status' => User::ACTIVE]);
        $this->expectException(QueryException::class);
        $this->as('editor', 'birinci');
        User::query()->create(['username' => 'ucuncu', 'email' => 'birinci@kodmob.test', 'display_name' => 'Üçüncü', 'role' => Roles::MEMBER]);
    }

    public function test_external_accounts_are_unique_per_method(): void
    {
        $this->as('editor', 'baglayan');
        $id = $this->userId('baglayan');
        DB::table('user_identities')->insert(['user_id' => $id, 'method' => 'google', 'subject' => '1234', 'email' => 'a@b.test', 'created_at' => now()]);
        DB::table('user_identities')->insert(['user_id' => $id, 'method' => 'apple', 'subject' => '1234', 'created_at' => now()]);
        $this->assertSame(2, DB::table('user_identities')->where('user_id', $id)->count());

        // Kişi silinince dış hesapları da gider.
        User::query()->whereKey($id)->delete();
        $this->assertSame(0, DB::table('user_identities')->count());

        $this->expectException(QueryException::class);
        $this->as('editor', 'baska');
        DB::table('user_identities')->insert(['user_id' => $this->userId('baska'), 'method' => 'google', 'subject' => 'x', 'created_at' => now()]);
        DB::table('user_identities')->insert(['user_id' => $this->userId('baska'), 'method' => 'google', 'subject' => 'x', 'created_at' => now()]);
    }

    public function test_member_role_has_no_panel_access(): void
    {
        $role = Roles::get(Roles::MEMBER);
        $this->assertNotNull($role);
        // Tek yetkisi kendi kayıtlarını girmek (K69); yönetime giriş yok.
        $this->assertSame([Capability::SUBMIT_CONTENT], Roles::capsOf(Roles::MEMBER));
        $this->assertSame('Member', $this->getJson('/v1/roles', $this->admin() + ['X-Kodmob-Lang' => 'en'])->json('roles.5.label'));

        // Üye de aynı uçtan girer (3d); yönetimin uçları rolün yetkisiyle kapalı.
        $this->as(Roles::MEMBER, 'uye');
        $token = $this->postJson('/v1/auth/token', ['username' => 'uye', 'password' => 'gizli-sifre-123'])->assertOk()
            ->assertJsonPath('can_manage', false)->json('token');
        $this->getJson('/v1/me', ['Authorization' => 'Bearer '.$token])->assertForbidden();
    }
}
