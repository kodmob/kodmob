<?php

namespace App\Modules\Account;

use App\Core\Events\Event;
use App\Core\Events\EventBus;
use App\Core\Exceptions\DomainException;
use App\Core\Http\MessageCatalog;
use App\Core\Security\OneTimeCode;
use App\Core\Support\Clock;
use App\Core\Support\UserAgent;
use App\Modules\Auth\Http\AuthController;
use App\Modules\Auth\Models\User;
use App\Modules\Auth\Services\LoginThrottle;
use App\Modules\Auth\Services\TokenService;
use App\Modules\Auth\Services\TwoFactor;
use App\Modules\Security\NewDeviceAlert;
use App\Modules\Security\RequireTwoFactor;
use App\Modules\Security\SecurityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Girişten sonraki zincir (6.0 §8, K2 Chain of Responsibility, G3): yöntem kimliği doğruladıktan sonra herkes buradan
 * geçer; zincirden geçmeyen oturum yoktur.
 *
 *   1. hesap durumu: onay bekliyor → 403 `km_account_pending`; pasif → "hatalı" (varlığı sızdırılmaz, güvenlik kaydına)
 *   2. iki adımlı doğrulama: hesapta açıksa ve yöntem ikinci adımın yerini tutmuyorsa kod. Kod gelmediyse yanıt
 *      `otp_required` + `ticket` (5 dk, 5 deneme): şifre formu aynı isteği kodla yineleyebilir, yönlendirmeyle gelen
 *      yöntem (Google…) bileti `POST /auth/two-factor`'a kodla verir
 *   3. oturum (erişim jetonu + yenileme çerezi), yeni cihaz uyarısı, işlem geçmişi
 *   4. sonraki adım `next`: verify (e-posta doğrulanmamış, K49) → two_factor (kural gereği açılmalı) → manage | app
 */
final class LoginChain
{
    public const TICKET_MINUTES = 5;

    private const TICKET_TRIES = 5;

    /**
     * @param  string  $login  giriş kilidinin anahtarı (kişinin yazdığı ad ya da e-posta); boşsa kullanıcı adı
     * @param  bool  $secondDone  ikinci adım bu istekte geçildi (bilet ucu)
     */
    public static function finish(User $user, string $method, Request $request, ?string $code = null, string $login = '', bool $secondDone = false): JsonResponse
    {
        $throttle = app(LoginThrottle::class);
        $login = $login !== '' ? $login : (string) $user->username;
        if ((string) $user->status === User::PENDING) {
            throw new DomainException('km_account_pending', 'Hesabınız onay bekliyor. Onaylanınca e-postayla haber verilir.', 403);
        }
        if (! $user->isActive()) {
            $throttle->failed($login, $request, 'Hesap pasif');
            SecurityLog::record(SecurityLog::LOGIN_DISABLED, $request, 'Pasif hesap', (string) $user->username, (int) $user->id);
            throw new DomainException('jwt_auth_failed', 'Kullanıcı adı veya şifre hatalı.', 403);
        }
        if (! $secondDone && TwoFactor::enabled($user) && ! LoginMethods::strong($method)) {
            $code = trim((string) $code);
            if ($code === '') {
                return self::respond(['code' => 'otp_required', 'message' => MessageCatalog::text('Doğrulama uygulamanızdaki 6 haneli kodu girin.'), 'ticket' => self::ticket($user, $method)], $request);
            }
            self::checkCode($user, $code, $request, $login);
        }
        $throttle->clear($login, $request);
        $user->last_login_at = Clock::now();
        $user->save();

        $data = app(TokenService::class)->response($user, $request) + ['method' => $method, 'next' => self::next($user), 'can_manage' => $user->canAccessPanel()];
        // Daha önce görülmemiş cihazdan girişse kişiye e-posta (Güvenlik › Ayarlar).
        NewDeviceAlert::check($user, $request);
        // İşlem Geçmişi yönetimin kaydıdır: yalnızca yönetime girebilenin girişi (üyelerin girişleri onu doldurmasın;
        // oturumları yine Hesabım / Güvenlik › Oturumlar'da).
        if ($data['can_manage']) {
            $device = UserAgent::describe((string) $request->userAgent());
            if ($method !== AccountModule::PASSWORD) {
                $device .= ' · '.mb_strtolower(LoginMethods::get($method)->label ?? $method);
            }
            (new EventBus)->publish(new Event('auth.login', 'user', (int) $user->id, ['device' => $device, 'method' => $method], [], (int) $user->id, null, null, (string) $user->display_name));
        }

        return self::respond($data, $request);
    }

