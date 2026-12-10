<?php

namespace App\Modules\Account\Http;

use App\Core\Http\Controller;
use App\Core\Http\Field;
use App\Core\Http\MessageCatalog;
use App\Core\Http\Schema;
use App\Core\Support\SiteManifest;
use App\Modules\Account\AccountModule;
use App\Modules\Account\AccountView;
use App\Modules\Account\EmailVerification;
use App\Modules\Account\LoginChain;
use App\Modules\Account\Registration;
use App\Modules\Auth\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Kayıt ve hesabın girişle ilgili uçları (6.0, Üyelik):
 *
 *   POST /auth/register        { name, email, password, consent, locale?, website, fill_ms? } açık kayıtta oturum
 *                              (sonraki adım doğrulama), onaylıda 201 { next: approval }; kapalıysa 403
 *   GET  /auth/verify?token=   e-postadaki bağlantı: doğrular ve sitenin doğrulama sayfasına döner (`?done=1|0`)
 *   GET  /auth/me              (oturum) kişinin hesabı (AccountView: app'in Hesabım'ı) ve sonraki adımı
 *   POST /auth/verify          (oturum) { code } e-posta doğrulama kodu
 *   POST /auth/verify/resend   (oturum) kodu ve bağlantıyı yeniden gönderir (saatte 3)
 *
 * Oturumlu uçlar yalnızca jeton ister (rol yetkisi değil): Üye de kendi hesabının girişle ilgili adımlarını yapar.
 */
final class AccountController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $user = Registration::register($this->input($request));
        if ((string) $user->status === User::PENDING) {
            return $this->noStore(['next' => 'approval', 'message' => MessageCatalog::text('Kaydınız alındı. Onaylanınca e-postayla haber verilir.')], 201);
        }

        return LoginChain::finish($user, AccountModule::PASSWORD, $request)->setStatusCode(201);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->noStore(AccountView::of($user));
    }

    public function verify(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if ($user->email_verified_at === null) {
            EmailVerification::withCode($user, (string) self::verifySchema()->validate($this->input($request))['code']);
        }

        return $this->noStore(['ok' => true, 'next' => LoginChain::next($user->refresh())]);
    }

    public function resend(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $sent = EmailVerification::send($user);

        return $this->noStore(['ok' => $sent, 'message' => $sent
            ? MessageCatalog::text('Doğrulama kodu e-postanıza gönderildi.')
            : MessageCatalog::text('Kod gönderilemedi: e-posta zaten doğrulanmış ya da kısa sürede çok istendi. Biraz sonra yeniden deneyin.')]);
    }

    public function verifyLink(Request $request): RedirectResponse
    {
        $user = EmailVerification::withLink((string) $request->query('token', ''));
        $done = $user ? '1' : '0';
        // Sonuç sitenin doğrulama sayfasında, kişinin dilinde (derlemede yoksa ana sayfa).
        $page = SiteManifest::page('authVerify', $user ? ((string) ($user->locale ?? '') ?: null) : null);

        return new RedirectResponse(rtrim((string) config('app.url'), '/').($page !== '' ? $page.'?done='.$done : '/?email-verified='.$done));
    }

    public static function verifySchema(): Schema
    {
        return Schema::object([
            'code' => Field::string('Doğrulama kodunu girin.')->max(20)->describe('E-postadaki 6 haneli kod.'),
        ]);
    }

    public static function registerSchema(): Schema
    {
        return Schema::object([
            'name' => Field::string('Adınızı yazın.')->max(120)->describe('Görünen ad.'),
            'email' => Field::email('Geçerli bir e-posta adresi yazın.')->max(190)->describe('E-posta (giriş ve doğrulama).'),
            'password' => Field::string('Şifrenizi yazın.')->max(200)->describe('Şifre (sitenin şifre kurallarıyla).'),
            'consent' => Field::boolean()->describe('Üyelik ve kişisel veri metninin onayı (zorunlu).'),
            'locale' => Field::string()->optional()->max(10)->describe('Sitenin dili (e-postalar bu dilde).'),
            'website' => Field::string()->optional()->max(200)->describe('Tuzak alan: boş kalmalı (bot).'),
            'fill_ms' => Field::integer()->optional()->describe('Formun doldurulma süresi (ms, istemcinin ölçtüğü); 3 saniyeden kısaysa kayıt reddedilir.'),
        ]);
    }
}
