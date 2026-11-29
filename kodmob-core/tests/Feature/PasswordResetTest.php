<?php

namespace Tests\Feature;

use App\Core\Mail\SiteMail;
use App\Core\Sms\SmsGateway;
use App\Core\Sms\SmsProvider;
use App\Core\Sms\SmsProviders;
use App\Core\Sms\SmsSettings;
use App\Modules\Auth\Models\User;
use App\Modules\Auth\Services\TwoFactor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Panelde şifremi unuttum (Auth\Services\PasswordReset; docs/done-giris-kurtarma-raporu.md): yanıt kişiden bağımsız,
 * e-posta bağlantısı tek kullanımlık, SMS kodunda deneme sınırı, doğrulayıcı / yedek kodla yenileme, oturumlar
 * kapanır, kişiye bildirim, güvenlik günlüğü.
 */
class PasswordResetTest extends TestCase
{
    private const ENV = 'blog,briefs,sms';

    /** @var list<array{numbers:list<string>,text:string}> */
    public static array $sent = [];

    protected function setUp(): void
    {
        putenv('KODMOB_MODULES='.self::ENV);
        $_ENV['KODMOB_MODULES'] = $_SERVER['KODMOB_MODULES'] = self::ENV;
        parent::setUp();
        Http::fake(['api.pwnedpasswords.com/*' => Http::response("0000000000000000000000000000000000A:1\n", 200)]);
        Mail::fake();
        self::$sent = [];
        SmsProviders::register(new class implements SmsProvider
        {
            public function key(): string
            {
                return 'yakala';
            }

            public function label(): string
            {
                return 'Test';
            }

            public function help(): string
            {
                return '';
            }

            public function fields(): array
            {
                return [];
            }

            public function gateway(array $values): SmsGateway
            {
                return new class implements SmsGateway
                {
                    public function send(array $numbers, string $text, string $encoding): string
                    {
                        PasswordResetTest::$sent[] = ['numbers' => $numbers, 'text' => $text];

                        return 'test';
                    }

                    public function senders(): array
                    {
                        return ['TEST'];
                    }
                };
            }
        });
        SmsSettings::save(['provider' => 'yakala', 'values' => []]);
    }

    protected function tearDown(): void
    {
        SmsProviders::reset();
        parent::tearDown();
        putenv('KODMOB_MODULES');
        unset($_ENV['KODMOB_MODULES'], $_SERVER['KODMOB_MODULES']);
    }

    private function user(string $phone = ''): User
    {
        $this->admin();
        $user = User::query()->where('username', 'yonetici')->firstOrFail();
        $user->phone = $phone;
        $user->save();

        return $user;
    }

    private function linkToken(): string
    {
        $token = '';
        Mail::assertSent(SiteMail::class, function (SiteMail $mail) use (&$token) {
            if (preg_match('/[?&]sifirla=([A-Za-z0-9_-]+)/', (string) ($mail->action['url'] ?? ''), $m)) {
                $token = $m[1];
            }

            return $token !== '';
        });

        return $token;
    }

    private function smsCode(): string
    {
        preg_match('/(\d{6})/', (string) (end(self::$sent)['text'] ?? ''), $m);

        return $m[1] ?? '';
    }

    public function test_request_answers_the_same_for_unknown_and_known_users(): void
    {
        $this->user();
        $unknown = $this->postJson('/v1/auth/forgot', ['login' => 'kimse-yok'])->assertOk()->json();
        $known = $this->postJson('/v1/auth/forgot', ['login' => 'YONETICI'])->assertOk()->json();
        $this->assertSame($unknown, $known, 'kişinin varlığı yanıttan anlaşılmaz');
        $this->assertTrue($known['sms'], 'SMS aracı açık ve sağlayıcı ayarlı');
        $this->postJson('/v1/auth/forgot', ['login' => ''])->assertStatus(422);
    }

