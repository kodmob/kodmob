<?php

namespace App\Core\Push;

use App\Core\Exceptions\DomainException;
use App\Core\Exceptions\ValidationException;
use App\Core\Http\Field;
use App\Core\Http\Schema;
use App\Core\Support\Clock;
use Illuminate\Support\Facades\DB;

/**
 * Anlık bildirim abonelikleri (tablo `push_subscriptions`): sahibi `user` (panel kullanıcısı) ya da `member` (site
 * üyesi). İki tür (`kind`):
 *
 * - `webpush`: tarayıcı. Verdiği adres yalnızca bilinen itme servislerinden olabilir: sunucu oraya istek atar, başka bir
 *   adrese yönlendirilemez.
 * - `fcm`: telefon uygulaması (Capacitor; Fcm). `endpoint` cihazın FCM jetonudur; istek her zaman FCM'e gider. Sitede
 *   Firebase servis hesabı ayarlı değilse kaydedilmez.
 */
final class PushSubscriptions
{
    public const OWNERS = ['user', 'member'];

    public const KINDS = ['webpush', 'fcm'];

    /** İtme servisleri (adresin alan adı bunlardan biriyle biter). */
    private const HOSTS = ['fcm.googleapis.com', 'android.googleapis.com', 'push.services.mozilla.com', 'notify.windows.com', 'push.apple.com'];

    /** Bu kadar art arda başarısız gönderimden sonra abonelik silinir. */
    private const MAX_FAILURES = 5;

    /** Tarayıcı aboneliği (Web Push). Telefon uygulaması bunun yerine `kind: "fcm"` ve `token` gönderir (fcmSchema). */
    public static function schema(): Schema
    {
        return Schema::object([
            'endpoint' => Field::string('Abonelik adresi gerekli.')->max(1000)->describe('Tarayıcının itme servisi adresi (PushSubscription.endpoint).'),
            'p256dh' => Field::string('Abonelik anahtarı gerekli.')->max(120)->pattern('/^[A-Za-z0-9_-]+=*$/')->describe('Tarayıcının açık anahtarı (base64url).'),
            'auth' => Field::string('Abonelik anahtarı gerekli.')->max(40)->pattern('/^[A-Za-z0-9_-]+=*$/')->describe('Kimlik doğrulama sırrı (base64url).'),
            'kind' => Field::enum(static fn () => self::KINDS)->optional()->default('webpush')->describe('webpush (tarayıcı) ya da fcm (telefon uygulaması: endpoint, p256dh, auth yerine token).'),
        ]);
    }

    /** Telefon uygulamasının aboneliği (FCM). */
    public static function fcmSchema(): Schema
    {
        return Schema::object([
            'kind' => Field::enum(static fn () => ['fcm'])->describe('fcm'),
            'token' => Field::string('Cihaz jetonu gerekli.')->max(4096)->pattern('/^[A-Za-z0-9_:\-]{20,}$/')->describe('Uygulamanın FCM kayıt jetonu.'),
        ]);
    }

    /** Aboneliği kaydeder (aynı adres başka sahipteyse ona geçer: cihazda başka kişi oturum açmış). */
    public static function save(string $ownerType, int $ownerId, array $input, string $userAgent = ''): void
    {
        if (($input['kind'] ?? 'webpush') === 'fcm') {
            self::saveFcm($ownerType, $ownerId, $input, $userAgent);

            return;
        }
        [$clean, $errors] = self::schema()->check($input);
        if (! isset($errors['endpoint']) && ! self::allowed($clean['endpoint'])) {
            $errors['endpoint'] = 'Bu tarayıcının bildirim servisi desteklenmiyor.';
        }
        if (! isset($errors['p256dh']) && strlen(WebPush::decode($clean['p256dh'])) !== 65) {
            $errors['p256dh'] = 'Abonelik anahtarı geçersiz.';
        }
        if (! isset($errors['auth']) && strlen(WebPush::decode($clean['auth'])) !== 16) {
            $errors['auth'] = 'Abonelik anahtarı geçersiz.';
        }
        Schema::fail($errors);
        if (! in_array($ownerType, self::OWNERS, true)) {
            throw ValidationException::field('owner', 'Geçersiz abonelik sahibi.');
        }
        self::store($ownerType, $ownerId, 'webpush', $clean['endpoint'], $clean['p256dh'], $clean['auth'], $userAgent);
    }

