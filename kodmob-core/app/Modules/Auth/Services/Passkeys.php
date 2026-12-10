<?php

namespace App\Modules\Auth\Services;

use App\Core\Exceptions\DomainException;
use App\Core\Exceptions\ValidationException;
use App\Core\Http\MessageCatalog;
use App\Core\Support\Clock;
use App\Core\Support\Text;
use App\Core\Support\UserAgent;
use App\Modules\Auth\Models\User;
use App\Modules\Site\SiteProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Geçiş anahtarları (passkey; docs/done-giris-kurtarma-raporu.md): Hesabım › Giriş yöntemleri'nde (app; K55) eklenir (cihazın PIN'i, parmak izi ya da
 * yüzüyle), girişte şifresiz kullanılır. Keşfedilebilir anahtar (resident key) istenir: girişte kullanıcı adı
 * sorulmaz, cihaz bu sitenin anahtarlarını listeler. Kullanıcı doğrulaması (UV) zorunlu: geçiş anahtarıyla giriş iki
 * adımlı doğrulamanın yerini tutar (sahip olunan cihaz + PIN / biyometri). Doğrulama `WebAuthn`'de.
 */
final class Passkeys
{
    public const MAX_PER_USER = 10;

    /** Kişi başına sabit, adı ve kimliği açık etmeyen tanıtıcı (WebAuthn user.id; en çok 64 bayt). */
    public static function handle(User $user): string
    {
        return WebAuthn::b64u(substr(hash_hmac('sha256', 'passkey|'.$user->id, (string) config('app.key'), true), 0, 16));
    }

    /** Kayıt seçenekleri (navigator.credentials.create): mevcut anahtarlar yeniden kaydedilmesin diye listelenir. */
    public static function registerOptions(User $user, Request $request): array
    {
        $existing = DB::table('user_passkeys')->where('user_id', $user->id)->pluck('credential_id')->all();

        return [
            'challenge' => WebAuthn::challenge((int) $user->id),
            'rp' => ['id' => WebAuthn::rpId($request), 'name' => SiteProfile::name()],
            'user' => ['id' => self::handle($user), 'name' => (string) $user->username, 'displayName' => (string) ($user->display_name ?: $user->username)],
            'pubKeyCredParams' => [['type' => 'public-key', 'alg' => WebAuthn::ES256], ['type' => 'public-key', 'alg' => WebAuthn::RS256]],
            'timeout' => WebAuthn::CHALLENGE_SECONDS * 1000,
            'attestation' => 'none',
            'authenticatorSelection' => ['residentKey' => 'required', 'requireResidentKey' => true, 'userVerification' => 'required'],
            'excludeCredentials' => array_map(static fn ($id) => ['type' => 'public-key', 'id' => $id], $existing),
        ];
    }

    /**
     * Kayıt: istemci verisi (sorgu kişiye bağlı), doğrulayıcı verisindeki kimlik gönderilenle aynı, genel anahtar
     * algoritmasıyla uyumlu. @param array{id:string,clientDataJSON:string,authenticatorData:string,publicKey:string,alg:int,transports?:list<string>,name?:string} $input
     */
    public static function register(User $user, array $input, Request $request): array
    {
        if (DB::table('user_passkeys')->where('user_id', $user->id)->count() >= self::MAX_PER_USER) {
            throw ValidationException::field('name', MessageCatalog::format('En çok {count} geçiş anahtarı eklenebilir; kullanmadığınızı silin.', ['count' => self::MAX_PER_USER]));
        }
        WebAuthn::clientData((string) $input['clientDataJSON'], 'webauthn.create', $request, (int) $user->id);
        $auth = WebAuthn::authData(WebAuthn::unb64u((string) $input['authenticatorData']), $request, true);
        $id = (string) $input['id'];
        if ($auth['credentialId'] === null || ! hash_equals($auth['credentialId'], WebAuthn::unb64u($id))) {
            throw WebAuthn::invalid();
        }
        $alg = (int) $input['alg'];
        $pem = WebAuthn::publicKey(WebAuthn::unb64u((string) $input['publicKey']), $alg);
        if (DB::table('user_passkeys')->where('credential_id', $id)->exists()) {
            throw ValidationException::field('name', 'Bu geçiş anahtarı zaten kayıtlı.');
        }
        $name = mb_substr(Text::field($input['name'] ?? ''), 0, 80) ?: UserAgent::describe((string) $request->userAgent());
        $transports = array_values(array_filter((array) ($input['transports'] ?? []), static fn ($t) => is_string($t) && preg_match('/^[a-z-]{2,20}$/', $t)));
        $row = [
            'user_id' => $user->id, 'credential_id' => $id, 'public_key' => $pem, 'alg' => $alg, 'sign_count' => $auth['count'],
            'name' => $name, 'transports' => $transports ? implode(',', array_slice($transports, 0, 6)) : null, 'created_at' => Clock::now(),
        ];
        $row['id'] = DB::table('user_passkeys')->insertGetId($row);

        return self::present((object) $row);
    }

