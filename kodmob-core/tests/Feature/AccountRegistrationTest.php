<?php

namespace Tests\Feature;

use App\Core\Mail\SiteMail;
use App\Core\Security\Roles;
use App\Core\Settings\SettingsService;
use App\Modules\Account\Registration;
use App\Modules\Auth\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Kayıt (K9) ve e-posta doğrulama (K49): 6.0 aşama 3d; Modules\Account. */
class AccountRegistrationTest extends TestCase
{
    private const PASSWORD = 'guclu-sifre-2026';

    /** @return array<string,mixed> */
    private function form(array $extra = []): array
    {
        return $extra + [
            'name' => 'Ayşe Yılmaz', 'email' => 'Ayse@Ornek.test', 'password' => self::PASSWORD, 'consent' => true,
            'website' => '', 'fill_ms' => 12_000,
        ];
    }

    /** Son doğrulama e-postasının kodu ve bağlantı jetonu. @return array{0:string,1:string} */
    private function verificationMail(): array
    {
        $code = $token = '';
        Mail::assertSent(SiteMail::class, function (SiteMail $mail) use (&$code, &$token) {
            if (preg_match('/\b(\d{6})\b/', implode(' ', $mail->lines), $m) && preg_match('/[?&]token=([A-Za-z0-9_-]+)/', (string) ($mail->action['url'] ?? ''), $t)) {
                [$code, $token] = [$m[1], $t[1]];
            }

            return $code !== '';
        });

        return [$code, $token];
    }

    public function test_registration_is_closed_by_default(): void
    {
        $this->assertSame(Registration::CLOSED, Registration::mode());
        $this->postJson('/v1/auth/register', $this->form())->assertStatus(403)->assertJsonPath('code', 'km_registration_closed');
        $this->assertSame(0, User::query()->count());
    }

    public function test_open_registration_signs_in_and_asks_for_verification(): void
    {
        Mail::fake();
        SettingsService::instance()->set(Registration::SETTING, Registration::OPEN);

        // Bot denetimleri: tuzak alan, çok hızlı doldurulan form.
        $this->postJson('/v1/auth/register', $this->form(['website' => 'http://spam.test']))->assertStatus(422)->assertJsonPath('code', 'km_registration_rejected');
        $this->postJson('/v1/auth/register', $this->form(['fill_ms' => 800]))->assertStatus(422)->assertJsonPath('code', 'km_registration_rejected');
        // Alanlar birlikte denetlenir.
        $this->postJson('/v1/auth/register', $this->form(['name' => 'A', 'consent' => false, 'password' => 'kisa']))->assertStatus(422)
            ->assertJsonValidationErrorFor('name', 'details.fields')->assertJsonValidationErrorFor('consent', 'details.fields')->assertJsonValidationErrorFor('password', 'details.fields');

        $res = $this->postJson('/v1/auth/register', $this->form())->assertCreated()
            ->assertJsonPath('next', 'verify')->assertJsonPath('can_manage', false)->assertCookie('km_refresh');
        $user = User::query()->where('email', 'ayse@ornek.test')->firstOrFail();
        $this->assertSame(Roles::MEMBER, $user->role);
        $this->assertSame(User::ACTIVE, $user->status);
        $this->assertSame('ayse-yilmaz', $user->username);
        $this->assertNotNull($user->consent_at);
        $this->assertNull($user->email_verified_at);

        // Aynı e-postayla ikinci kayıt yok.
        $this->postJson('/v1/auth/register', $this->form(['name' => 'Başka']))->assertStatus(422)->assertJsonValidationErrorFor('email', 'details.fields');

        $bearer = ['Authorization' => 'Bearer '.$res->json('token')];
        $this->getJson('/v1/auth/me', $bearer)->assertOk()->assertJsonPath('next', 'verify')->assertJsonPath('email_verified', false)->assertJsonPath('role.slug', Roles::MEMBER);
        $this->getJson('/v1/auth/me')->assertUnauthorized();

        [$code] = $this->verificationMail();
        $wrong = $code === '000000' ? '111111' : '000000';
        $this->postJson('/v1/auth/verify', ['code' => $wrong], $bearer)->assertStatus(422)->assertJsonValidationErrorFor('code', 'details.fields');
        $this->postJson('/v1/auth/verify', ['code' => $code], $bearer)->assertOk()->assertJsonPath('next', 'app');
        $this->assertNotNull($user->refresh()->email_verified_at);
        $this->getJson('/v1/auth/me', $bearer)->assertOk()->assertJsonPath('email_verified', true)->assertJsonPath('next', 'app');
        // Doğrulanmış e-postaya yeni kod gitmez.
        $this->postJson('/v1/auth/verify/resend', [], $bearer)->assertOk()->assertJsonPath('ok', false);
        $this->assertSame(0, DB::table('user_tokens')->where('user_id', $user->id)->whereIn('purpose', ['verify', 'verify-link'])->count());
    }

