<?php

namespace Tests\Feature;

use App\Core\Security\Roles;
use App\Core\Sms\SmsGateway;
use App\Core\Sms\SmsProvider;
use App\Core\Sms\SmsProviders;
use App\Core\Sms\SmsSettings;
use App\Modules\Auth\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Hesabım › telefon ve hesabı silme (6.0 aşama 3f4a; K57, K58). Telefon SMS varsa kodla doğrulanınca değişir, yoksa
 * doğrudan ve doğrulanmamış; doğrulanmış numara tekil ve giriş kimliği. Hesabını yalnızca yönetime giremeyen kişi
 * siler; kişiye bağlı her şey gider.
 */
class AccountPhoneAndDeleteTest extends TestCase
{
    private const PASSWORD = 'gizli-sifre-123';

    private const ENV = 'blog,briefs,sms';

    /** @var list<array{numbers:list<string>,text:string}> */
    public static array $sent = [];

    protected function setUp(): void
    {
        putenv('KODMOB_MODULES='.self::ENV);
        $_ENV['KODMOB_MODULES'] = $_SERVER['KODMOB_MODULES'] = self::ENV;
        parent::setUp();
        Mail::fake();
        self::$sent = [];
    }

    protected function tearDown(): void
    {
        SmsProviders::reset();
        parent::tearDown();
        putenv('KODMOB_MODULES');
        unset($_ENV['KODMOB_MODULES'], $_SERVER['KODMOB_MODULES']);
    }

