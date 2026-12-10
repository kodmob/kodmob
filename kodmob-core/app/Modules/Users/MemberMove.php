<?php

namespace App\Modules\Users;

use App\Core\Security\Roles;
use App\Core\Support\Clock;
use App\Core\Support\Options;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Site üyeliği paketinin üyeleri tek kimliğe (6.0 aşama 3b, K8): `members` → `users`. Paket 6.0'da emekli (K30);
 * burada yalnızca tabloları okunur (6.0 boyunca salt okunur kalırlar, K43). Yükseltmenin migration'ı çalıştırır.
 *
 * - Doğrulanmış e-postalı üye, aynı e-postalı kişiyle birleşir: kişinin boş alanları (telefon, fotoğraf, profil,
 *   gizlilik, onay, dil) üyeninkiyle dolar; rolü ve şifresi değişmez (G4).
 * - E-postası doğrulanmamış üye aynı e-postalı kişiyle birleşmez, taşıma da durmaz: e-postasız ayrı kişi olur,
 *   e-postası rapora yazılır (K47).
 * - Diğerleri yeni kişi: kullanıcı adı üyeninki (boşsa ya da alınmışsa addan türetilir), şifre özeti olduğu gibi; rol
 *   portalın ilk rolü bu projede hazır ya da eklenmiş bir rolse o (yönetici rolleri hariç), değilse Üye. İkinci rolü
 *   olan ya da rolü karşılıksız kalan üye rapora (K44).
 * - Bağlı Google / Apple hesabı `user_identities`'e; üyenin kayıtları, görselleri, anlık bildirim abonelikleri ve
 *   bildirimleri yeni kimliğe. Çerez oturumları ve bekleyen doğrulama / yenileme anahtarları taşınmaz: üye bir kez
 *   yeniden girer.
 * - Eşleme `member_moves`'ta (üye → kişi): paketler kendi tablolarını bununla çevirir (aşama 3g, 5). Taşınmış üye
 *   yeniden taşınmaz: yeniden çalıştırmak güvenlidir.
 */
final class MemberMove
{
    /** Son taşımanın raporu (Options). */
    public const REPORT = 'users.member_move';

    /** Bağlı hesaplar: yöntem → üyenin sütunu. */
    private const IDENTITIES = ['google' => 'google_id', 'apple' => 'apple_id'];

    /** @return array{moved:int,merged:int,separated:list<array{member:int,email:string}>,roles:list<array{member:int,roles:list<string>}>} */
    public static function run(): array
    {
        $report = ['moved' => 0, 'merged' => 0, 'separated' => [], 'roles' => []];
        if (! Schema::hasTable('members') || ! Schema::hasTable('member_moves')) {
            return $report;
        }
        DB::transaction(static function () use (&$report): void {
            $moved = DB::table('member_moves')->pluck('member_id')->map(static fn ($id) => (int) $id)->flip()->all();
            DB::table('members')->orderBy('id')->chunkById(200, static function ($members) use ($moved, &$report): void {
                foreach ($members as $member) {
                    if (isset($moved[(int) $member->id])) {
                        continue;
                    }
                    [$userId, $how] = self::moveOne($member, $report);
                    DB::table('member_moves')->insert(['member_id' => (int) $member->id, 'user_id' => $userId, 'how' => $how, 'created_at' => Clock::now()]);
                    self::references((int) $member->id, $userId);
                    $how === 'merged' ? $report['merged']++ : $report['moved']++;
                }
            });
        });
        if ($report['moved'] + $report['merged'] > 0) {
            Options::set(self::REPORT, $report + ['at' => Clock::now()]);
        }

        return $report;
    }

    /** Taşınmış üyenin kişisi (eski yedekler, paketlerin tabloları). */
    public static function userOf(int $memberId): ?int
    {
        if (! Schema::hasTable('member_moves')) {
            return null;
        }
        $id = DB::table('member_moves')->where('member_id', $memberId)->value('user_id');

        return $id !== null ? (int) $id : null;
    }

    /** @return array{0:int,1:string} kişi, nasıl (new | merged | separated) */
    private static function moveOne(object $member, array &$report): array
    {
        $email = trim(mb_strtolower((string) ($member->email ?? '')));
        $email = $email !== '' ? $email : null;
        $how = 'new';
        if ($email !== null) {
            $existing = DB::table('users')->whereRaw('LOWER(email) = ?', [$email])->first();
            if ($existing) {
                if (($member->email_verified_at ?? null) !== null) {
                    self::fill($existing, $member);
                    self::identities((int) $existing->id, $member);

                    return [(int) $existing->id, 'merged'];
                }
                $report['separated'][] = ['member' => (int) $member->id, 'email' => $email];
                [$email, $how] = [null, 'separated'];
            }
        }
        $active = ($member->status ?? 'active') === 'active';
        $userId = (int) DB::table('users')->insertGetId([
            'username' => Usernames::free((string) ($member->username ?? ''), (string) ($member->name ?? ''), (string) ($member->email ?? ''), 'uye-'.(int) $member->id),
            'email' => $email,
            'display_name' => mb_substr(trim((string) ($member->name ?? '')) ?: 'Üye', 0, 120),
            'password' => (string) ($member->password ?? '') !== '' ? (string) $member->password : null,
            'phone' => (string) ($member->phone ?? ''),
            'phone_verified_at' => $member->phone_verified_at ?? null,
            'email_verified_at' => $email !== null ? ($member->email_verified_at ?? null) : null,
            'consent_at' => $member->consent_at ?? null,
            'locale' => mb_substr((string) ($member->locale ?? ''), 0, 10),
            'avatar_id' => $member->avatar_id ?? null,
            'profile' => self::json($member->profile ?? null),
            'privacy' => self::json($member->privacy ?? null),
            'role' => self::role($member, $report),
            'status' => $active ? 'active' : 'passive',
            'deactivated_at' => $active ? null : Clock::now(),
            'last_login_at' => $member->last_login_at ?? null,
            'created_at' => $member->created_at ?? Clock::now(),
            'updated_at' => $member->updated_at ?? Clock::now(),
        ]);
        self::identities($userId, $member);

        return [$userId, $how];
    }

