<?php

namespace Tests\Feature;

use App\Core\Security\Roles;
use App\Core\Settings\SettingsService;
use App\Modules\Auth\Models\User;
use App\Modules\Auth\Services\TwoFactor;
use App\Modules\Security\SecurityModule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Herkesin girişi ve girişten sonraki zincir (6.0 aşama 3d; Modules\Account). */
class AccountLoginTest extends TestCase
{
    private const PASSWORD = 'gizli-sifre-123';

    private function person(string $username, string $role, array $extra = []): User
    {
        return User::query()->create($extra + [
            'username' => $username, 'email' => $username.'@kodmob.test', 'display_name' => ucfirst($username), 'password' => self::PASSWORD,
            'role' => $role, 'status' => User::ACTIVE, 'email_verified_at' => now(),
        ]);
    }

    private function enableTwoFactor(User $user): string
    {
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now()])->save();

        return $secret;
    }

    public function test_everyone_signs_in_and_next_step_follows_the_role(): void
    {
        $this->person('ayse', Roles::MEMBER);
        $this->person('editor', 'editor');

        $member = $this->postJson('/v1/auth/token', ['username' => 'AYSE@kodmob.test', 'password' => self::PASSWORD])->assertOk()
            ->assertJsonPath('next', 'app')->assertJsonPath('can_manage', false)->assertJsonPath('method', 'password')->assertCookie('km_refresh');
        $bearer = ['Authorization' => 'Bearer '.$member->json('token')];
        $this->getJson('/v1/admin/overview', $bearer)->assertForbidden();
        $this->postJson('/v1/auth/token/revoke', [], $bearer)->assertOk();
        $memberId = (int) DB::table('users')->where('username', 'ayse')->value('id');
        $this->assertSame(0, DB::table('events')->whereIn('event_type', ['auth.login', 'auth.logout'])->where('user_id', $memberId)->count(), 'üyenin girişi İşlem Geçmişi\'ne yazılmaz');

        $this->postJson('/v1/auth/token', ['username' => 'editor', 'password' => self::PASSWORD])->assertOk()->assertJsonPath('next', 'manage')->assertJsonPath('can_manage', true);
        $this->assertSame(1, DB::table('events')->where('event_type', 'auth.login')->where('user_id', (int) DB::table('users')->where('username', 'editor')->value('id'))->count());
        $this->postJson('/v1/auth/token', ['username' => 'editor', 'password' => 'yanlis-sifre'])->assertStatus(403)->assertJsonPath('code', 'jwt_auth_failed');

        // E-postası doğrulanmamış kişi girer, sonraki adım doğrulama (K49).
        DB::table('users')->where('username', 'ayse')->update(['email_verified_at' => null]);
        $this->postJson('/v1/auth/token', ['username' => 'ayse', 'password' => self::PASSWORD])->assertOk()->assertJsonPath('next', 'verify');

        $this->assertSame(['password', 'passkey'], array_column($this->getJson('/v1/auth/methods')->assertOk()->json('methods'), 'key'));
    }

    public function test_pending_and_passive_accounts_do_not_get_a_session(): void
    {
        $this->person('bekleyen', Roles::MEMBER, ['status' => User::PENDING]);
        $this->person('pasif', 'editor', ['status' => User::PASSIVE]);

        $this->postJson('/v1/auth/token', ['username' => 'bekleyen', 'password' => self::PASSWORD])->assertStatus(403)
            ->assertJsonPath('code', 'km_account_pending')->assertJsonMissingPath('token');
        // Pasif hesabın varlığı sızdırılmaz: yanlış şifreyle aynı yanıt.
        $this->postJson('/v1/auth/token', ['username' => 'pasif', 'password' => self::PASSWORD])->assertStatus(403)->assertJsonPath('code', 'jwt_auth_failed');
        $this->assertSame(0, DB::table('refresh_tokens')->count());
    }

    public function test_second_step_with_a_ticket(): void
    {
        Carbon::setTestNow('2026-12-09 10:00:00');
        $secret = $this->enableTwoFactor($this->person('ayse', Roles::MEMBER));
        $code = static fn () => TwoFactor::code($secret, intdiv(Carbon::now()->getTimestamp(), 30));

        $ticket = $this->postJson('/v1/auth/token', ['username' => 'ayse', 'password' => self::PASSWORD])->assertOk()
            ->assertJsonPath('code', 'otp_required')->assertJsonMissingPath('token')->json('ticket');
        $this->assertNotEmpty($ticket);
        $this->postJson('/v1/auth/two-factor', ['ticket' => $ticket, 'code' => '000000'])->assertStatus(403)->assertJsonPath('code', 'jwt_auth_otp_invalid');
        $this->postJson('/v1/auth/two-factor', ['ticket' => $ticket, 'code' => $code()])->assertOk()->assertJsonPath('next', 'app')->assertJsonPath('method', 'password');
        // Bilet tek kullanımlık.
        Carbon::setTestNow('2026-12-09 10:00:31');
        $this->postJson('/v1/auth/two-factor', ['ticket' => $ticket, 'code' => $code()])->assertStatus(403)->assertJsonPath('code', 'km_login_ticket_invalid');

        // Süresi dolan bilet geçmez; beş yanlış denemeden sonra bilet düşer.
        $late = $this->postJson('/v1/auth/token', ['username' => 'ayse', 'password' => self::PASSWORD])->json('ticket');
        Carbon::setTestNow('2026-12-09 10:06:00');
        $this->postJson('/v1/auth/two-factor', ['ticket' => $late, 'code' => $code()])->assertStatus(403)->assertJsonPath('code', 'km_login_ticket_invalid');
        $tired = $this->postJson('/v1/auth/token', ['username' => 'ayse', 'password' => self::PASSWORD])->json('ticket');
        DB::table('user_tokens')->where('purpose', 'otp:password')->update(['attempts' => 5]);
        $this->postJson('/v1/auth/two-factor', ['ticket' => $tired, 'code' => $code()])->assertStatus(403)->assertJsonPath('code', 'km_login_ticket_invalid');
    }

    public function test_two_factor_rule_covers_manage_or_everyone(): void
    {
        $this->person('ayse', Roles::MEMBER);
        $this->person('editor', 'editor');
        $login = fn (string $who) => $this->postJson('/v1/auth/token', ['username' => $who, 'password' => self::PASSWORD])->assertOk()->json('next');

        SettingsService::instance()->set(SecurityModule::REQUIRE_2FA, 'manage');
        $this->assertSame(['app', 'two_factor'], [$login('ayse'), $login('editor')]);
        SettingsService::instance()->set(SecurityModule::REQUIRE_2FA, 'all');
        $this->assertSame(['two_factor', 'two_factor'], [$login('ayse'), $login('editor')]);
        SettingsService::instance()->set(SecurityModule::REQUIRE_2FA, 'admins');
        $this->assertSame(['app', 'manage'], [$login('ayse'), $login('editor')]);
    }

    public function test_verified_phone_signs_in(): void
    {
        $this->person('telefonlu', Roles::MEMBER, ['email' => null, 'phone' => '+905320000000', 'phone_verified_at' => now()]);
        $this->person('dogrulanmamis', Roles::MEMBER, ['email' => null, 'phone' => '+905330000000']);

        $this->postJson('/v1/auth/token', ['username' => '0532 000 00 00', 'password' => self::PASSWORD])->assertOk()->assertJsonPath('next', 'app');
        $this->postJson('/v1/auth/token', ['username' => '+90 533 000 00 00', 'password' => self::PASSWORD])->assertStatus(403)->assertJsonPath('code', 'jwt_auth_failed');
    }
}
