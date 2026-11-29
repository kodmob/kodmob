<?php

namespace Kodmob\Members\Tests;

use App\Core\Sms\SmsGateway;
use App\Core\Sms\SmsProvider;
use App\Core\Sms\SmsProviders;
use App\Core\Sms\SmsSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Telefonla doğrulama ve SMS ile şifre yenileme (Faz 3.3, Modules\Members\MemberPhone): kod SMS ile, özeti saklanır;
 * deneme sınırı; doğrulanmış telefonla giriş; numara kayıtlı mı söylenmez.
 */
class MemberPhoneTest extends TestCase
{
    private const ENV = 'blog,briefs,members,sms';

    /** @var list<array{numbers:list<string>,text:string}> */
    public static array $sent = [];

    protected function setUp(): void
    {
        putenv('KODMOB_MODULES='.self::ENV);
        $_ENV['KODMOB_MODULES'] = $_SERVER['KODMOB_MODULES'] = self::ENV;
        parent::setUp();
        $this->withCredentials();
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
                        MemberPhoneTest::$sent[] = ['numbers' => $numbers, 'text' => $text];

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
        // Sahte sağlayıcı süreçte kalmasın (SmsTest sağlayıcı listesini denetler).
        SmsProviders::reset();
        parent::tearDown();
        putenv('KODMOB_MODULES');
        unset($_ENV['KODMOB_MODULES'], $_SERVER['KODMOB_MODULES']);
    }

    private function lastCode(): string
    {
        preg_match('/\b(\d{6})\b/', (string) end(self::$sent)['text'], $m);

        return $m[1] ?? '';
    }

    public function test_phone_is_verified_by_code_then_used_to_log_in_and_reset(): void
    {
        $res = $this->postJson('/v1/members/register', [
            'name' => 'Ayşe Yılmaz', 'email' => 'ayse@ornek.test', 'password' => 'Guclu-sifre-2026', 'consent' => true, 'website' => '',
            'started_at' => (int) (microtime(true) * 1000) - 10000, 'locale' => 'tr',
        ])->assertOk();
        $this->withUnencryptedCookie('km_member', (string) $res->getCookie('km_member', false)?->getValue());

        $this->postJson('/v1/members/phone/code')->assertStatus(422)->assertJsonStructure(['details' => ['fields' => ['phone']]]);
        $this->putJson('/v1/members/me', ['phone' => '0532 111 22 33'])->assertOk()
            ->assertJsonPath('profile.phone_verified', false)->assertJsonPath('profile.sms', true);
        $this->postJson('/v1/members/phone/code')->assertOk()->assertJsonPath('minutes', 10);
        $this->assertSame(['5321112233'], self::$sent[0]['numbers']);
        $code = $this->lastCode();
        $this->assertSame(6, strlen($code));
        $this->assertFalse(DB::table('member_tokens')->where('token_hash', 'like', '%'.$code.'%')->exists(), 'kod düz saklanmaz');

        // Yanlış kod; doğru kod doğrular.
        $this->postJson('/v1/members/phone/verify', ['code' => $code === '000000' ? '111111' : '000000'])->assertStatus(422)->assertJsonPath('details.fields.code', 'Kod hatalı ya da süresi dolmuş.');
        $this->postJson('/v1/members/phone/verify', ['code' => $code])->assertOk()->assertJsonPath('profile.phone_verified', true);
        $this->postJson('/v1/members/phone/code')->assertStatus(422);

        // Numara değişince doğrulama düşer; eskisine dönülse de yeniden doğrulanır.
        $this->putJson('/v1/members/me', ['phone' => '+90 532 999 88 77'])->assertOk()->assertJsonPath('profile.phone_verified', false);
        $this->postJson('/v1/members/phone/code')->assertOk();
        $this->postJson('/v1/members/phone/verify', ['code' => $this->lastCode()])->assertOk();

        // Doğrulanmış telefonla giriş.
        $this->postJson('/v1/members/logout')->assertOk();
        $this->postJson('/v1/members/login', ['email' => '0532 999 88 77', 'password' => 'Guclu-sifre-2026'])->assertOk()->assertJsonPath('member.email', 'ayse@ornek.test');
        $this->postJson('/v1/members/login', ['email' => '0532 111 22 33', 'password' => 'Guclu-sifre-2026'])->assertStatus(422);

        // SMS ile şifre yenileme: kayıtsız numara için de aynı yanıt (SMS gitmez).
        $count = count(self::$sent);
        $this->postJson('/v1/members/forgot/sms', ['phone' => '0555 000 00 00'])->assertOk();
        $this->assertCount($count, self::$sent);
        $this->postJson('/v1/members/forgot/sms', ['phone' => '05329998877'])->assertOk();
        $this->assertCount($count + 1, self::$sent);
        $this->postJson('/v1/members/reset/sms', ['phone' => '05329998877', 'code' => $this->lastCode(), 'password' => 'Yeni-sifre-2026x'])->assertOk()
            ->assertCookie('km_member', null, false);
        $this->postJson('/v1/members/login', ['email' => 'ayse@ornek.test', 'password' => 'Yeni-sifre-2026x'])->assertOk();
    }

    public function test_wrong_codes_burn_the_code_and_sends_are_limited(): void
    {
        $res = $this->postJson('/v1/members/register', [
            'name' => 'Mehmet', 'email' => 'mehmet@ornek.test', 'password' => 'Guclu-sifre-2026', 'consent' => true, 'website' => '',
            'started_at' => (int) (microtime(true) * 1000) - 10000, 'locale' => 'en',
        ])->assertOk();
        $this->withUnencryptedCookie('km_member', (string) $res->getCookie('km_member', false)?->getValue());
        $this->putJson('/v1/members/me', ['phone' => '+44 7700 900123'])->assertOk();
        $this->postJson('/v1/members/phone/code')->assertOk();
        $this->assertStringContainsString('verification code', (string) end(self::$sent)['text'], 'üyenin dilinde');
        $code = $this->lastCode();
        $wrong = $code === '123456' ? '654321' : '123456';
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/v1/members/phone/verify', ['code' => $wrong])->assertStatus(422);
        }
        $this->postJson('/v1/members/phone/verify', ['code' => $code])->assertStatus(422);
        $this->assertSame(0, DB::table('member_tokens')->where('purpose', 'phone')->count(), 'beş yanlıştan sonra kod silinir');

        // Saatte üç kod.
        $this->postJson('/v1/members/phone/code')->assertOk();
        $this->postJson('/v1/members/phone/code')->assertOk();
        $this->postJson('/v1/members/phone/code')->assertStatus(429)->assertJsonPath('code', 'km_member_sms_rate');
    }
}