    /** Birleşmede kişinin boş alanları üyeninkiyle dolar; dolu olan, rol ve şifre değişmez. */
    private static function fill(object $user, object $member): void
    {
        $values = [];
        if (trim((string) $user->phone) === '' && (string) ($member->phone ?? '') !== '') {
            $values += ['phone' => (string) $member->phone, 'phone_verified_at' => $member->phone_verified_at ?? null];
        }
        foreach (['avatar_id', 'consent_at'] as $column) {
            if ($user->{$column} === null && ($member->{$column} ?? null) !== null) {
                $values[$column] = $member->{$column};
            }
        }
        foreach (['profile', 'privacy'] as $column) {
            if ($user->{$column} === null && self::json($member->{$column} ?? null) !== null) {
                $values[$column] = self::json($member->{$column});
            }
        }
        if ((string) $user->locale === '' && (string) ($member->locale ?? '') !== '') {
            $values['locale'] = mb_substr((string) $member->locale, 0, 10);
        }
        if ($values !== []) {
            DB::table('users')->where('id', $user->id)->update($values + ['updated_at' => Clock::now()]);
        }
    }

    private static function identities(int $userId, object $member): void
    {
        foreach (self::IDENTITIES as $method => $column) {
            $subject = (string) ($member->{$column} ?? '');
            if ($subject !== '' && ! DB::table('user_identities')->where('method', $method)->where('subject', $subject)->exists()) {
                DB::table('user_identities')->insert([
                    'user_id' => $userId, 'method' => $method, 'subject' => $subject,
                    'email' => (string) ($member->email ?? '') !== '' ? (string) $member->email : null, 'created_at' => Clock::now(),
                ]);
            }
        }
    }

    /** Üyenin kayıtları, görselleri, anlık bildirim abonelikleri ve bildirimleri kişiye. */
    private static function references(int $memberId, int $userId): void
    {
        DB::table('contents')->where('owner_type', 'member')->where('owner_id', $memberId)->update(['owner_type' => 'user', 'owner_id' => $userId]);
        if (Schema::hasColumn('media', 'member_id')) {
            DB::table('media')->where('member_id', $memberId)->whereNull('user_id')->update(['user_id' => $userId]);
        }
        DB::table('push_subscriptions')->where('owner_type', 'member')->where('owner_id', $memberId)->update(['owner_type' => 'user', 'owner_id' => $userId]);
        if (Schema::hasTable('member_notifications')) {
            foreach (DB::table('member_notifications')->where('member_id', $memberId)->orderBy('id')->get() as $row) {
                DB::table('notifications')->insert([
                    'user_id' => $userId, 'type' => (string) $row->type, 'title' => mb_substr((string) $row->title, 0, 190),
                    'message' => (string) $row->body !== '' ? mb_substr((string) $row->body, 0, 500) : null,
                    'url' => (string) $row->url !== '' ? mb_substr((string) $row->url, 0, 255) : null,
                    'is_read' => $row->read_at !== null, 'read_at' => $row->read_at, 'created_at' => $row->created_at,
                    // Kişisel bildirim app'in zilinde (K56; sütun 3f3b'de geldi, öncesinde taşınanları göçü işaretler).
                ] + (Schema::hasColumn('notifications', 'surface') ? ['surface' => 'app'] : []));
            }
        }
    }

    /** Portalın ilk rolü bu projede rolse o (yönetici rolleri hariç), değilse Üye; ikinci ya da karşılıksız rol rapora. */
    private static function role(object $member, array &$report): string
    {
        $roles = json_decode((string) ($member->roles ?? ''), true);
        $roles = is_array($roles) ? array_values(array_filter($roles, static fn ($r) => is_string($r) && $r !== '' && $r !== Roles::MEMBER)) : [];
        $first = $roles[0] ?? null;
        $role = $first !== null && ! in_array($first, Roles::ADMINS, true) && Roles::get($first) !== null ? $first : Roles::MEMBER;
        if (count($roles) > 1 || ($first !== null && $role !== $first)) {
            $report['roles'][] = ['member' => (int) $member->id, 'roles' => $roles];
        }

        return $role;
    }

    /** Üyenin JSON metni (profil, gizlilik): geçerli nesneyse olduğu gibi, değilse boş. */
    private static function json(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        return is_array(json_decode($value, true)) ? $value : null;
    }
}
