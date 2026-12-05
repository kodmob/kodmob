<?php

namespace App\Modules\License;

use App\Core\Activity\Activity;
use App\Core\Exceptions\DomainException;
use App\Core\Http\Field;
use App\Core\Http\Schema;
use App\Core\License\Licenses;
use App\Core\Sites\Sites;
use Illuminate\Http\Request;

/**
 * Panelin Lisans ekranı (Core\License; docs/lisans-kilidi-raporu.md):
 *
 *   GET    /v1/admin/license                durum (panele giren herkes: üst şerit; anahtarın kendisi dönmez)
 *   PUT    /v1/admin/license/key            { key }    anahtarı gir / değiştir (km_manage_license)
 *   DELETE /v1/admin/license/key/{product}             anahtarı kaldır
 *   POST   /v1/admin/license/refresh                   sunucudan kira iste ("Şimdi yenile")
 *   POST   /v1/admin/license/lease          { lease }  internetsiz yenileme: kira dosyası
 *
 * Lisans kurulumun tamamınındır (Options::SHARED): alt projede görülür, ana projede yönetilir.
 */
final class LicenseController
{
    public static function keySchema(): Schema
    {
        return Schema::object([
            'key' => Field::string('Lisans anahtarını yapıştırın.')->min(20)->max(8000),
        ]);
    }

    public static function leaseSchema(): Schema
    {
        return Schema::object([
            'lease' => Field::string('Kira dosyasının içeriğini yapıştırın ya da dosyayı seçin.')->min(20)->max(8000),
        ]);
    }

    public function show(): array
    {
        return Licenses::summary() + ['main' => Sites::isMain()];
    }

    public function saveKey(Request $request): array
    {
        self::mainOnly();
        $data = self::keySchema()->validate($request->all());
        $state = Licenses::saveKey((string) $data['key']);
        Activity::with(['product' => $state['product'], 'key' => $state['key'], 'state' => $state['state']]);

        return $state;
    }

    public function removeKey(string $product): array
    {
        self::mainOnly();
        $state = Licenses::removeKey($product);
        Activity::with(['product' => $product]);

        return $state;
    }

    public function refresh(): array
    {
        self::mainOnly();
        $items = Licenses::refresh();
        Activity::with(['count' => count($items), 'errors' => count(array_filter(array_column($items, 'error')))]);

        return ['items' => $items];
    }

    public function importLease(Request $request): array
    {
        self::mainOnly();
        $data = self::leaseSchema()->validate($request->all());
        $state = Licenses::importLease((string) $data['lease']);
        Activity::with(['product' => $state['product'], 'state' => $state['state']]);

        return $state;
    }

    private static function mainOnly(): void
    {
        if (! Sites::isMain()) {
            throw new DomainException('km_shared_setting', 'Lisans ana projede yönetilir; alt projeler onu kullanır.', 409);
        }
    }
}
