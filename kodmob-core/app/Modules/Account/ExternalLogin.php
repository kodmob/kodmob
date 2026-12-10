<?php

namespace App\Modules\Account;

use App\Core\Content\Locales;
use App\Core\Exceptions\DomainException;
use App\Core\Http\MessageCatalog;
use App\Core\Security\LoginMethod;
use App\Core\Security\OneTimeCode;
use App\Core\Security\Roles;
use App\Core\Support\Clock;
use App\Core\Support\SiteManifest;
use App\Core\Support\Text;
use App\Modules\Auth\Models\User;
use App\Modules\Users\Usernames;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Cookie;
use Throwable;

/**
 * Dış hesapla giriş (6.0 aşama 3g1, K61): yönlendirmeli giriş yöntemlerinin (Google, Apple… paketlerden; `kind:
 * redirect`) ortak akışı. Paket yalnızca sağlayıcıyla konuşur (yetki adresi, kodun kimliğe çevrilmesi); durum, eşleşme,
 * hesap açma, bağlama ve girişin sonu burada.
 *
 *   1. `start()` (paketin `GET /auth/<yöntem>` ucu): rastgele `state` kısa ömürlü çerezde ve önbellekte (dil, dönülecek
 *      sayfa, bağlanacak kişi), kişi sağlayıcıya gider.
 *   2. `callback()` (paketin dönüş ucu): `state` çerezle eşleşmeli (CSRF); paketin `exchange`'i kodu kimliğe çevirir
 *      (`sub`, doğrulanmış `email`, `name`). Kişi bulunur ya da açılır, giriş sayfasına tek kullanımlık anahtarla
 *      (`?ext=`, 2 dakika) döner. Bağlama kipinde kimlik kişiye bağlanır, Hesabım › Giriş yöntemleri'ne döner.
 *   3. Giriş sayfası anahtarı `POST /auth/external`'a verir (`finish()`): girişten sonraki zincir JSON yanıtla, şifreyle
 *      girişteki gibi (iki adımlı doğrulama bileti dahil; LoginChain).
 *
 * Eşleşme: önce bağlı kimlik (`user_identities`), sonra sağlayıcının doğruladığı e-posta yalnızca o e-postayı
 * doğrulamış kişiyle (G4, K49; doğrulanmamış hesapta birleşmez, kişiye şifre yenileme söylenir), yoksa kayıt açıksa yeni
 * Üye (onaylı kayıtta onay bekler). Kişinin her yöntemden bir hesabı olur; son giriş yöntemi kaldırılamaz.
 */
final class ExternalLogin
{
    public const COOKIE = 'km_ext_state';

    private const STATE_MINUTES = 10;

    private const TOKEN_MINUTES = 2;

    /** Sağlayıcıya yönlendirme. `$crossSite`: dönüş siteler arası POST (Apple): çerez SameSite=None, yalnızca https. */
    public static function start(Request $request, string $method, bool $enabled, Closure $authorizeUrl, bool $crossSite = false): RedirectResponse
    {
        $locale = self::locale((string) $request->query('locale', ''));
        $next = self::safeNext((string) $request->query('next', ''));
        if (! $enabled) {
            return self::toLogin($locale, ['ext_error' => 'off', 'next' => $next]);
        }
        $user = null;
        $link = (string) $request->query('link', '');
        if ($link !== '') {
            $user = Cache::pull('km-ext-link:'.$method.':'.OneTimeCode::hash($link));
            if (! $user) {
                return self::toSignIn($locale, ['link_error' => 'expired']);
            }
        }
        $state = OneTimeCode::hex(24);
        Cache::put('km-ext:'.OneTimeCode::hash($state), ['method' => $method, 'locale' => $locale, 'next' => $next, 'user' => $user ? (int) $user : null], now()->addMinutes(self::STATE_MINUTES));

        return redirect($authorizeUrl($state))->withCookie(self::cookie($request, $method, $state, $crossSite));
    }