    private static function saveFcm(string $ownerType, int $ownerId, array $input, string $userAgent): void
    {
        $clean = self::fcmSchema()->validate($input);
        if (! in_array($ownerType, self::OWNERS, true)) {
            throw ValidationException::field('owner', 'Geçersiz abonelik sahibi.');
        }
        if (! Fcm::configured()) {
            throw new DomainException('km_push_fcm_off', 'Bu sitede telefon bildirimleri ayarlı değil (Sistem Ayarları › Anlık bildirim).', 409);
        }
        self::store($ownerType, $ownerId, 'fcm', (string) $clean['token'], '', '', $userAgent);
    }

    /** Ekle ya da (aynı cihazsa) sahibine geçir. Adresin özeti türle birlikte: jeton bir tarayıcı adresiyle çakışmaz. */
    private static function store(string $ownerType, int $ownerId, string $kind, string $endpoint, string $p256dh, string $auth, string $userAgent): void
    {
        $hash = self::hash($kind, $endpoint);
        $row = [
            'owner_type' => $ownerType, 'owner_id' => $ownerId, 'endpoint' => $endpoint, 'kind' => $kind,
            'p256dh' => $p256dh, 'auth' => $auth, 'user_agent' => mb_substr($userAgent, 0, 255) ?: null, 'failures' => 0,
        ];
        if (DB::table('push_subscriptions')->where('endpoint_hash', $hash)->exists()) {
            DB::table('push_subscriptions')->where('endpoint_hash', $hash)->update($row);
        } else {
            DB::table('push_subscriptions')->insert($row + ['endpoint_hash' => $hash, 'created_at' => Clock::now()]);
        }
    }

    /** Tarayıcı adresinin özeti eskisiyle aynı (var olan abonelikler); FCM jetonu önekli. */
    private static function hash(string $kind, string $endpoint): string
    {
        return hash('sha256', $kind === 'fcm' ? 'fcm:'.$endpoint : $endpoint);
    }

    /** Sahibin bu adresteki aboneliğini siler; adres verilmezse sahibin bütün abonelikleri. */
    public static function remove(string $ownerType, int $ownerId, ?string $endpoint = null): int
    {
        $query = DB::table('push_subscriptions')->where('owner_type', $ownerType)->where('owner_id', $ownerId);
        if ($endpoint !== null) {
            $query->whereIn('endpoint_hash', [self::hash('webpush', $endpoint), self::hash('fcm', $endpoint)]);
        }

        return $query->delete();
    }

    public static function has(string $ownerType, int $ownerId, ?string $endpoint = null): bool
    {
        $query = DB::table('push_subscriptions')->where('owner_type', $ownerType)->where('owner_id', $ownerId);
        if ($endpoint !== null) {
            $query->whereIn('endpoint_hash', [self::hash('webpush', $endpoint), self::hash('fcm', $endpoint)]);
        }

        return $query->exists();
    }

    /** @return list<array{id:int,kind:string,endpoint:string,p256dh:string,auth:string}> */
    public static function forOwner(string $ownerType, int $ownerId): array
    {
        return DB::table('push_subscriptions')->where('owner_type', $ownerType)->where('owner_id', $ownerId)
            ->get(['id', 'kind', 'endpoint', 'p256dh', 'auth'])
            ->map(static fn ($r) => ['id' => (int) $r->id, 'kind' => (string) ($r->kind ?: 'webpush'), 'endpoint' => (string) $r->endpoint, 'p256dh' => (string) $r->p256dh, 'auth' => (string) $r->auth])
            ->all();
    }

    public static function count(?string $ownerType = null, ?string $kind = null): int
    {
        return DB::table('push_subscriptions')->when($ownerType, static fn ($q) => $q->where('owner_type', $ownerType))
            ->when($kind, static fn ($q) => $q->where('kind', $kind))->count();
    }

    /** Gönderim sonucu: 2xx kullanıldı; 404 / 410 abonelik bitti (silinir); diğerleri sayılır, sınırı aşan silinir. */
    public static function result(int $id, int $status): void
    {
        $query = DB::table('push_subscriptions')->where('id', $id);
        if ($status >= 200 && $status < 300) {
            $query->update(['failures' => 0, 'last_used_at' => Clock::now()]);
        } elseif ($status === 404 || $status === 410) {
            $query->delete();
        } else {
            $query->increment('failures');
            DB::table('push_subscriptions')->where('id', $id)->where('failures', '>=', self::MAX_FAILURES)->delete();
        }
    }

    public static function allowed(string $endpoint): bool
    {
        $parts = parse_url($endpoint);
        if (($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['port'])) {
            return false;
        }
        $host = strtolower($parts['host']);
        foreach (self::HOSTS as $allowed) {
            if ($host === $allowed || str_ends_with($host, '.'.$allowed)) {
                return true;
            }
        }

        return false;
    }
}
