<?php

namespace Tests\Feature;

use App\Core\Http\UiLanguage;
use App\Core\Mail\SiteMail;
use App\Core\Security\Roles;
use App\Modules\Account\ContactPreferences;
use App\Modules\Auth\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Hesabım › Gizlilik ve İletişim tercihleri (6.0 aşama 3f4b; K59, K60): herkese açık profil, aranabilirlik, alan
 * açıklığı ve değerleri, verimi indir; duyuru iletileri için e-posta ve SMS izni, iletilerin dili.
 */
class AccountPrivacyAndContactTest extends TestCase
{
    public function test_privacy_defaults_and_saving(): void
    {
        $member = $this->as(Roles::MEMBER, 'uye');
        $data = $this->getJson('/v1/me/privacy', $member)->assertOk();
        $data->assertJsonPath('profile', true)->assertJsonPath('searchable', true)
            ->assertJsonPath('visible.about', true)->assertJsonPath('visible.phone', false)->assertJsonPath('has_phone', false)
            ->assertJsonPath('fields.0.name', 'about')->assertJsonPath('values.about', '');

        $this->putJson('/v1/me/privacy', ['profile' => true, 'searchable' => false, 'visible' => ['about' => false, 'phone' => true, 'yok' => true], 'values' => ['about' => 'Merhaba, ben üye.']], $member)->assertOk()
            ->assertJsonPath('searchable', false)->assertJsonPath('visible.about', false)->assertJsonPath('visible.phone', true)
            ->assertJsonPath('values.about', 'Merhaba, ben üye.');
        $user = User::query()->where('username', 'uye')->firstOrFail();
        $this->assertSame(['about' => 'Merhaba, ben üye.'], $user->profile);
        $this->assertArrayNotHasKey('yok', $user->privacy['visible']);
    }

    public function test_moved_members_flat_privacy_is_read_as_field_visibility(): void
    {
        $this->as(Roles::MEMBER, 'uye');
        User::query()->where('username', 'uye')->update(['privacy' => json_encode(['phone' => true, 'about' => false])]);
        $this->getJson('/v1/me/privacy', $this->as(Roles::MEMBER, 'uye'))->assertOk()
            ->assertJsonPath('profile', true)->assertJsonPath('visible.phone', true)->assertJsonPath('visible.about', false);
    }

    public function test_export_carries_account_and_module_data_without_secrets(): void
    {
        $member = $this->as(Roles::MEMBER, 'uye');
        $id = $this->userId('uye');
        DB::table('notifications')->insert(['user_id' => $id, 'type' => 'x', 'title' => 'Merhaba', 'surface' => 'app', 'created_at' => now()]);

        $res = $this->get('/v1/me/export', $member)->assertOk();
        $this->assertStringContainsString('attachment; filename=', (string) $res->headers->get('Content-Disposition'));
        $json = json_decode((string) $res->getContent(), true);
        $this->assertSame('uye', $json['account']['username']);
        $this->assertSame('Merhaba', $json['modules']['notifications'][0]['title']);
        $this->assertArrayHasKey('content', $json['modules']);
        $this->assertArrayHasKey('media', $json['modules']);
        $this->assertStringNotContainsString('password', strtolower(implode(',', array_keys($json['account']))));
        $this->assertStringNotContainsString('token_hash', (string) $res->getContent());
    }

    public function test_contact_preferences_and_message_language(): void
    {
        $member = $this->as(Roles::MEMBER, 'uye');
        $this->getJson('/v1/me/contact', $member)->assertOk()
            ->assertJsonPath('email', true)->assertJsonPath('sms', true)->assertJsonPath('locale', '')
            ->assertJsonPath('languages.0.code', 'tr');

        $this->putJson('/v1/me/contact', ['email' => false, 'locale' => 'xx'], $member)->assertStatus(422);
        $this->putJson('/v1/me/contact', ['email' => false, 'locale' => 'en'], $member)->assertOk()
            ->assertJsonPath('email', false)->assertJsonPath('sms', true)->assertJsonPath('locale', 'en');

        $user = User::query()->where('username', 'uye')->firstOrFail();
        $this->assertFalse(ContactPreferences::allows($user, 'email'));
        $this->assertTrue(ContactPreferences::allows($user, 'sms'));
        // İletilerin dili kişinin seçimi (yönetimin dili Türkçe olsa da).
        $this->assertSame('en', UiLanguage::of($user));
        $this->putJson('/v1/me/contact', ['locale' => ''], $member)->assertOk();
        $this->assertSame('tr', UiLanguage::of($user->refresh()));
    }

    public function test_message_to_people_skips_those_who_opted_out(): void
    {
        Mail::fake();
        $admin = $this->admin();
        $this->as(Roles::MEMBER, 'acik');
        $closed = $this->as(Roles::MEMBER, 'kapali');
        $this->putJson('/v1/me/contact', ['email' => false], $closed)->assertOk();

        $res = $this->postJson('/v1/users/mail', ['ids' => [$this->userId('acik'), $this->userId('kapali')], 'subject' => 'Duyuru', 'message' => 'Merhaba'], $admin)->assertOk();
        $res->assertJsonPath('sent', 1)->assertJsonPath('skipped.0.reason', 'İletişim izni yok');
        // Kalan tek kişiye hemen gider; izni kapalı kişiye gitmez.
        Mail::assertSent(SiteMail::class, fn (SiteMail $mail) => $mail->hasTo('acik@kodmob.test'));
        Mail::assertNotSent(SiteMail::class, fn (SiteMail $mail) => $mail->hasTo('kapali@kodmob.test'));
    }
}