    /** SMS'i yakalayan sağlayıcı (sitede SMS ile doğrulama açık). */
    private function sms(): void
    {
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
                        AccountPhoneAndDeleteTest::$sent[] = ['numbers' => $numbers, 'text' => $text];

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

    private function smsCode(): string
    {
        preg_match('/(\d{6})/', (string) (end(self::$sent)['text'] ?? ''), $m);

        return $m[1] ?? '';
    }

    public function test_without_sms_the_number_is_saved_unverified_and_does_not_sign_in(): void
    {
        $member = $this->as(Roles::MEMBER, 'uye');
        $this->getJson('/v1/auth/me', $member)->assertOk()->assertJsonPath('sms', false)->assertJsonPath('can_delete', true);

        $this->putJson('/v1/me/phone', ['phone' => 'yanlis'], $member)->assertStatus(422)->assertJsonPath('details.fields.phone', 'Telefonu ülke koduyla yazın, ör. +90 532 000 00 00.');
        $this->putJson('/v1/me/phone', ['phone' => '0532 111 22 33'], $member)->assertOk()
            ->assertJsonPath('phone', '+905321112233')->assertJsonPath('phone_verified', false)->assertJsonPath('phone_pending', null);
        // Doğrulanmamış numarayla girilmez.
        $this->postJson('/v1/auth/token', ['username' => '+905321112233', 'password' => self::PASSWORD])->assertStatus(403);

        $this->putJson('/v1/me/phone', ['phone' => ''], $member)->assertOk()->assertJsonPath('phone', '');
    }

    public function test_with_sms_the_new_number_changes_only_after_the_code(): void
    {
        $this->sms();
        $member = $this->as(Roles::MEMBER, 'uye');
        $this->getJson('/v1/auth/me', $member)->assertOk()->assertJsonPath('sms', true);

        $this->putJson('/v1/me/phone', ['phone' => '+90 532 111 22 33'], $member)->assertOk()
            ->assertJsonPath('phone', '')->assertJsonPath('phone_pending', '+905321112233');
        $this->assertStringEndsWith('5321112233', (string) end(self::$sent)['numbers'][0]);
        $code = $this->smsCode();
        $this->assertNotSame('', $code);

        $wrong = $code === '000000' ? '111111' : '000000';
        $this->postJson('/v1/me/phone/confirm', ['code' => $wrong], $member)->assertStatus(422)->assertJsonPath('details.fields.code', 'Kod hatalı ya da süresi dolmuş. Yeni kod isteyin.');
        $this->postJson('/v1/me/phone/confirm', ['code' => $code], $member)->assertOk()
            ->assertJsonPath('phone', '+905321112233')->assertJsonPath('phone_verified', true)->assertJsonPath('phone_pending', null);

        // Doğrulanmış numara giriş kimliği; kod bir kez geçer.
        $this->postJson('/v1/auth/token', ['username' => '0532 111 22 33', 'password' => self::PASSWORD])->assertOk();
        $this->postJson('/v1/me/phone/confirm', ['code' => $code], $member)->assertStatus(422);
        $this->postJson('/v1/me/phone/resend', [], $member)->assertStatus(422);
    }

    public function test_verified_number_is_unique_and_pending_change_can_be_cancelled(): void
    {
        $this->sms();
        $this->as('editor', 'baskasi');
        User::query()->where('username', 'baskasi')->update(['phone' => '+905321112233', 'phone_verified_at' => now()]);
        $member = $this->as(Roles::MEMBER, 'uye');

        $this->putJson('/v1/me/phone', ['phone' => '+905321112233'], $member)->assertStatus(422)->assertJsonPath('details.fields.phone', 'Bu telefon başka bir hesapta kayıtlı.');

        $this->putJson('/v1/me/phone', ['phone' => '+905329998877'], $member)->assertOk()->assertJsonPath('phone_pending', '+905329998877');
        $this->postJson('/v1/me/phone/resend', [], $member)->assertOk();
        $this->assertCount(2, self::$sent);
        $this->deleteJson('/v1/me/phone/pending', [], $member)->assertOk()->assertJsonPath('phone_pending', null)->assertJsonPath('phone', '');
        $this->assertSame(0, DB::table('user_tokens')->where('purpose', 'phone')->count());
    }

    public function test_the_only_sign_in_number_cannot_be_dropped(): void
    {
        $this->as(Roles::MEMBER, 'uye');
        User::query()->where('username', 'uye')->update(['email' => null, 'phone' => '+905321112233', 'phone_verified_at' => now()]);
        $member = $this->as(Roles::MEMBER, 'uye');

        $this->putJson('/v1/me/phone', ['phone' => ''], $member)->assertStatus(422)->assertJsonPath('details.fields.phone', 'Telefon numarası giriş kimliğiniz: önce e-posta ekleyin ya da yeni numarayı SMS ile doğrulayın.');
        $this->putJson('/v1/me/phone', ['phone' => '+905329998877'], $member)->assertStatus(422);
    }

    public function test_manager_changing_a_number_drops_its_verification(): void
    {
        $admin = $this->admin();
        $this->as(Roles::MEMBER, 'uye');
        $id = $this->userId('uye');
        User::query()->where('id', $id)->update(['phone' => '+905321112233', 'phone_verified_at' => now()]);

        $this->putJson('/v1/users/'.$id, ['phone' => '+905329998877'], $admin)->assertOk();
        $this->assertNull(User::query()->find($id)->phone_verified_at, 'yazılan yeni numara doğrulanmış sayılmaz');
    }

    public function test_member_deletes_own_account_and_everything_tied_to_it(): void
    {
        $member = $this->as(Roles::MEMBER, 'uye');
        $id = $this->userId('uye');
        DB::table('notifications')->insert(['user_id' => $id, 'type' => 'x', 'title' => 'Merhaba', 'message' => '', 'surface' => 'app', 'created_at' => now()]);
        DB::table('push_subscriptions')->insert(['owner_type' => 'user', 'owner_id' => $id, 'endpoint' => 'https://fcm.googleapis.com/x', 'endpoint_hash' => hash('sha256', 'x'), 'p256dh' => 'p', 'auth' => 'a', 'created_at' => now()]);
        DB::table('user_identities')->insert(['user_id' => $id, 'method' => 'google', 'subject' => 'g-1', 'created_at' => now()]);
        $media = DB::table('media')->insertGetId(['path' => '', 'file' => 'yok.jpg', 'mime' => 'image/jpeg', 'sizes' => '[]', 'alts' => '{}', 'origin' => 'upload', 'user_id' => $id, 'created_at' => now()->subHour()]);

        $this->deleteJson('/v1/me', ['password' => 'yanlis', 'confirm' => 'evet'], $member)->assertStatus(422)
            ->assertJsonPath('details.fields.password', 'Şifre hatalı.')->assertJsonPath('details.fields.confirm', 'Onaylamak için SİL yazın.');
        $this->assertTrue(User::query()->whereKey($id)->exists());

        $this->deleteJson('/v1/me', ['password' => self::PASSWORD, 'confirm' => 'sil'], $member)->assertOk()->assertJsonPath('deleted', true);
        $this->assertFalse(User::query()->whereKey($id)->exists());
        $this->assertSame(0, DB::table('notifications')->where('user_id', $id)->count());
        $this->assertSame(0, DB::table('push_subscriptions')->where('owner_id', $id)->count());
        $this->assertSame(0, DB::table('user_identities')->where('user_id', $id)->count());
        $this->assertSame(0, DB::table('refresh_tokens')->where('user_id', $id)->count());
        $this->assertFalse(DB::table('media')->where('id', $media)->exists(), 'kullanılmayan yükleme silinir');

        // Oturum düşer: hesap yok.
        $this->getJson('/v1/auth/me', $member)->assertStatus(401);
    }

    public function test_manager_cannot_delete_own_account_from_the_app(): void
    {
        $admin = $this->admin();
        $this->getJson('/v1/auth/me', $admin)->assertOk()->assertJsonPath('can_delete', false);
        $this->deleteJson('/v1/me', ['password' => self::PASSWORD, 'confirm' => 'SİL'], $admin)->assertStatus(409)->assertJsonPath('code', 'km_account_manager_delete');
    }
}