    /** İkinci adım bilet ile (yönlendirmeyle gelen yöntemler; şifre formu da kullanabilir). */
    public static function continue(string $ticket, string $code, Request $request): JsonResponse
    {
        $row = $ticket !== '' ? DB::table('user_tokens')->where('token_hash', OneTimeCode::hash($ticket))->where('purpose', 'like', 'otp:%')
            ->where('expires_at', '>', Clock::now())->first() : null;
        $user = $row ? User::query()->find($row->user_id) : null;
        if (! $row || ! $user || (int) $row->attempts >= self::TICKET_TRIES) {
            if ($row) {
                DB::table('user_tokens')->where('id', $row->id)->delete();
            }
            throw new DomainException('km_login_ticket_invalid', 'Girişin süresi doldu. Yeniden giriş yapın.', 403);
        }
        $throttle = app(LoginThrottle::class);
        $throttle->ensureNotLocked((string) $user->username, $request);
        try {
            self::checkCode($user, $code, $request, (string) $user->username);
        } catch (DomainException $e) {
            DB::table('user_tokens')->where('id', $row->id)->increment('attempts');
            throw $e;
        }
        DB::table('user_tokens')->where('id', $row->id)->delete();

        return self::finish($user, substr((string) $row->purpose, 4), $request, secondDone: true);
    }

    /** Girişten sonraki adım (giriş yanıtı ve `GET /auth/me`). */
    public static function next(User $user): string
    {
        if ((string) $user->email !== '' && $user->email_verified_at === null) {
            return 'verify';
        }
        if (RequireTwoFactor::pending($user)) {
            return 'two_factor';
        }

        return $user->canAccessPanel() ? 'manage' : 'app';
    }

    private static function checkCode(User $user, string $code, Request $request, string $login): void
    {
        $how = TwoFactor::check($user, trim($code));
        if ($how === null) {
            app(LoginThrottle::class)->failed($login, $request, 'İki adımlı doğrulama kodu hatalı');
            throw new DomainException('jwt_auth_otp_invalid', 'Doğrulama kodu hatalı ya da süresi geçmiş.', 403);
        }
        if ($how === 'recovery') {
            SecurityLog::record(SecurityLog::LOGIN_RECOVERY, $request, 'Kalan yedek kod: '.TwoFactor::remainingRecoveryCodes($user), (string) $user->username, (int) $user->id);
        }
    }

    /** İkinci adımın bileti: kişi ve yöntem, 5 dakika. */
    private static function ticket(User $user, string $method): string
    {
        $ticket = OneTimeCode::token();
        DB::table('user_tokens')->where('user_id', $user->id)->where('purpose', 'like', 'otp:%')->where('expires_at', '<', Clock::now())->delete();
        DB::table('user_tokens')->insert([
            'user_id' => $user->id, 'purpose' => mb_substr('otp:'.$method, 0, 16), 'token_hash' => OneTimeCode::hash($ticket),
            'created_at' => Clock::now(), 'expires_at' => Clock::later('+'.self::TICKET_MINUTES.' minutes'),
        ]);

        return $ticket;
    }

    /** Yanıt: önbelleğe girmez; yenileme jetonu gövdeden çıkar, HttpOnly çereze yazılır (AuthController::cookie). */
    private static function respond(array $data, Request $request): JsonResponse
    {
        $refresh = (string) ($data['refresh_token'] ?? '');
        unset($data['refresh_token']);
        $response = (new JsonResponse($data))->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')->header('Pragma', 'no-cache');

        return $refresh !== '' ? $response->withCookie(AuthController::cookie($refresh, $request)) : $response;
    }
}
