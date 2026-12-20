<?php

namespace Tests\Feature;

use App\Core\Settings\SettingDefinition;
use App\Modules\Addresses\Addresses;
use App\Modules\Addresses\AddressTransfer;
use App\Modules\Content\Backup;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Adresler (1.7, Modules\Addresses; docs/adres-raporu.md). Adalar: İstanbul (34), ilçe 1103. */
class AddressesTest extends TestCase
{
    public function test_public_lists_come_from_the_bundled_data_with_merkez_as_default(): void
    {
        $provinces = $this->getJson('/v1/addresses/provinces')->assertOk()->assertHeader('Cache-Control', 'max-age=86400, public')->json('items');
        $this->assertCount(81, $provinces);
        $this->assertSame(['id' => 1, 'name' => 'Adana'], $provinces[0]);
        $this->assertContains(['id' => 34, 'name' => 'İstanbul'], $provinces);

        $districts = $this->getJson('/v1/addresses/provinces/34/districts')->assertOk()->json('items');
        $this->assertContains(['id' => 1103, 'name' => 'Adalar'], $districts);

        $neighborhoods = $this->getJson('/v1/addresses/districts/1103/neighborhoods')->assertOk()->json('items');
        $this->assertSame(['Burgazada', 'Heybeliada', 'Kınalıada', 'Maden', 'Merkez', 'Nizam'], array_column($neighborhoods, 'name'));
        $this->assertSame(['Merkez'], array_column(array_filter($neighborhoods, static fn ($n) => $n['default']), 'name'));
        $this->assertSame(['Heybeliada', 'Merkez'], array_column($this->getJson('/v1/addresses/districts/1103/neighborhoods?q=HEYBEL')->json('items'), 'name'));

        $streets = $this->getJson('/v1/addresses/districts/1103/streets?neighborhood=Merkez')->assertOk()->json('items');
        $this->assertSame([['name' => 'Merkez Caddesi', 'default' => true, 'added' => false]], $streets);

        $this->getJson('/v1/addresses/provinces/99/districts')->assertNotFound();
        $this->getJson('/v1/addresses/districts/1/neighborhoods')->assertNotFound();
    }

    public function test_site_adds_neighborhoods_and_streets_once_and_deletes_them(): void
    {
        $admin = $this->admin();
        $this->postJson('/v1/admin/addresses/neighborhoods', ['district' => 1103, 'name' => 'Yalı'], $admin)->assertCreated();
        $this->postJson('/v1/admin/addresses/neighborhoods', ['district' => 1103, 'name' => ' yalı '], $admin)->assertStatus(422);
        $this->postJson('/v1/admin/addresses/neighborhoods', ['district' => 1103, 'name' => 'MADEN'], $admin)->assertStatus(422);
        $this->postJson('/v1/admin/addresses/streets', ['district' => 1103, 'neighborhood' => 'maden', 'name' => 'Çınar Sokağı'], $admin)->assertCreated();
        $this->postJson('/v1/admin/addresses/streets', ['district' => 1103, 'neighborhood' => 'Maden', 'name' => 'çınar sokağı'], $admin)->assertStatus(422);

        $names = array_column($this->getJson('/v1/addresses/districts/1103/neighborhoods')->json('items'), 'added', 'name');
        $this->assertTrue($names['Yalı']);
        $this->assertFalse($names['Maden']);
        $streets = $this->getJson('/v1/addresses/districts/1103/streets?neighborhood=MADEN')->json('items');
        $this->assertSame(['Merkez Caddesi', 'Çınar Sokağı'], array_column($streets, 'name'), 'mahalle adı harf farkıyla da bulunur');

        $manage = $this->getJson('/v1/admin/addresses/districts/1103', $admin)->assertOk()->assertJsonPath('district.province_name', 'İstanbul');
        $maden = collect($manage->json('neighborhoods'))->firstWhere('name', 'Maden');
        $this->assertSame(1, $maden['streets']);
        $yali = collect($manage->json('neighborhoods'))->firstWhere('name', 'Yalı');
        $street = collect($this->getJson('/v1/admin/addresses/districts/1103/streets?neighborhood=Maden', $admin)->json('items'))->firstWhere('name', 'Çınar Sokağı');

        $this->deleteJson('/v1/admin/addresses/streets/'.$street['id'], [], $admin)->assertNoContent();
        $this->deleteJson('/v1/admin/addresses/neighborhoods/'.$yali['id'], [], $admin)->assertNoContent();
        $this->assertSame(0, DB::table(Addresses::NEIGHBORHOODS)->count() + DB::table(Addresses::STREETS)->count());

        // Yetkisiz kişi yönetemez.
        $this->postJson('/v1/admin/addresses/neighborhoods', ['district' => 1103, 'name' => 'Yalı'], $this->as('author'))->assertForbidden();
    }

