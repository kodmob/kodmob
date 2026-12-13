<?php

namespace App\Core\Support;

use App\Core\Extensions\Extensions;
use App\Core\Extensions\ToolLint;
use App\Core\Hooks\ProvidesPortalGroups;
use App\Core\Hooks\ProvidesPortalPages;
use App\Core\Hooks\ProvidesPortalRoles;
use App\Core\Http\MessageCatalog;
use App\Core\Modules;

/**
 * Kullanımdan kalkan yüzey (docs/gelistirici/11-kararlilik.md): ana sürüm boyunca çalışmayı sürdürür, sonrakinde
 * kalkar. Kurulumda bulunan her kullanım Sistem Sağlığı'nın "Eski kullanım" kartında (Core\Health\Health) ve
 * `kodmob:health`'te görünür: proje ya da paket, kırıcı sürüm gelmeden neyi değiştireceğini bilir.
 *
 * - Çalışırken görülen (eski adrese gelen istek): rota grubuna `deprecated:<anahtar>` ara katmanı ya da
 *   `Deprecations::seen($anahtar, $yer)`. Son görülme sitenin ayarında (saatte en çok bir yazma); 30 gün sonra düşer.
 * - Kurulumdan okunan (paketin tanımı, modülün kancası): found()'daki bulucular.
 *
 * Yeni kalkan şey: entries()'e bir giriş (ne, hangi sürümden beri, hangi sürümde kalkar, yerine ne), bulucusu ve
 * CHANGELOG'da "Kullanımdan kalkıyor" satırı.
 */
final class Deprecations
{
    private const OPTION = 'deprecations_seen';

    private const KEEP_DAYS = 30;

    /** @return array<string, array{since:string,removal:string,text:string,instead:string}> */
    public static function entries(): array
    {
        return [
            'admin-content' => [
                'since' => '1.0',
                'removal' => '2.0',
                'text' => MessageCatalog::text('Eski içerik adresleri (v1/admin/content, schema, options, translate, media, attachments)'),
                'instead' => MessageCatalog::text('Kaynağın adresini çağırın: v1/content/…, v1/schema/…, v1/media…; yönetim yetkisi aranmaz, oturum yeter.'),
            ],
            'portal-hooks' => [
                'since' => '1.0',
                'removal' => '2.0',
                'text' => MessageCatalog::text('Portal kancaları (ProvidesPortalPages, ProvidesPortalRoles, ProvidesPortalGroups) etkisiz'),
                'instead' => MessageCatalog::text('Kişinin sayfaları paket tanımının "app" listesinde (docs/arac-paketi.md › App sayfaları); kancayı kaldırın.'),
            ],
            'manifest-account-portal' => [
                'since' => '1.0',
                'removal' => '2.0',
                'text' => MessageCatalog::text('Paket tanımının "account" / "portal" bölümü okunmuyor'),
                'instead' => MessageCatalog::text('Kişinin sayfaları "app" listesine (docs/arac-paketi.md › App sayfaları); bölümü silin.'),
            ],
        ];
    }

    /** Çalışırken görülen eski kullanım (ör. eski adrese gelen istek). Aynı yer için saatte en çok bir kez yazar. */
    public static function seen(string $key, string $where): void
    {
        $seen = self::stored();
        $last = $seen[$key][$where] ?? null;
        if ($last !== null && Clock::carbon($last)->greaterThan(Clock::moment()->subHour())) {
            return;
        }
        $seen[$key][$where] = Clock::now();
        Options::set(self::OPTION, $seen);
    }

    /**
     * Kurulumdaki eski kullanımlar; çalışırken görülenin yanında son görülme günü.
     *
     * @return list<array{key:string,since:string,removal:string,text:string,instead:string,where:list<string>}>
     */
    public static function found(): array
    {
        $where = [];
        $cutoff = Clock::moment()->subDays(self::KEEP_DAYS);
        foreach (self::stored() as $key => $places) {
            foreach ($places as $place => $at) {
                if (Clock::carbon($at)->greaterThan($cutoff)) {
                    $where[$key][] = $place.' ('.Clock::carbon($at)->format('Y-m-d').')';
                }
            }
        }
        foreach ([ProvidesPortalPages::class, ProvidesPortalRoles::class, ProvidesPortalGroups::class] as $hook) {
            foreach (Modules::with($hook) as $module) {
                $where['portal-hooks'][] = $module::class;
            }
        }
        foreach (Extensions::loaded() as $key => $tool) {
            if (ToolLint::retiredSections($tool) !== []) {
                $where['manifest-account-portal'][] = $key;
            }
        }

        $out = [];
        foreach (self::entries() as $key => $entry) {
            if (! empty($where[$key])) {
                $out[] = ['key' => $key] + $entry + ['where' => array_values(array_unique($where[$key]))];
            }
        }

        return $out;
    }

    /** @return array<string, array<string, string>> anahtar → yer → son görülme */
    private static function stored(): array
    {
        $raw = Options::get(self::OPTION, []);

        return is_array($raw) ? array_filter($raw, 'is_array') : [];
    }
}
