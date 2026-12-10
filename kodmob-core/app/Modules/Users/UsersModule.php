<?php

namespace App\Modules\Users;

use App\Core\Content\Owners;
use App\Core\Hooks\Boots;
use App\Core\Hooks\ProvidesSearch;
use App\Core\Module;
use App\Core\Support\PanelUrl;
use App\Modules\Media\MediaUsage;
use Illuminate\Support\Facades\DB;

/**
 * Kullanıcılar ve roller (çekirdek): kullanıcılar, roller ve yetkiler (Core\Security\Roles, Capability), kullanıcılara
 * e-posta ve SMS. Panel aramasına kullanıcılarla katılır. Kaydın sahibi kişi olabilir (`owner_type = 'user'`, 6.0:
 * üyenin kaydı; Core\Content\Owners): adı ve yedekteki anahtarı buradan.
 */
final class UsersModule extends Module implements Boots, ProvidesSearch
{
    public function boot(): void
    {
        Owners::register(
            'user',
            static fn (array $ids) => DB::table('users')->whereIn('id', $ids)->pluck('display_name', 'id')->mapWithKeys(static fn ($name, $id) => [(int) $id => (string) $name])->all(),
            static fn (int $id) => self::ownerKey(DB::table('users')->where('id', $id)->first(['email', 'phone', 'phone_verified_at'])),
            static function (array $keys) {
                $wanted = array_flip($keys);
                $found = [];
                foreach (DB::table('users')->select(['id', 'email', 'phone', 'phone_verified_at'])->orderBy('id')->cursor() as $row) {
                    $key = self::ownerKey($row);
                    if ($key !== null && isset($wanted[$key])) {
                        $found[$key] = (int) $row->id;
                    }
                }

                return $found;
            },
        );
        // Kişinin fotoğrafı (Hesabım; users.avatar_id) Medya'da "kullanılıyor"; silinirse kişi baş harflere döner.
        MediaUsage::register('users', static fn (): iterable => DB::table('users')->whereNotNull('avatar_id')->pluck('avatar_id')->map('intval')->all(),
            static fn (int $id): array => DB::table('users')->where('avatar_id', $id)->limit(20)->get(['id', 'display_name'])
                ->map(static fn ($u) => ['source' => 'Kişinin fotoğrafı', 'title' => (string) $u->display_name, 'url' => PanelUrl::to('users')])->all(),
            static function (int $id): void {
                DB::table('users')->where('avatar_id', $id)->update(['avatar_id' => null]);
            });
    }

    public function search(): array
    {
        return [new UserSearch];
    }

    /**
     * Yedekte sahibin kimlik yerine taşınan anahtarı: e-postanın özeti, e-postası yoksa doğrulanmış telefonun. Biçim
     * 6.0 öncesinin üye anahtarıyla aynı: eski yedekteki üyenin kaydı taşınmış kişisine bulunur (Owners::find).
     */
    private static function ownerKey(?object $row): ?string
    {
        if ($row === null) {
            return null;
        }
        if ((string) ($row->email ?? '') !== '') {
            return hash('sha256', mb_strtolower((string) $row->email));
        }

        return (string) ($row->phone ?? '') !== '' && ($row->phone_verified_at ?? null) !== null ? hash('sha256', 'phone:'.$row->phone) : null;
    }
}