    public function test_email_link_sets_new_password_once_and_ends_sessions(): void
    {
        $user = $this->user();
        $this->assertSame(1, DB::table('refresh_tokens')->where('user_id', $user->id)->count());
        $this->postJson('/v1/auth/forgot', ['login' => 'yonetici@kodmob.test'])->assertOk();
        $token = $this->linkToken();
        $this->assertNotSame('', $token);
        $this->assertSame(0, DB::table('user_tokens')->where('token_hash', $token)->count(), 'yalnızca özeti saklanır');

        // şifre kuralı: kısa şifre reddedilir, bağlantı harcanmaz
        $this->postJson('/v1/auth/reset', ['method' => 'link', 'token' => $token, 'password' => 'kisa'])->assertStatus(422);
        $this->postJson('/v1/auth/reset', ['method' => 'link', 'token' => $token, 'password' => 'yeni-guclu-sifre-42'])
            ->assertOk()->assertJsonPath('username', 'yonetici')->assertJsonMissingPath('token');
        $this->postJson('/v1/auth/reset', ['method' => 'link', 'token' => $token, 'password' => 'baska-guclu-sifre-42'])->assertStatus(422);

        $this->assertSame(0, DB::table('refresh_tokens')->where('user_id', $user->id)->count(), 'oturumlar kapandı');
        $this->postJson('/v1/auth/token', ['username' => 'yonetici', 'password' => 'yeni-guclu-sifre-42'])->assertOk();
        $this->postJson('/v1/auth/token', ['username' => 'yonetici', 'password' => 'gizli-sifre-123'])->assertStatus(403);
        Mail::assertSent(SiteMail::class, fn (SiteMail $m) => $m->subjectLine === 'Panel şifreniz değiştirildi');
        $this->assertDatabaseHas('security_events', ['type' => 'password_reset', 'username' => 'yonetici']);
        $this->assertDatabaseHas('events', ['event_type' => 'auth.password_reset']);
    }

    public function test_sms_code_resets_password_and_wrong_tries_burn_the_code(): void
    {
        $this->user('+905551112233');
        $this->postJson('/v1/auth/forgot', ['login' => 'yonetici'])->assertOk();
        $this->assertCount(1, self::$sent);
        $this->assertStringEndsWith('5551112233', (string) self::$sent[0]['numbers'][0], 'kişinin telefonuna');
        $this->assertStringContainsString('şifre yenileme kodunuz', self::$sent[0]['text']);
        $code = $this->smsCode();
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $wrong = $code === '000000' ? '111111' : '000000';
        foreach (range(1, 4) as $_) {
            $this->postJson('/v1/auth/reset', ['method' => 'sms', 'login' => 'yonetici', 'code' => $wrong, 'password' => 'yeni-guclu-sifre-42'])
                ->assertStatus(422)->assertJsonPath('code', 'km_reset_code_invalid');
        }
        // doğru kod hâlâ geçer (4 yanlış); 5. yanlışta kod silinir
        $this->postJson('/v1/auth/reset', ['method' => 'sms', 'login' => 'yonetici', 'code' => $code, 'password' => 'yeni-guclu-sifre-42'])->assertOk();

        // adres IP başına dakikada 10 istekle sınırlı (11. istek 429): sınır dolsun diye bir dakika ileri
        $this->travel(61)->seconds();
        $this->postJson('/v1/auth/forgot', ['login' => 'yonetici'])->assertOk();
        $code = $this->smsCode();
        $wrong = $code === '000000' ? '111111' : '000000';
        foreach (range(1, 5) as $_) {
            $this->postJson('/v1/auth/reset', ['method' => 'sms', 'login' => 'yonetici', 'code' => $wrong, 'password' => 'baska-guclu-sifre-42'])->assertStatus(422);
        }
        $this->postJson('/v1/auth/reset', ['method' => 'sms', 'login' => 'yonetici', 'code' => $code, 'password' => 'baska-guclu-sifre-42'])->assertStatus(422);
    }

    public function test_authenticator_or_recovery_code_resets_password_only_with_two_factor(): void
    {
        $user = $this->user();
        // iki adımlı doğrulama kapalı: kod yolu yok
        $this->postJson('/v1/auth/reset', ['method' => 'authenticator', 'login' => 'yonetici', 'code' => '123456', 'password' => 'yeni-guclu-sifre-42'])->assertStatus(422);

        $secret = TwoFactor::newSecret();
        $user->two_factor_secret = $secret;
        $user->two_factor_confirmed_at = now();
        $user->save();
        $codes = TwoFactor::newRecoveryCodes($user);
        $now = intdiv(time(), 30);
        $this->postJson('/v1/auth/reset', ['method' => 'authenticator', 'login' => 'yonetici', 'code' => TwoFactor::code($secret, $now), 'password' => 'yeni-guclu-sifre-42'])->assertOk();
        // yedek kod: harcanır, ikinci kez geçmez
        $this->postJson('/v1/auth/reset', ['method' => 'authenticator', 'login' => 'yonetici', 'code' => $codes[0], 'password' => 'baska-guclu-sifre-42'])->assertOk();
        $this->postJson('/v1/auth/reset', ['method' => 'authenticator', 'login' => 'yonetici', 'code' => $codes[0], 'password' => 'ucuncu-guclu-sifre-42'])->assertStatus(422);
        $this->assertSame(count($codes) - 1, TwoFactor::remainingRecoveryCodes($user->fresh()));
        // girişte iki adımlı doğrulama sürer
        $this->postJson('/v1/auth/token', ['username' => 'yonetici', 'password' => 'baska-guclu-sifre-42'])->assertOk()->assertJsonPath('code', 'otp_required');
    }
}
