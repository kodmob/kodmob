<?php

namespace Tests\Feature;

use App\Core\Content\Languages;
use App\Core\Mail\SiteMail;
use App\Core\Security\Roles;
use App\Modules\Account\AppPageGates;
use App\Modules\Account\AppUrl;
use App\Modules\Auth\Models\User;
use App\Modules\Media\MediaUsage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Kişinin kendi hesabı (6.0 aşama 3f3a; K18, K54, K55): hesabın uçları herkese (Üye de), yönetimin açılış verisi
 * (`GET /me`) yalnızca yönetime girebilene. E-posta yeni adres doğrulanınca değişir; fotoğraf Medya'da kişinin.
 */
class AccountProfileTest extends TestCase
{
    private const PASSWORD = 'gizli-sifre-123';

    private function png(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'km').'.png';
        $image = imagecreatetruecolor(60, 60);
        imagefill($image, 0, 0, imagecolorallocate($image, 30, 90, 200));
        imagepng($image, $path);

        return new UploadedFile($path, 'ben.png', 'image/png', null, true);
    }

    /** Gönderilen son kod (alıcıya göre). */
    private function codeSentTo(string $email): string
    {
        $code = '';
        Mail::assertSent(SiteMail::class, function (SiteMail $mail) use ($email, &$code) {
            if ($mail->hasTo($email) && preg_match('/\b(\d{6})\b/', implode(' ', $mail->lines), $m)) {
                $code = $m[1];
            }

            return $code !== '';
        });

        return $code;
    }

    public function test_app_urls_match_the_frontend_table(): void
    {
        // kodmob-frontend/tests/app-routes.test.mjs ile aynı adresler.
        $this->assertSame('/app/hesabim/giris-yontemleri', AppUrl::to('accountSignIn'));
        $this->assertSame('/app/hesabim/profil', AppUrl::to('accountProfile', 'tr'));
        $this->assertSame('/app/bildirimler', AppUrl::to('notifications'));
        $this->assertSame('/app/', AppUrl::to('yok'));
        $this->assertStringEndsWith('/hesabim/giris-yontemleri', AppUrl::absolute('accountSignIn'));
    }

    public function test_package_gate_hides_app_page_per_person(): void
    {
        $member = $this->as(Roles::MEMBER, 'uye');
        AppPageGates::define('nobet-oda', static fn (User $user) => $user->username === 'yonetici');
        AppPageGates::define('bozuk', static fn () => throw new \RuntimeException('koşul bozuk'));

        $this->getJson('/v1/auth/me', $member)->assertOk()
            ->assertJsonPath('app_pages.nobet-oda', false)->assertJsonPath('app_pages.bozuk', false);
    }

    public function test_member_uses_own_account_endpoints_but_not_the_management_bootstrap(): void
    {
        $member = $this->as(Roles::MEMBER, 'uye');
        $this->getJson('/v1/me', $member)->assertForbidden();

        $me = $this->getJson('/v1/auth/me', $member)->assertOk();
        $me->assertJsonPath('name', 'Uye')->assertJsonPath('email_pending', null)->assertJsonPath('avatar', null)
            ->assertJsonPath('has_password', true)->assertJsonPath('two_factor.enabled', false)->assertJsonPath('can_manage', false);
        $this->assertIsArray($me->json('capability_groups'));
        // App'in içerik görünümleri (4b, K75): dil kaydı, SEO durumu ve çevirici yönetimin /me'siyle aynı biçimde.
        $this->assertSame(Languages::forPanel(), $me->json('languages'));
        $this->assertContains('tr', array_column($me->json('languages'), 'code'));
        $this->assertArrayHasKey('live', $me->json('languages.0'));
        $this->assertIsBool($me->json('seo.enabled'));
        $this->assertIsBool($me->json('translator'));
        $this->assertSame($me->json('languages'), $this->getJson('/v1/me', $this->admin())->json('languages'));

        $this->putJson('/v1/me', ['display_name' => 'A'], $member)->assertStatus(422)->assertJsonPath('details.fields.display_name', 'Ad en az 2 karakter olmalı.');
        $this->putJson('/v1/me', ['display_name' => 'Ayşe Üye'], $member)->assertOk()->assertJsonPath('name', 'Ayşe Üye');

        $this->getJson('/v1/me/sessions', $member)->assertOk();
        $this->getJson('/v1/me/passkeys', $member)->assertOk();
        $this->postJson('/v1/me/two-factor/setup', ['password' => self::PASSWORD], $member)->assertOk()->assertJsonStructure(['secret', 'otpauth_url']);
        $this->putJson('/v1/me/password', ['current_password' => self::PASSWORD, 'password' => 'Mavi-Deniz-Kiyisi-2026', 'password_confirmation' => 'Mavi-Deniz-Kiyisi-2026'], $member)->assertOk();

        // İşlem Geçmişi yönetimin kaydıdır: Üye'nin kendi hesabındaki işlemleri yazılmaz.
        $this->assertSame(0, DB::table('events')->where('user_id', $this->userId('uye'))->count());
    }

    public function test_managers_changes_are_in_history_and_bootstrap_carries_the_photo(): void
    {
        $admin = $this->admin();
        $this->putJson('/v1/me', ['display_name' => 'Yeni Ad'], $admin)->assertOk();
        $this->assertSame(1, DB::table('events')->where('event_type', 'profile.updated')->where('user_id', $this->userId('yonetici'))->count());

        $boot = $this->getJson('/v1/me', $admin)->assertOk();
        $this->assertArrayHasKey('avatar', $boot->json());
        $this->assertArrayNotHasKey('avatar_url', $boot->json(), 'Gravatar kalktı');
        $this->assertArrayNotHasKey('capability_groups', $boot->json(), 'Yetkilerim app\'te (K55)');
    }

    public function test_email_changes_only_after_the_new_address_is_confirmed(): void
    {
        Mail::fake();
        $member = $this->as(Roles::MEMBER, 'uye');
        $this->as('editor', 'baskasi');

        $this->putJson('/v1/me', ['email' => 'baskasi@kodmob.test'], $member)->assertStatus(422)->assertJsonPath('details.fields.email', 'Bu e-posta başka bir kullanıcıda kayıtlı.');
        $this->putJson('/v1/me', ['email' => 'yanlis'], $member)->assertStatus(422);

        $this->putJson('/v1/me', ['display_name' => 'Uye', 'email' => 'Yeni@Ornek.test'], $member)->assertOk()
            ->assertJsonPath('email', 'uye@kodmob.test')->assertJsonPath('email_pending', 'yeni@ornek.test');
        $code = $this->codeSentTo('yeni@ornek.test');
        $this->assertNotSame('', $code);

        // Kod girilene dek eski adres geçerli: onunla girilir; formun bugünkü adresi göndermesi bekleyeni bozmaz.
        $this->postJson('/v1/auth/token', ['username' => 'uye@kodmob.test', 'password' => self::PASSWORD])->assertOk();
        $this->putJson('/v1/me', ['display_name' => 'Uye', 'email' => 'uye@kodmob.test'], $member)->assertOk()->assertJsonPath('email_pending', 'yeni@ornek.test');

        $wrong = $code === '000000' ? '111111' : '000000';
        $this->postJson('/v1/me/email/confirm', ['code' => $wrong], $member)->assertStatus(422)->assertJsonPath('details.fields.code', 'Kod hatalı ya da süresi dolmuş. Yeni kod isteyin.');
        $this->postJson('/v1/me/email/confirm', ['code' => $code], $member)->assertOk()
            ->assertJsonPath('email', 'yeni@ornek.test')->assertJsonPath('email_verified', true)->assertJsonPath('email_pending', null);

        // Eski adrese bilgi gider; kod bir kez geçer.
        Mail::assertSent(SiteMail::class, fn (SiteMail $mail) => $mail->hasTo('uye@kodmob.test') && $mail->subjectLine === 'E-posta adresiniz değişti');
        $this->postJson('/v1/me/email/confirm', ['code' => $code], $member)->assertStatus(422);
        $this->postJson('/v1/me/email/resend', [], $member)->assertStatus(422);
    }

    public function test_pending_email_change_can_be_cancelled_and_falls_after_wrong_tries(): void
    {
        Mail::fake();
        $member = $this->as(Roles::MEMBER, 'uye');
        $this->putJson('/v1/me', ['email' => 'yeni@ornek.test'], $member)->assertOk();
        $code = $this->codeSentTo('yeni@ornek.test');
        $wrong = $code === '000000' ? '111111' : '000000';
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/v1/me/email/confirm', ['code' => $wrong], $member)->assertStatus(422);
        }
        $this->postJson('/v1/me/email/confirm', ['code' => $code], $member)->assertStatus(422);

        $this->postJson('/v1/me/email/resend', [], $member)->assertOk();
        $this->deleteJson('/v1/me/email', [], $member)->assertOk()->assertJsonPath('email_pending', null)->assertJsonPath('email', 'uye@kodmob.test');
        $this->assertNull(User::query()->where('username', 'uye')->value('pending_email'));
    }

    public function test_photo_is_the_persons_own_media_and_replacing_it_deletes_the_old_one(): void
    {
        $member = $this->as(Roles::MEMBER, 'uye');
        $first = $this->post('/v1/me/avatar', ['file' => $this->png()], $member)->assertOk();
        $this->assertNotNull($first->json('avatar'));
        $firstId = (int) User::query()->where('username', 'uye')->value('avatar_id');
        $row = DB::table('media')->where('id', $firstId)->first();
        $this->assertSame('avatar', $row->origin);
        $this->assertSame($this->userId('uye'), (int) $row->user_id);
        $this->assertTrue(MediaUsage::inUse($firstId), 'Medya\'da kullanılıyor');

        $this->post('/v1/me/avatar', ['file' => $this->png()], $member)->assertOk();
        $this->assertFalse(DB::table('media')->where('id', $firstId)->exists(), 'eski fotoğraf silinir');

        $secondId = (int) User::query()->where('username', 'uye')->value('avatar_id');
        $this->deleteJson('/v1/me/avatar', [], $member)->assertOk()->assertJsonPath('avatar', null);
        $this->assertFalse(DB::table('media')->where('id', $secondId)->exists());

        $text = tempnam(sys_get_temp_dir(), 'km');
        file_put_contents($text, 'görsel değil');
        $this->post('/v1/me/avatar', ['file' => new UploadedFile($text, 'not.png', 'image/png', null, true)], $member)->assertStatus(422);
    }
}
