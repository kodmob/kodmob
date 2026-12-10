<?php

namespace App\Modules\Account\Http;

use App\Core\Exceptions\DomainException;
use App\Core\Http\Controller;
use App\Core\Http\Field;
use App\Core\Http\Schema;
use App\Core\Security\LoginMethod;
use App\Core\Support\Phone;
use App\Core\Support\UserAgent;
use App\Modules\Account\AccountModule;
use App\Modules\Account\ExternalLogin;
use App\Modules\Account\LoginChain;
use App\Modules\Account\LoginMethods;
use App\Modules\Account\Registration;
use App\Modules\Auth\Models\User;
use App\Modules\Auth\Services\LoginThrottle;
use App\Modules\Auth\Services\Passkeys;
use App\Modules\Auth\Services\PasswordPolicy;
use App\Modules\Security\SecurityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * Giriş (6.0, Üyelik): yerleşik yöntemler ve girişten sonraki zincirin ucu. Herkes aynı uçlardan girer; rolü yönetime
 * izin vermiyorsa yanıtın `next`'i `app` olur (yönetimin uçları `cap:` ile kapalı kalır).
 *
 *   GET  /auth/methods          giriş sayfası: açık yöntemler [{ key, label, icon, kind, url? }]
 *   POST /auth/token            { username, password, code? } şifre → oturum | otp_required + ticket
 *   POST /auth/passkey/options  WebAuthn giriş sorgusu (5 dk)
 *   POST /auth/passkey          { id, clientDataJSON, authenticatorData, signature, userHandle? } → oturum
 *   POST /auth/two-factor       { ticket, code } ikinci adım (LoginChain::continue) → oturum
 *   POST /auth/external         { token } dış hesapla girişin sonu: dönüşün tek kullanımlık anahtarı (ExternalLogin) → oturum
 *
 * Oturum yanıtı: { token, expires_in, user_*, method, next: verify | two_factor | manage | app, can_manage }; yenileme
 * jetonu HttpOnly çerezde (Auth\Http\AuthController::cookie). Kullanıcı adı, e-posta ya da doğrulanmış telefonla
 * girilir; hatalı bilgide yanıt kişiden bağımsızdır (hesabın varlığı sızdırılmaz).
 */
final class LoginController extends Controller
{
    public function __construct(private readonly LoginThrottle $throttle) {}

    /** Giriş sayfasının yöntemleri, kayıt ayarı (kapalı | açık | onaylı) ve şifrenin en kısa uzunluğu. */
    public function methods(): JsonResponse
    {
        return $this->noStore([
            'methods' => array_values(array_map(static fn (LoginMethod $m) => $m->toArray(), LoginMethods::all())),
            'registration' => Registration::mode(),
            'password_min' => PasswordPolicy::minLength(),
        ]);
    }

    public function token(Request $request): JsonResponse
    {
        $body = $this->input($request);
        $username = trim((string) ($body['username'] ?? ''));
        $password = (string) ($body['password'] ?? '');
        if ($username === '' || $password === '') {
            throw new DomainException('jwt_auth_bad_request', 'Kullanıcı adı ve şifre gerekli.', 400);
        }
        $this->throttle->ensureNotLocked($username, $request);

        $user = self::find($username);
        if (! $user || (string) $user->password === '' || ! Hash::check($password, (string) $user->password)) {
            $this->throttle->failed($username, $request, $user ? 'Şifre hatalı' : 'Kullanıcı yok');
            throw new DomainException('jwt_auth_failed', 'Kullanıcı adı veya şifre hatalı.', 403);
        }
        if (Hash::needsRehash((string) $user->password)) {
            $user->password = $password;
        }

        return LoginChain::finish($user, AccountModule::PASSWORD, $request, (string) ($body['code'] ?? ''), $username);
    }

    /** Dış hesapla girişin sonu: giriş sayfası dönüşün anahtarını verir (Google, Apple… paketlerden; K61). */
    public function external(Request $request): JsonResponse
    {
        return ExternalLogin::finish((string) self::externalSchema()->validate($this->input($request))['token'], $request);
    }

    public static function externalSchema(): Schema
    {
        return Schema::object([
            'token' => Field::string('Girişin süresi doldu. Yeniden deneyin.')->max(100)->describe('Dış hesabın dönüşünde adresteki tek kullanımlık anahtar (`?ext=`, 2 dakika).'),
        ]);
    }

    public function passkeyOptions(Request $request): JsonResponse
    {
        return $this->noStore(Passkeys::loginOptions($request));
    }

    /** Geçiş anahtarıyla giriş: iki adımlı doğrulamanın yerini tutar (UV zorunlu). */
    public function passkey(Request $request): JsonResponse
    {
        $user = Passkeys::login(self::passkeySchema()->validate($this->input($request)), $request);
        $response = LoginChain::finish($user, AccountModule::PASSKEY, $request);
        SecurityLog::record(SecurityLog::PASSKEY_LOGIN, $request, UserAgent::describe((string) $request->userAgent()), (string) $user->username, (int) $user->id);

        return $response;
    }

    public function twoFactor(Request $request): JsonResponse
    {
        $body = self::twoFactorSchema()->validate($this->input($request));

        return LoginChain::continue((string) $body['ticket'], (string) $body['code'], $request);
    }

    public static function passkeySchema(): Schema
    {
        return Schema::object([
            'id' => Field::string('Geçiş anahtarı eksik.')->max(255)->describe('Anahtarın kimliği (base64url).'),
            'clientDataJSON' => Field::string('Geçiş anahtarı eksik.')->max(4000)->describe('İstemci verisi (base64url).'),
            'authenticatorData' => Field::string('Geçiş anahtarı eksik.')->max(4000)->describe('Doğrulayıcı verisi (base64url).'),
            'signature' => Field::string('Geçiş anahtarı eksik.')->max(2000)->describe('İmza (base64url).'),
            'userHandle' => Field::string()->optional()->max(200)->describe('Kişinin tanıtıcısı (base64url).'),
        ]);
    }

    public static function twoFactorSchema(): Schema
    {
        return Schema::object([
            'ticket' => Field::string('Girişin süresi doldu. Yeniden giriş yapın.')->max(100)->describe('Girişin verdiği bilet (5 dk).'),
            'code' => Field::string('Doğrulama kodunu girin.')->max(20)->describe('Doğrulayıcı uygulamanın 6 haneli kodu ya da yedek kod.'),
        ]);
    }

    /**
     * Kişi: kullanıcı adı ya da e-posta (küçük harfle saklanır; PostgreSQL'de eşitlik harfe duyarlı) ya da doğrulanmış
     * telefon (telefon tabloda tekil değil; yalnızca doğrulanmışı sayılır, 3a).
     */
    private static function find(string $login): ?User
    {
        $login = mb_strtolower($login);
        $user = User::query()->where('username', $login)->orWhere('email', $login)->first();
        $phone = $user === null && Phone::looksLike($login) ? Phone::e164($login) : null;
        if ($phone) {
            $user = User::query()->where('phone', $phone)->whereNotNull('phone_verified_at')->first();
        }

        return $user;
    }
}
