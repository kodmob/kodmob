<?php

namespace Tests\Feature;

use App\Core\Mail\SiteMail;
use App\Core\Security\Roles;
use App\Core\Settings\SettingsService;
use App\Core\Support\SiteManifest;
use App\Modules\Account\Registration;
use App\Modules\Auth\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Sitenin giriş sayfaları (6.0 aşama 3e; kodmob-frontend src/auth): e-postalardaki bağlantılar bu sayfalara, kişinin
 * dilinde gider; giriş sayfası yöntemleri ve kayıt ayarını sorar.
 */
class AccountPagesTest extends TestCase
{
    /** Ortak test sitesinin kopyası, giriş sayfalarının rotalarıyla (derlemenin yazdığı gibi: vite/framework-routes.js). */
    private function siteWithAuthPages(): void
    {
        $site = $this->storage.'/site-auth';
        File::copyDirectory(base_path('tests/fixtures/site'), $site);
        $manifest = json_decode((string) file_get_contents($site.'/km-manifest.json'), true);
        $pages = [
            'authLogin' => ['/giris/', '/en/login/'], 'authReset' => ['/sifre-yenile/', '/en/reset-password/'],
            'authVerify' => ['/e-posta-dogrula/', '/en/verify-email/'],
        ];
        foreach ($pages as $name => [$tr, $en]) {
            foreach (['tr' => $tr, 'en' => $en] as $locale => $path) {
                $manifest['routes'][] = ['name' => $name, 'locale' => $locale, 'path' => $path, 'shell' => 'tr/index.html', 'needs' => [], 'sitemap' => false];
            }
        }
        file_put_contents($site.'/km-manifest.json', json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        config(['kodmob.site_root' => $site]);
        SiteManifest::forget();
    }

    private function person(string $username, array $extra = []): User
    {
        return User::query()->create($extra + [
            'username' => $username, 'email' => $username.'@kodmob.test', 'display_name' => ucfirst($username), 'password' => 'gizli-sifre-123',
            'role' => Roles::MEMBER, 'status' => User::ACTIVE, 'email_verified_at' => now(),
        ]);
    }

    private function resetLink(): string
    {
        $url = '';
        Mail::assertSent(SiteMail::class, function (SiteMail $mail) use (&$url) {
            $url = (string) ($mail->action['url'] ?? '');

            // Konu kişinin dilinde (users.locale; K60).
            return in_array($mail->subjectLine, ['Şifrenizi yenileyin', 'Reset your password'], true);
        });

        return $url;
    }

    public function test_methods_tell_the_page_about_registration(): void
    {
        $this->getJson('/v1/auth/methods')->assertOk()->assertJsonPath('registration', Registration::CLOSED)->assertJsonPath('password_min', 10);
        SettingsService::instance()->set(Registration::SETTING, Registration::APPROVAL);
        $this->getJson('/v1/auth/methods')->assertOk()->assertJsonPath('registration', Registration::APPROVAL);
    }

    public function test_page_address_comes_from_the_build(): void
    {
        $this->siteWithAuthPages();
        $this->assertSame('/sifre-yenile/', SiteManifest::page('authReset'));
        $this->assertSame('/en/reset-password/', SiteManifest::page('authReset', 'en'));
        $this->assertSame('/sifre-yenile/', SiteManifest::page('authReset', 'de'), 'derlenmemiş dil: varsayılan dil');
        $this->assertSame('', SiteManifest::page('yok'));
    }

    public function test_reset_link_opens_the_site_page_in_the_persons_language(): void
    {
        Mail::fake();
        $this->siteWithAuthPages();
        $this->person('ayse');
        $this->person('john', ['locale' => 'en']);

        $this->postJson('/v1/auth/forgot', ['login' => 'ayse'])->assertOk();
        $this->assertMatchesRegularExpression('#/sifre-yenile/\?token=[A-Za-z0-9_-]+$#', $this->resetLink());
        Mail::fake();
        $this->postJson('/v1/auth/forgot', ['login' => 'john'])->assertOk();
        $url = $this->resetLink();
        $this->assertMatchesRegularExpression('#/en/reset-password/\?token=[A-Za-z0-9_-]+$#', $url);

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->postJson('/v1/auth/reset', ['method' => 'link', 'token' => $query['token'], 'password' => 'yeni-guclu-sifre-42'])->assertOk();
        $this->postJson('/v1/auth/token', ['username' => 'john', 'password' => 'yeni-guclu-sifre-42'])->assertOk();
    }

    public function test_reset_link_falls_back_to_management_without_the_pages(): void
    {
        Mail::fake();
        $this->person('ayse');
        $this->postJson('/v1/auth/forgot', ['login' => 'ayse'])->assertOk();
        $this->assertMatchesRegularExpression('#\?sifirla=[A-Za-z0-9_-]+$#', $this->resetLink());
    }

    public function test_verification_link_returns_to_the_verify_page(): void
    {
        Mail::fake();
        $this->siteWithAuthPages();
        SettingsService::instance()->set(Registration::SETTING, Registration::OPEN);
        $this->postJson('/v1/auth/register', [
            'name' => 'John Smith', 'email' => 'john@ornek.test', 'password' => 'guclu-sifre-2026', 'consent' => true, 'locale' => 'en',
        ])->assertCreated();
        $token = '';
        Mail::assertSent(SiteMail::class, function (SiteMail $mail) use (&$token) {
            return (bool) preg_match('/[?&]token=([A-Za-z0-9_-]+)/', (string) ($mail->action['url'] ?? ''), $m) && ($token = $m[1]) !== '';
        });

        $this->get('/v1/auth/verify?token='.$token)->assertRedirectContains('/en/verify-email/?done=1');
        $this->get('/v1/auth/verify?token='.$token)->assertRedirectContains('/e-posta-dogrula/?done=0');
    }
}
