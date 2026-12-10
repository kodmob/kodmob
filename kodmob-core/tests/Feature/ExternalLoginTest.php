<?php

namespace Tests\Feature;

use App\Core\Hooks\ProvidesLoginMethods;
use App\Core\Module;
use App\Core\Security\LoginMethod;
use App\Core\Security\Roles;
use App\Core\Settings\SettingsService;
use App\Core\Support\Clock;
use App\Modules\Account\ExternalLogin;
use App\Modules\Account\Registration;
use App\Modules\Auth\Models\User;
use App\Modules\Auth\Services\TwoFactor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Dış hesapla giriş (6.0 aşama 3g1, K61; Account\ExternalLogin): paketsiz, sahte bir yönlendirmeli yöntemle ("demo").
 * Durum çerezle eşleşir; kimlik bağlı hesapla, doğrulanmış e-postayla ya da yeni Üye olarak bulunur; giriş sayfası
 * tek kullanımlık anahtarı zincire verir (iki adımlı doğrulama dahil); bağlama ve kaldırma Hesabım'dan.
 */
class ExternalLoginTest extends TestCase
{
    /** Sağlayıcının kodu verdiği kimlik (sahte dönüş ucu buradan okur). */
    public static array $identity = [];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['project.modules' => [DemoLoginModule::class]]);
        self::$identity = [];
        Route::get('/v1/auth/demo', fn (Request $r) => ExternalLogin::start($r, 'demo', true, static fn (string $state) => 'https://idp.test/authorize?state='.$state));
        Route::get('/v1/auth/demo/callback', fn (Request $r) => ExternalLogin::callback($r, 'demo', (string) $r->query('state'), (string) $r->query('code'),
            static fn (string $code) => $code === 'iyi' ? self::$identity : throw new \RuntimeException('kod geçersiz')));
    }

    /** Sağlayıcıya gidiş ve dönüş: dönüşün adresi. */
    private function roundTrip(string $query = '', string $code = 'iyi'): string
    {
        $start = $this->get('/v1/auth/demo?locale=tr'.$query)->assertRedirect();
        $this->assertStringStartsWith('https://idp.test/authorize?state=', (string) $start->headers->get('Location'));
        $cookie = $start->getCookie(ExternalLogin::COOKIE, false);
        $this->assertNotNull($cookie);
        $this->assertSame('lax', strtolower((string) $cookie->getSameSite()));
        $state = (string) $cookie->getValue();
        $this->withUnencryptedCookie(ExternalLogin::COOKIE, $state);

        return (string) $this->get('/v1/auth/demo/callback?state='.$state.'&code='.$code)->assertRedirect()->headers->get('Location');
    }

    private function token(string $location): string
    {
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        return (string) ($query['ext'] ?? '');
    }

    private function finish(string $location): TestResponse
    {
        return $this->postJson('/v1/auth/external', ['token' => $this->token($location)]);
    }

    public function test_new_member_signs_up_when_registration_is_open(): void
    {
        // Kayıt kapalıyken hesap açılmaz.
        self::$identity = ['sub' => 'd-1', 'email' => 'Zeynep@Ornek.test', 'name' => 'Zeynep Kaya'];
        $this->assertStringContainsString('ext_error=closed', $this->roundTrip());
        $this->assertSame(0, DB::table('user_identities')->count());

        SettingsService::instance()->set(Registration::SETTING, Registration::OPEN);
        $location = $this->roundTrip('&next=%2Fblog%2F');
        $this->assertStringContainsString('next=%2Fblog%2F', $location);
        $res = $this->finish($location)->assertOk()->assertJsonPath('method', 'demo')->assertJsonPath('next', 'app')->assertJsonPath('can_manage', false);
        $this->assertNotEmpty($res->json('token'));
        $user = User::query()->where('email', 'zeynep@ornek.test')->firstOrFail();
        $this->assertSame([Roles::MEMBER, 'Zeynep Kaya', ''], [(string) $user->role, (string) $user->display_name, (string) $user->getAuthPassword()]);
        $this->assertNotNull($user->email_verified_at, 'sağlayıcı e-postayı doğruladı');
        $this->assertNotNull($user->consent_at);

        // Anahtar tek kullanımlık; ikinci girişte aynı kişi (bağlı kimlikle).
        $this->finish($location)->assertStatus(403)->assertJsonPath('code', 'km_external_expired');
        self::$identity = ['sub' => 'd-1', 'email' => 'yeni@ornek.test', 'name' => 'Z'];
        $this->finish($this->roundTrip())->assertOk();
        $this->assertSame(1, User::query()->count());
        $this->assertSame('yeni@ornek.test', DB::table('user_identities')->value('email'));
    }

    public function test_state_must_match_and_bad_code_fails(): void
    {
        SettingsService::instance()->set(Registration::SETTING, Registration::OPEN);
        $start = $this->get('/v1/auth/demo?locale=tr')->assertRedirect();
        $state = (string) $start->getCookie(ExternalLogin::COOKIE, false)->getValue();
        $this->withUnencryptedCookie(ExternalLogin::COOKIE, 'baska');
        $this->get('/v1/auth/demo/callback?state='.$state.'&code=iyi')->assertRedirectContains('ext_error=failed');
        $this->assertStringContainsString('ext_error=failed', $this->roundTrip('', 'kotu'));
        $this->assertSame(0, User::query()->count());
    }

    public function test_verified_email_links_and_unverified_email_is_refused(): void
    {
        $this->as(Roles::MEMBER, 'ayse');
        $ayse = User::query()->where('username', 'ayse')->firstOrFail();
        $ayse->email_verified_at = Clock::now();
        $ayse->save();
        self::$identity = ['sub' => 'd-2', 'email' => 'ayse@kodmob.test', 'name' => 'Ayşe'];
        $this->finish($this->roundTrip())->assertOk();
        $this->assertSame((int) $ayse->id, (int) DB::table('user_identities')->where('subject', 'd-2')->value('user_id'));

        // Doğrulanmamış e-postalı hesapla birleşmez (G4): kişiye şifre yenileme söylenir.
        $this->as(Roles::MEMBER, 'ali');
        User::query()->where('username', 'ali')->update(['email_verified_at' => null]);
        self::$identity = ['sub' => 'd-3', 'email' => 'ali@kodmob.test', 'name' => 'Ali'];
        $this->assertStringContainsString('ext_error=email', $this->roundTrip());
        $this->assertFalse(DB::table('user_identities')->where('subject', 'd-3')->exists());
    }

    public function test_two_factor_and_pending_accounts_go_through_the_chain(): void
    {
        $this->as(Roles::MEMBER, 'ayse');
        $ayse = User::query()->where('username', 'ayse')->firstOrFail();
        $ayse->email_verified_at = Clock::now();
        $ayse->save();
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        $ayse->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now()])->save();
        self::$identity = ['sub' => 'd-4', 'email' => 'ayse@kodmob.test'];
        $ticket = (string) $this->finish($this->roundTrip())->assertOk()->assertJsonPath('code', 'otp_required')->assertJsonMissingPath('token')->json('ticket');
        $this->postJson('/v1/auth/two-factor', ['ticket' => $ticket, 'code' => TwoFactor::code($secret, intdiv(time(), 30))])->assertOk()->assertJsonPath('method', 'demo');

        // Onaylı kayıt: hesap açılır, onay bekler; yönetime bildirim.
        $this->as(User::ADMIN, 'yonetici');
        SettingsService::instance()->set(Registration::SETTING, Registration::APPROVAL);
        self::$identity = ['sub' => 'd-5', 'name' => 'E-postasız Kişi'];
        $this->finish($this->roundTrip())->assertStatus(403)->assertJsonPath('code', 'km_account_pending');
        $pending = User::query()->where('display_name', 'E-postasız Kişi')->firstOrFail();
        $this->assertSame([User::PENDING, null], [(string) $pending->status, $pending->email]);
        $this->assertSame(1, DB::table('notifications')->where('type', 'account.pending')->where('user_id', $this->userId('yonetici'))->count());
    }

    public function test_link_and_unlink_from_my_account(): void
    {
        $headers = $this->as(Roles::MEMBER, 'ayse');
        $this->getJson('/v1/me/identities', $headers)->assertOk()
            ->assertJsonPath('accounts.0.key', 'demo')->assertJsonPath('accounts.0.linked', false)->assertJsonPath('accounts.0.available', true);
        $url = (string) $this->postJson('/v1/me/identities/demo', ['locale' => 'tr'], $headers)->assertOk()->json('url');
        $this->assertStringStartsWith('/api/v1/auth/demo?link=', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        // Dönüş Giriş yöntemleri'ne; hesap yeni kişi açmaz.
        self::$identity = ['sub' => 'd-6', 'email' => 'ayse-gmail@ornek.test'];
        $location = $this->roundTrip('&link='.$query['link']);
        $this->assertMatchesRegularExpression('#/app/hesabim/giris-yontemleri\?linked=demo$#', $location);
        $this->assertSame(1, User::query()->count());
        $this->getJson('/v1/me/identities', $headers)->assertJsonPath('accounts.0.linked', true)->assertJsonPath('accounts.0.email', 'ayse-gmail@ornek.test');
        // Bağlama anahtarı tek kullanımlık.
        $this->get('/v1/auth/demo?locale=tr&link='.$query['link'])->assertRedirectContains('link_error=expired');

        // Başkasının hesabı bağlanamaz.
        $ali = $this->as(Roles::MEMBER, 'ali');
        $url = (string) $this->postJson('/v1/me/identities/demo', [], $ali)->json('url');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertStringContainsString('link_error=elsewhere', $this->roundTrip('&link='.$query['link']));

        // Kaldırma: şifresi olan kaldırır; tek giriş yolu buysa olmaz.
        $this->deleteJson('/v1/me/identities/demo', [], $headers)->assertOk()->assertJsonPath('accounts.0.linked', false);
        $this->deleteJson('/v1/me/identities/demo', [], $headers)->assertStatus(404);
        SettingsService::instance()->set(Registration::SETTING, Registration::OPEN);
        self::$identity = ['sub' => 'd-7', 'email' => 'yalniz@ornek.test'];
        $alone = $this->finish($this->roundTrip())->assertOk()->json('token');
        $this->deleteJson('/v1/me/identities/demo', [], ['Authorization' => 'Bearer '.$alone, 'Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('code', 'km_external_last');
        $this->postJson('/v1/me/identities/yok', [], $headers)->assertStatus(404);
    }

    public function test_methods_lists_the_redirect_method_and_erasure_removes_identities(): void
    {
        $this->getJson('/v1/auth/methods')->assertOk()->assertJsonFragment(['key' => 'demo', 'kind' => 'redirect', 'url' => '/api/v1/auth/demo']);
        SettingsService::instance()->set(Registration::SETTING, Registration::OPEN);
        self::$identity = ['sub' => 'd-8', 'email' => 'sil@ornek.test'];
        $token = $this->finish($this->roundTrip())->json('token');
        $this->deleteJson('/v1/me', ['confirm' => 'SİL'], ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'])->assertOk();
        $this->assertSame(0, DB::table('user_identities')->count());
    }
}

/** Testin yönlendirmeli giriş yöntemi (paketlerin yerine). */
class DemoLoginModule extends Module implements ProvidesLoginMethods
{
    public function loginMethods(): array
    {
        return [new LoginMethod('demo', 'Demo ile devam et', 'link', 'redirect', order: 30, url: '/api/v1/auth/demo')];
    }
}