    /**
     * Sağlayıcının dönüşü.
     *
     * @param  Closure(string):array{sub:string,email?:string,name?:string}  $exchange  kod → kimlik (e-posta yalnızca sağlayıcı doğruladıysa)
     */
    public static function callback(Request $request, string $method, string $state, string $code, Closure $exchange, bool $crossSite = false): RedirectResponse
    {
        $forget = self::cookie($request, $method, '', $crossSite);
        $context = $state !== '' && hash_equals((string) $request->cookie(self::COOKIE, ''), $state) ? Cache::pull('km-ext:'.OneTimeCode::hash($state)) : null;
        if (! is_array($context) || ($context['method'] ?? '') !== $method || $code === '') {
            return self::toLogin('', ['ext_error' => 'failed'])->withCookie($forget);
        }
        $locale = (string) $context['locale'];
        $linkTo = $context['user'] ? User::query()->find((int) $context['user']) : null;
        try {
            $identity = $exchange($code);
            if ($linkTo) {
                self::link($linkTo, $method, $identity);

                return self::toSignIn($locale, ['linked' => $method])->withCookie($forget);
            }
            $user = self::resolve($method, $identity, $locale);
        } catch (DomainException $e) {
            $reason = match ($e->errorCode()) {
                'km_external_elsewhere' => 'elsewhere',
                'km_external_email_taken' => 'email',
                'km_registration_closed' => 'closed',
                default => 'failed',
            };

            return ($linkTo ? self::toSignIn($locale, ['link_error' => $reason]) : self::toLogin($locale, ['ext_error' => $reason, 'next' => $context['next']]))->withCookie($forget);
        } catch (Throwable $e) {
            Log::warning('[Kodmob giriş] '.$method.': '.$e->getMessage());

            return ($linkTo ? self::toSignIn($locale, ['link_error' => 'failed']) : self::toLogin($locale, ['ext_error' => 'failed', 'next' => $context['next']]))->withCookie($forget);
        }
        $token = OneTimeCode::token();
        DB::table('user_tokens')->where('user_id', $user->id)->where('purpose', 'like', 'ext:%')->delete();
        DB::table('user_tokens')->insert([
            'user_id' => $user->id, 'purpose' => mb_substr('ext:'.$method, 0, 16), 'token_hash' => OneTimeCode::hash($token),
            'created_at' => Clock::now(), 'expires_at' => Clock::later('+'.self::TOKEN_MINUTES.' minutes'),
        ]);

        return self::toLogin($locale, ['ext' => $token, 'next' => $context['next']])->withCookie($forget);
    }

    /** Giriş sayfasının anahtarı (`POST /auth/external`): tek kullanımlık; girişten sonraki zincir. */
    public static function finish(string $token, Request $request): JsonResponse
    {
        $row = $token !== '' ? DB::table('user_tokens')->where('token_hash', OneTimeCode::hash($token))->where('purpose', 'like', 'ext:%')
            ->where('expires_at', '>', Clock::now())->first() : null;
        if ($row) {
            DB::table('user_tokens')->where('id', $row->id)->delete();
        }
        $user = $row ? User::query()->find($row->user_id) : null;
        if (! $row || ! $user) {
            throw new DomainException('km_external_expired', 'Girişin süresi doldu. Yeniden deneyin.', 403);
        }

        return LoginChain::finish($user, substr((string) $row->purpose, 4), $request);
    }