    /** @return list<array{id:int,name:string,created_at:?string,last_used_at:?string}> */
    public static function list(User $user): array
    {
        return DB::table('user_passkeys')->where('user_id', $user->id)->orderBy('id')->get()->map(static fn ($r) => self::present($r))->all();
    }

    public static function delete(User $user, int $id): array
    {
        $row = DB::table('user_passkeys')->where('user_id', $user->id)->where('id', $id)->first();
        if (! $row) {
            throw new DomainException('km_passkey_not_found', 'Geçiş anahtarı bulunamadı.', 404);
        }
        DB::table('user_passkeys')->where('id', $id)->delete();

        return self::present($row);
    }

    /** Giriş seçenekleri (navigator.credentials.get): kullanıcı adı sorulmaz; cihaz bu sitenin anahtarlarını sunar. */
    public static function loginOptions(Request $request): array
    {
        return [
            'challenge' => WebAuthn::challenge(null),
            'rpId' => WebAuthn::rpId($request),
            'timeout' => WebAuthn::CHALLENGE_SECONDS * 1000,
            'userVerification' => 'required',
            'allowCredentials' => [],
        ];
    }

    /**
     * Giriş: anahtar kayıtlı, istemci verisi (sorgu kimseye bağlı değil), doğrulayıcı verisi, imza; sayaç geri
     * gidemez (kopyalanmış anahtar). Kişiyi döndürür; oturumu zincir açar.
     *
     * @param  array{id:string,clientDataJSON:string,authenticatorData:string,signature:string,userHandle?:string}  $input
     */
    public static function login(array $input, Request $request): User
    {
        $row = DB::table('user_passkeys')->where('credential_id', (string) $input['id'])->first();
        $client = WebAuthn::clientData((string) $input['clientDataJSON'], 'webauthn.get', $request, null);
        $user = $row ? User::query()->find($row->user_id) : null;
        if (! $row || ! $user) {
            throw new DomainException('km_passkey_unknown', 'Bu geçiş anahtarı bu sitede kayıtlı değil. Şifrenizle girip Hesabım › Giriş yöntemleri\'nden ekleyin.', 403);
        }
        if (($input['userHandle'] ?? '') !== '' && ! hash_equals(self::handle($user), (string) $input['userHandle'])) {
            throw WebAuthn::invalid();
        }
        $authData = WebAuthn::unb64u((string) $input['authenticatorData']);
        $auth = WebAuthn::authData($authData, $request, false);
        try {
            $ok = WebAuthn::verify((string) $row->public_key, (int) $row->alg, $authData, $client['json'], WebAuthn::unb64u((string) $input['signature']));
        } catch (Throwable) {
            $ok = false;
        }
        if (! $ok) {
            throw WebAuthn::invalid();
        }
        if (((int) $row->sign_count > 0 || $auth['count'] > 0) && $auth['count'] <= (int) $row->sign_count) {
            throw new DomainException('km_passkey_cloned', 'Geçiş anahtarının sayacı geri gitti (kopyalanmış olabilir). Şifrenizle girip anahtarı yenileyin.', 403);
        }
        // Hesabın durumu (pasif, onay bekliyor) girişin zincirinde (Modules\Account\LoginChain).
        DB::table('user_passkeys')->where('id', $row->id)->update(['sign_count' => $auth['count'], 'last_used_at' => Clock::now()]);

        return $user;
    }

    private static function present(object $row): array
    {
        return ['id' => (int) $row->id, 'name' => (string) $row->name, 'created_at' => $row->created_at ? (string) $row->created_at : null, 'last_used_at' => ($row->last_used_at ?? null) ? (string) $row->last_used_at : null];
    }
}
