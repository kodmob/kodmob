<?php

namespace App\Modules\Addresses;

use App\Core\Database\BackupPart;
use App\Core\Hooks\ProvidesBackup;
use App\Core\Hooks\ProvidesEvents;
use App\Core\Module;

/**
 * Adresler (1.7, docs/adres-raporu.md; çatının özelliği, kapatılamaz): Türkiye il › ilçe › mahalle › cadde / sokak
 * (Addresses), herkese açık listeler ve yönetim (AddressesController), CSV içe / dışa aktarma (AddressTransfer;
 * komut `kodmob:addresses`, System\Console). Sitenin eklediği mahalle ve sokaklar yedeğe ve Aktarım'a girer.
 */
final class AddressesModule extends Module implements ProvidesBackup, ProvidesEvents
{
    public function events(): array
    {
        return [
            'addresses.created' => ['Mahalle eklendi', 'success'],
            'addresses.street_created' => ['Cadde / sokak eklendi', 'success'],
            'addresses.deleted' => ['Mahalle silindi', 'danger'],
            'addresses.street_deleted' => ['Cadde / sokak silindi', 'danger'],
            'addresses.imported' => ['Adresler içe aktarıldı', 'primary'],
        ];
    }

    public function backup(): array
    {
        return [new BackupPart('addresses', 'Adresler (sitenin eklediği mahalle ve cadde / sokaklar)', [Addresses::NEIGHBORHOODS, Addresses::STREETS], keys: [
            Addresses::NEIGHBORHOODS => ['district_id', 'name'],
            Addresses::STREETS => ['district_id', 'neighborhood', 'name'],
        ])];
    }
}