    /**
     * Kimliğin kişisi: bağlı kimlik, doğrulanmış e-posta ya da yeni Üye.
     *
     * @param  array{sub:string,email?:string,name?:string}  $identity
     */
    public static function resolve(string $method, array $identity, string $locale = ''): User
    {
        $sub = (string) $identity['sub'];
        $email = mb_strtolower(trim((string) ($identity['email'] ?? '')));
        $email = Text::isEmail($email) ? $email : '';
        $row = DB::table('user_identities')->where('method', $method)->where('subject', $sub)->first();
        $user = $row ? User::query()->find($row->user_id) : null;
        if ($user) {
            DB::table('user_identities')->where('id', $row->id)->update(array_filter(['last_used_at' => Clock::now(), 'email' => $email ?: null]));

            return $user;
        }
        if ($email !== '') {
            $user = User::query()->where('email', $email)->first();
            if ($user) {
                // Sağlayıcı e-postayı doğruladı ama hesaptaki doğrulanmamış: hesabı açan başkası olabilir (G4).
                if ($user->email_verified_at === null) {
                    throw new DomainException('km_external_email_taken', 'Bu e-postayla doğrulanmamış bir hesap var. Şifremi unuttum ile o hesabın şifresini yenileyip girin, sonra Hesabım\'dan bağlayın.', 409);
                }
                self::insert($user, $method, $sub, $email);

                return $user;
            }
        }
        $mode = Registration::mode();
        if ($mode === Registration::CLOSED) {
            throw new DomainException('km_registration_closed', 'Bu sitede kayıt kapalı.', 403);
        }
        $name = mb_substr(Text::field((string) ($identity['name'] ?? '')), 0, 120);
        $name = $name !== '' ? $name : ($email !== '' ? (string) strtok($email, '@') : MessageCatalog::text('Üye'));
        $user = DB::transaction(static function () use ($name, $email, $mode, $locale, $method, $sub): User {
            $user = User::query()->create([
                'username' => Usernames::free('', $name, $email),
                'display_name' => $name,
                'email' => $email !== '' ? $email : null,
                'password' => null,
                'role' => Roles::MEMBER,
                'status' => $mode === Registration::APPROVAL ? User::PENDING : User::ACTIVE,
                'consent_at' => Clock::now(),
                'locale' => Locales::normalize($locale),
            ]);
            if ($email !== '') {
                $user->email_verified_at = Clock::now();
                $user->save();
            }
            self::insert($user, $method, $sub, $email);

            return $user;
        });
        if ($mode === Registration::APPROVAL) {
            Registration::notifyPending($user);
        }

        return $user;
    }

    /**
     * Kimliği kişiye bağlar (Hesabım › Giriş yöntemleri); başka kişide ise olmaz. Kişinin o yöntemdeki eski hesabı
     * yenisiyle değişir.
     *
     * @param  array{sub:string,email?:string,name?:string}  $identity
     */
    public static function link(User $user, string $method, array $identity): void
    {
        $sub = (string) $identity['sub'];
        $owner = DB::table('user_identities')->where('method', $method)->where('subject', $sub)->value('user_id');
        if ($owner !== null && (int) $owner !== (int) $user->id) {
            throw new DomainException('km_external_elsewhere', 'Bu hesap başka bir kişiye bağlı.', 409);
        }
        $email = mb_strtolower(trim((string) ($identity['email'] ?? '')));
        DB::table('user_identities')->where('user_id', $user->id)->where('method', $method)->where('subject', '<>', $sub)->delete();
        if ($owner === null) {
            self::insert($user, $method, $sub, Text::isEmail($email) ? $email : '');
        }
    }

    /** Bağı kaldırır; kişinin başka giriş yolu yoksa olmaz (şifre, geçiş anahtarı, başka hesap ya da telefonla giriş). */
    public static function unlink(User $user, string $method): void
    {
        $query = DB::table('user_identities')->where('user_id', $user->id);
        if (! (clone $query)->where('method', $method)->exists()) {
            throw new DomainException('km_external_not_linked', 'Bu hesap bağlı değil.', 404);
        }
        $others = (clone $query)->where('method', '<>', $method)->exists()
            || (string) $user->getAuthPassword() !== ''
            || DB::table('user_passkeys')->where('user_id', $user->id)->exists()
            || ($user->phone_verified_at !== null && array_filter(LoginMethods::all(), static fn (LoginMethod $m) => $m->kind === 'code') !== []);
        if (! $others) {
            throw new DomainException('km_external_last', 'Bu hesap son giriş yönteminiz: önce bir şifre belirleyin.', 422);
        }
        $query->where('method', $method)->delete();
    }

