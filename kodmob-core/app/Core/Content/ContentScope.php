<?php

namespace App\Core\Content;

use App\Core\Exceptions\DomainException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Http\ListQuery;
use App\Core\Http\ListResult;
use App\Core\Security\Capability;
use App\Core\Security\Roles;
use App\Core\Support\Clock;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;

/**
 * Kapsam politikası (6.0, K2 Specification, K6, K45): kişi içeriğin yalnızca kendi kayıtlarını görür ve değiştirir;
 * "herkesin içeriği" yetkisi (Capability::ALL_CONTENT: Editör, Yönetici, Sistem Yöneticisi) varsa hepsini. Ön yüzde
 * "yöneticiyse göster" dalı yoktur: liste ve kayıt sunucuda süzülür. Başkasının kaydı yokmuş gibi davranır (404):
 * varlığı da belli edilmez.
 *
 * Görsel kitaplığında da aynı kural: görselin sahibi yükleyen kişi (`media.user_id`); kendi kapsamındaki kişi
 * yalnızca yüklediği görselleri görür ve değiştirir. Kayıtta başkasının görselini kullanmak serbesttir (kimlikle).
 */
final class ContentScope
{
    /** Kişi herkesin içeriğini görür mü. */
    public static function all(?Authenticatable $user): bool
    {
        return $user !== null && method_exists($user, 'can') && $user->can(Capability::ALL_CONTENT);
    }

    /** Panel listesi kişinin kapsamında, sayfalı: hepsi ya da yalnızca kendi kayıtları. */
    public static function page(?Authenticatable $user, EditableContent $content, ListQuery $query): ListResult
    {
        if (self::all($user)) {
            return $content->adminPage($query);
        }

        return $content instanceof OwnedContent && $user !== null ? $content->adminPage($query, (int) $user->getAuthIdentifier()) : new ListResult([], 0, $query);
    }

    /** Panel listesi kişinin kapsamında: hepsi ya da yalnızca kendi kayıtları. @return list<array> */
    public static function list(?Authenticatable $user, EditableContent $content): array
    {
        if (self::all($user)) {
            return $content->adminList();
        }

        return $content instanceof OwnedContent && $user !== null ? $content->adminListOf((int) $user->getAuthIdentifier()) : [];
    }

    /** Kişi bu kaydı görebilir ve değiştirebilir mi. */
    public static function allows(?Authenticatable $user, EditableContent $content, int $id): bool
    {
        if (self::all($user)) {
            return true;
        }
        if ($user === null || ! $content instanceof OwnedContent) {
            return false;
        }

        return $content->ownerOf($id) === (int) $user->getAuthIdentifier();
    }

    /** Kapsam dışındaki kayıt yokmuş gibi (404). */
    public static function assert(?Authenticatable $user, EditableContent $content, int $id): void
    {
        if (! self::allows($user, $content, $id)) {
            throw NotFoundException::message('Kayıt bulunamadı. Silinmiş olabilir.');
        }
    }

    /** Herkesin kayıtlarına dokunan iş (sıralama): yalnızca herkesin içeriği yetkisiyle. */
    public static function assertAll(?Authenticatable $user): void
    {
        if (! self::all($user)) {
            throw new DomainException('km_forbidden', 'Bu iş herkesin içeriğine dokunur; yetkiniz yalnızca kendi kayıtlarınız için.', 403, ['capability' => Capability::ALL_CONTENT]);
        }
    }

    /** Görsel kitaplığında süzgeç: kişinin kimliği (yalnızca yüklediği görseller) ya da null (hepsi). */
    public static function mediaOwner(?Authenticatable $user): ?int
    {
        return self::all($user) ? null : (int) $user?->getAuthIdentifier();
    }

    /** Görsel (`media` satırı, sahibi `user_id`) kişinin kapsamında değilse yokmuş gibi (404). */
    public static function assertMedia(?Authenticatable $user, ?array $row): void
    {
        $owner = self::mediaOwner($user);
        if ($row === null || ($owner !== null && (int) ($row['user_id'] ?? 0) !== $owner)) {
            throw NotFoundException::message('Görsel bulunamadı.');
        }
    }

    /** Panelde eklenen kaydın sahibi ekleyen kişi (kendi kapsamındaki kişi kaydını sonra da bulsun). */
    public static function claim(?Authenticatable $user, EditableContent $content, int $id): void
    {
        if ($user !== null && $content instanceof OwnedContent) {
            $content->claim($id, (int) $user->getAuthIdentifier());
        }
    }

    /**
     * Yükseltme (6.0): yetkileri projede değiştirilmiş ya da projede eklenmiş, içerik düzenleyen rollere "herkesin
     * içeriği" verilir; bugünkü davranışları değişmez. Yazar hariç (K45: Yazar kendi kapsamında). Kodun hazır rolleri
     * (değiştirilmemiş) yetkiyi tanımdan alır. @return list<string> yetki verilen roller
     */
    public static function grantToStoredRoles(): array
    {
        $content = array_values(array_map(static fn (EditableContent $type) => $type->capability(), Types::editable()));
        $content[] = Capability::MANAGE_POSTS;
        $granted = [];
        foreach (DB::table('roles')->whereNotNull('caps')->get(['slug', 'caps']) as $row) {
            $caps = json_decode((string) $row->caps, true);
            if ($row->slug === 'author' || ! is_array($caps) || in_array(Capability::ALL_CONTENT, $caps, true) || array_intersect($caps, $content) === []) {
                continue;
            }
            $caps[] = Capability::ALL_CONTENT;
            DB::table('roles')->where('slug', $row->slug)->update(['caps' => json_encode(array_values($caps)), 'updated_at' => Clock::now()]);
            $granted[] = (string) $row->slug;
        }
        Roles::forget();

        return $granted;
    }
}