    public function test_csv_import_and_export(): void
    {
        $csv = "\xEF\xBB\xBFil;ilçe;mahalle;sokak\nİstanbul;Adalar;Maden;Çınar Sokağı\n34;1103;Yalı;\n;1103;yalı;Liman Caddesi\nAdana;Yok;X;\n;1103;Maden;merkez caddesi\n";
        $dry = AddressTransfer::importCsv($csv, true);
        $this->assertSame(0, DB::table(Addresses::STREETS)->count());
        $result = $this->postJson('/v1/admin/addresses/import', ['csv' => $csv], $this->admin())->assertOk()->json();
        $this->assertSame($dry, $result);
        $this->assertSame(1, $result['neighborhoods']);
        $this->assertSame(2, $result['streets']);
        $this->assertSame(['5. satır: il / ilçe bulunamadı'], $result['errors']);
        $this->assertSame(['Liman Caddesi'], DB::table(Addresses::STREETS)->where('neighborhood', 'Yalı')->pluck('name')->all());

        // İkinci kez: hepsi var, eklenmez; .gz de okunur.
        $again = AddressTransfer::importCsv((string) gzencode($csv));
        $this->assertSame([0, 0], [$again['neighborhoods'], $again['streets']]);

        $body = $this->get('/v1/admin/addresses/export?district=1103', $this->admin())->assertOk()->getContent();
        $this->assertStringContainsString('İstanbul;Adalar;Yalı;"Liman Caddesi"', (string) $body);
        $all = iterator_to_array(AddressTransfer::export(1103, true), false);
        $this->assertContains(['il' => 'İstanbul', 'ilce' => 'Adalar', 'mahalle' => 'Burgazada', 'sokak' => ''], $all);
        $this->assertContains(['il' => 'İstanbul', 'ilce' => 'Adalar', 'mahalle' => 'Maden', 'sokak' => 'Çınar Sokağı'], $all);
    }

    public function test_command_round_trip(): void
    {
        $in = tempnam(sys_get_temp_dir(), 'km-adres').'.csv.gz';
        $out = tempnam(sys_get_temp_dir(), 'km-adres').'.csv';
        file_put_contents($in, gzencode("ilce;mahalle;sokak\n1103;Maden;Çınar Sokağı\n"));
        try {
            $this->artisan('kodmob:addresses', ['action' => 'import', 'file' => $in, '--dry-run' => true])->assertSuccessful();
            $this->assertSame(0, DB::table(Addresses::STREETS)->count());
            $this->artisan('kodmob:addresses', ['action' => 'import', 'file' => $in])->expectsOutputToContain('1 cadde / sokak')->assertSuccessful();
            $this->artisan('kodmob:addresses', ['action' => 'export', 'file' => $out])->assertSuccessful();
            $this->assertStringContainsString('İstanbul;Adalar;Maden;Çınar Sokağı', (string) file_get_contents($out));
        } finally {
            @unlink($in);
            @unlink($out);
        }
    }

    public function test_normalize_format_and_backup_part(): void
    {
        $value = Addresses::normalize(['district' => 1103, 'neighborhood' => ' Maden ', 'street' => 'Çınar  Sokağı', 'number' => '12']);
        $this->assertSame(['province' => 34, 'district' => 1103, 'neighborhood' => 'Maden', 'street' => 'Çınar Sokağı', 'number' => '12'], $value);
        $this->assertNull(Addresses::normalize(['province' => 1, 'district' => 1103]));
        $this->assertSame('Maden Mah. Çınar Sokağı No: 12, Adalar / İstanbul', Addresses::format($value));
        $this->assertSame('Merkez Mahallesi Merkez Caddesi, Adalar / İstanbul', Addresses::format(['district' => 1103, 'neighborhood' => 'Merkez Mahallesi', 'street' => 'Merkez Caddesi']));

        // Ayarın ilçe biçimi (panelde il ve ilçe seçici): yalnızca tam sayı.
        $this->assertSame('district', (new SettingDefinition('deneme.ilce', 'int', 0, 'İlçe', format: 'district'))->format);
        $this->assertThrows(static fn () => new SettingDefinition('deneme.ilce', 'string', '', 'İlçe', format: 'district'), \InvalidArgumentException::class);

        $part = collect(Backup::parts())->firstWhere('key', 'addresses');
        $this->assertNotNull($part);
        $this->assertTrue($part->transferable());
    }
}