    /**
     * Hesabım › Giriş yöntemleri: sitenin yönlendirmeli yöntemleri ve kişinin bağlı hesapları (yöntemi kalkmış bağ da
     * görünür, kaldırılabilir).
     *
     * @return list<array{key:string,label:string,icon:string,available:bool,linked:bool,email:?string,linked_at:?string}>
     */
    public static function accounts(User $user): array
    {
        $linked = DB::table('user_identities')->where('user_id', $user->id)->get(['method', 'email', 'created_at'])->keyBy('method');
        $out = [];
        foreach (LoginMethods::all() as $method) {
            if ($method->kind === 'redirect') {
                $row = $linked->pull($method->key);
                $out[] = ['key' => $method->key, 'label' => MessageCatalog::text($method->label), 'icon' => $method->icon, 'available' => true,
                    'linked' => $row !== null, 'email' => $row->email ?? null, 'linked_at' => $row ? Clock::local($row->created_at) : null];
            }
        }
        foreach ($linked as $key => $row) {
            $out[] = ['key' => (string) $key, 'label' => ucfirst((string) $key), 'icon' => 'link', 'available' => false,
                'linked' => true, 'email' => $row->email ?? null, 'linked_at' => Clock::local($row->created_at)];
        }

        return $out;
    }

    /** Bağlamanın başı (oturumlu `POST /me/identities/{yöntem}`): yöntemin adresi, tek kullanımlık bağlama anahtarıyla. */
    public static function linkUrl(User $user, string $method, string $locale = ''): string
    {
        $found = LoginMethods::get($method);
        if (! $found || $found->kind !== 'redirect' || $found->url === '') {
            throw new DomainException('km_external_unknown', 'Bu giriş yöntemi bu sitede yok.', 404);
        }
        $token = OneTimeCode::token();
        Cache::put('km-ext-link:'.$method.':'.OneTimeCode::hash($token), (int) $user->id, now()->addMinutes(self::STATE_MINUTES));

        return $found->url.(str_contains($found->url, '?') ? '&' : '?').http_build_query(['link' => $token, 'locale' => self::locale($locale)]);
    }

    private static function insert(User $user, string $method, string $sub, string $email): void
    {
        DB::table('user_identities')->insert([
            'user_id' => $user->id, 'method' => $method, 'subject' => $sub, 'email' => $email !== '' ? $email : null,
            'created_at' => Clock::now(), 'last_used_at' => Clock::now(),
        ]);
    }

    /** Durum çerezi yalnızca yöntemin uçlarına gider; boş değer siler. */
    private static function cookie(Request $request, string $method, string $state, bool $crossSite): Cookie
    {
        return new Cookie(self::COOKIE, $state, $state !== '' ? now()->addMinutes(self::STATE_MINUTES) : 1, '/api/v1/auth/'.$method, null,
            $request->isSecure() || $crossSite, true, false, $crossSite ? Cookie::SAMESITE_NONE : Cookie::SAMESITE_LAX);
    }

    /** Sitenin giriş sayfası (kişinin dilinde; derlemede yoksa ana sayfa), sorguyla. */
    private static function toLogin(string $locale, array $query): RedirectResponse
    {
        $page = SiteManifest::page('authLogin', $locale !== '' ? $locale : null);

        return self::to($page !== '' ? $page : '/', $query);
    }

    private static function toSignIn(string $locale, array $query): RedirectResponse
    {
        return self::to(AppUrl::to('accountSignIn', $locale !== '' ? $locale : null), $query);
    }

    private static function to(string $path, array $query): RedirectResponse
    {
        $query = array_filter($query, static fn ($v) => $v !== null && $v !== '');

        return new RedirectResponse(rtrim((string) config('app.url'), '/').$path.($query ? '?'.http_build_query($query) : ''));
    }

    private static function locale(string $raw): string
    {
        $raw = preg_replace('/[^a-z-]/', '', mb_strtolower($raw)) ?? '';

        return $raw !== '' && Locales::normalize($raw) === $raw ? $raw : '';
    }

    /** Yalnızca bu sitenin yolu (açık yönlendirme olmasın). */
    private static function safeNext(string $next): string
    {
        return str_starts_with($next, '/') && ! str_starts_with($next, '//') && ! str_starts_with($next, '/\\') && ! preg_match('/[\r\n]/', $next) ? mb_substr($next, 0, 500) : '';
    }
}
