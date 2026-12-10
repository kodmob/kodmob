<?php

namespace App\Modules\Auth\Http;

use App\Core\Events\Event;
use App\Core\Events\EventBus;
use App\Core\Exceptions\DomainException;
use App\Core\Http\Controller;
use App\Core\Http\Field;
use App\Core\Http\MessageCatalog;
use App\Core\Http\Schema;
use App\Core\Support\Clock;
use App\Core\Support\UserAgent;
use App\Modules\Auth\Services\Handoff;
use App\Modules\Auth\Services\LoginThrottle;
use App\Modules\Auth\Services\PasswordReset;
use App\Modules\Auth\Services\TokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Oturum uçları (ön yüz: kodmob-frontend/src/services/auth.js). Giriş yöntemlerinin uçları (`auth/token`,
 * `auth/passkey`, `auth/two-factor`, `auth/methods`) Üyelik modülünde (Modules\Account\Http\LoginController):
 *
 *   POST /auth/token/refresh   (çerez) → aynı biçim (yenileme jetonu tek kullanımlık)
 *   POST /auth/token/revoke    (Bearer) → çıkış
 *   POST /auth/forgot          { login } → her zaman aynı yanıt + sitenin açık yolları (Auth\Services\PasswordReset)
 *   POST /auth/reset           { method: link|sms|authenticator, token? | login + code, password } → oturum açmaz
 *
 * Yenileme jetonu yanıt gövdesinde değil `km_refresh` çerezindedir: HttpOnly (JavaScript
 * okuyamaz; bir XSS uzun ömürlü oturumu çalamaz), SameSite=Strict, yalnızca /api/v1/auth yolunda,
 * HTTPS'te Secure. Erişim jetonu (1 sa) panelde yalnızca bellekte tutulur. Geçiş için yenileme
 * gövdedeki `refresh_token`'ı da kabul eder (eski panel sekmeleri).
 */
final class AuthController extends Controller
{
    public const COOKIE = 'km_refresh';

    public function __construct(private readonly TokenService $tokens, private readonly LoginThrottle $throttle) {}

    /**
     * Projeler arası geçiş (Auth\Services\Handoff): ana projenin verdiği tek kullanımlık anahtarla, bu projedeki
     * aynı e-postalı yöneticinin oturumu açılır. Anahtar geçersizse 403 (panel giriş ekranını gösterir).
     */
    public function handoff(Request $request): JsonResponse
    {
        ['user' => $user, 'from' => $from] = Handoff::redeem((string) ($this->input($request)['token'] ?? ''));
        $user->last_login_at = Clock::now();
        $user->save();
        $response = $this->tokens->response($user, $request);
        (new EventBus)->publish(new Event('auth.handoff', 'user', (int) $user->id, ['from' => $from, 'device' => UserAgent::describe((string) $request->userAgent())], [], (int) $user->id, null, null, (string) $user->display_name));

        return $this->withSession($response, $request);
    }

    public static function forgotSchema(): Schema
    {
        return Schema::object([
            'login' => Field::string('Kullanıcı adınızı ya da e-postanızı yazın.')->max(190)->describe('Kullanıcı adı ya da e-posta.'),
        ]);
    }

    public static function resetSchema(): Schema
    {
        return Schema::object([
            'method' => Field::enum(static fn () => ['link', 'sms', 'authenticator'], 'Yöntemi seçin.')->describe('link: e-postadaki bağlantı; sms: SMS kodu; authenticator: doğrulayıcı uygulamanın kodu ya da yedek kod.'),
            'token' => Field::string()->optional()->max(100)->describe('E-postadaki bağlantının anahtarı (link).'),
            'login' => Field::string()->optional()->max(190)->describe('Kullanıcı adı ya da e-posta (sms, authenticator).'),
            'code' => Field::string()->optional()->max(20)->describe('SMS kodu, doğrulayıcı kodu ya da yedek kod.'),
            'password' => Field::string('Yeni şifrenizi yazın.')->max(200)->describe('Yeni şifre (panelin şifre kurallarıyla).'),
        ]);
    }

    /** Şifremi unuttum: kayıtlıysa e-posta bağlantısı / SMS kodu gider; yanıt kişiden bağımsız. */
    public function forgot(Request $request): JsonResponse
    {
        $body = self::forgotSchema()->validate($this->input($request));
        PasswordReset::request((string) $body['login'], $request);

        return $this->noStore(['ok' => true, 'message' => MessageCatalog::text('Hesap kayıtlıysa e-postanıza bağlantı, telefonunuz kayıtlıysa SMS ile kod gönderildi.')] + PasswordReset::channels());
    }

    /** Yeni şifre (oturum açmaz; kişi yeni şifresiyle girer). */
    public function reset(Request $request): JsonResponse
    {
        $body = self::resetSchema()->validate($this->input($request));
        $password = (string) $body['password'];
        $user = match ($body['method']) {
            'link' => PasswordReset::withLink((string) ($body['token'] ?? ''), $password, $request),
            'sms' => PasswordReset::withSms((string) ($body['login'] ?? ''), (string) ($body['code'] ?? ''), $password, $request),
            default => PasswordReset::withAuthenticator((string) ($body['login'] ?? ''), (string) ($body['code'] ?? ''), $password, $request, $this->throttle),
        };

        return $this->noStore(['ok' => true, 'username' => (string) $user->username, 'message' => MessageCatalog::text('Şifreniz yenilendi. Yeni şifrenizle giriş yapın.')]);
    }

    public function refresh(Request $request): JsonResponse
    {
        $refresh = (string) ($request->cookie(self::COOKIE) ?: ($this->input($request)['refresh_token'] ?? ''));
        if ($refresh === '') {
            throw new DomainException('km_session_expired', 'Oturum bulunamadı.', 401);
        }

        return $this->withSession($this->tokens->rotate($refresh, $request), $request);
    }

    public function revoke(Request $request): JsonResponse
    {
        $this->tokens->revoke((array) $request->attributes->get('jwt', []));
        $user = $request->user();
        // İşlem Geçmişi yönetimin kaydı: yalnızca yönetime girebilenin çıkışı (girişle aynı kural, Account\LoginChain).
        if ($user->canAccessPanel()) {
            (new EventBus)->publish(new Event('auth.logout', 'user', (int) $user->id, ['device' => UserAgent::describe((string) $request->userAgent())], [], (int) $user->id, null, null, (string) $user->display_name));
        }

        return $this->noStore(['code' => 'jwt_auth_revoked', 'message' => MessageCatalog::text('Oturum kapatıldı.')])->withCookie(self::cookie('', $request, true));
    }

    /** Yanıt: yenileme jetonu gövdeden çıkar, HttpOnly çereze yazılır. */
    private function withSession(array $data, Request $request): JsonResponse
    {
        $refresh = (string) ($data['refresh_token'] ?? '');
        unset($data['refresh_token']);

        return $this->noStore($data)->withCookie(self::cookie($refresh, $request));
    }

    public static function cookie(string $value, Request $request, bool $forget = false): Cookie
    {
        $expires = $forget ? 1 : Carbon::now()->addDays(max(1, (int) config('jwt.refresh_ttl_days', 30)));

        return new Cookie(self::COOKIE, $value, $expires, '/api/v1/auth', null, $request->isSecure(), true, false, Cookie::SAMESITE_STRICT);
    }
}