    public function test_code_falls_after_wrong_tries_and_link_verifies_once(): void
    {
        Mail::fake();
        SettingsService::instance()->set(Registration::SETTING, Registration::OPEN);
        $bearer = ['Authorization' => 'Bearer '.$this->postJson('/v1/auth/register', $this->form())->assertCreated()->json('token')];
        [$code, $token] = $this->verificationMail();
        $wrong = $code === '000000' ? '111111' : '000000';
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/v1/auth/verify', ['code' => $wrong], $bearer)->assertStatus(422);
        }
        $this->postJson('/v1/auth/verify', ['code' => $code], $bearer)->assertStatus(422);

        // Bağlantı yine geçer (ayrı jeton), bir kez.
        $this->get('/v1/auth/verify?token='.$token)->assertRedirect()->assertRedirectContains('email-verified=1');
        $this->assertNotNull(User::query()->where('email', 'ayse@ornek.test')->value('email_verified_at'));
        $this->get('/v1/auth/verify?token='.$token)->assertRedirectContains('email-verified=0');
        $this->get('/v1/auth/verify?token=uydurma')->assertRedirectContains('email-verified=0');
    }

    public function test_approval_keeps_the_person_out_until_activated(): void
    {
        Mail::fake();
        $admin = $this->admin();
        SettingsService::instance()->set(Registration::SETTING, Registration::APPROVAL);

        // Süreyi göndermeyen istemci (uygulama) denetime girmez.
        $this->postJson('/v1/auth/register', array_diff_key($this->form(), ['fill_ms' => true]))->assertCreated()->assertJsonPath('next', 'approval')->assertJsonMissingPath('token');
        $user = User::query()->where('email', 'ayse@ornek.test')->firstOrFail();
        $this->assertSame(User::PENDING, $user->status);
        $this->assertSame(1, DB::table('notifications')->where('type', 'account.pending')->where('user_id', $this->userId('yonetici'))->count());

        $this->postJson('/v1/auth/token', ['username' => 'ayse@ornek.test', 'password' => self::PASSWORD])->assertStatus(403)->assertJsonPath('code', 'km_account_pending');

        $this->postJson('/v1/users/'.$user->id.'/activate', [], $admin)->assertOk();
        $this->assertSame(User::ACTIVE, $user->refresh()->status);
        Mail::assertSent(SiteMail::class, fn (SiteMail $mail) => $mail->subjectLine === 'Hesabınız onaylandı');
        $this->postJson('/v1/auth/token', ['username' => 'ayse@ornek.test', 'password' => self::PASSWORD])->assertOk()->assertJsonPath('next', 'verify');
    }

    public function test_upgrade_keeps_registration_open_where_members_exist(): void
    {
        $migration = require database_path('migrations/2026_12_09_000500_registration_setting.php');
        $migration->up();
        $this->assertSame(Registration::CLOSED, Registration::mode(), 'üyesiz sitede kayıt kapalı kalır');

        Schema::create('members', function ($table) {
            $table->id();
            $table->string('email')->nullable();
        });
        DB::table('members')->insert(['email' => 'uye@ornek.test']);
        $migration->up();
        SettingsService::instance()->flush();
        $this->assertSame(Registration::OPEN, Registration::mode());
        Schema::drop('members');
    }
}
