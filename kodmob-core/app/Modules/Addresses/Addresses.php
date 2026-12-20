<?php

namespace App\Modules\Addresses;

use App\Core\Support\Clock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Türkiye adresleri (1.7; docs/gelistirici/10-kayitlar.md › Adres): il › ilçe › mahalle › cadde / sokak.
 *
 * - Hazır veri `data/tr.json.gz` (81 il, 970 ilçe, ~48 bin mahalle): veritabanına yazılmaz; il başına okunan dilim
 *   önbellekte (dosya değişince anahtar değişir). İl plaka, ilçe kimliği (eski sistemlerin ilçe koduyla aynı).
 * - Sitenin eklediği mahalle ve sokaklar `address_neighborhoods` / `address_streets`'te (yedek ve Aktarım'a girer).
 * - Mahalle ve sokak adla tanınır (ilçe içinde benzersiz, büyük / küçük harf ayrımsız): kayıtlar adı tutar.
 * - Her ilçede **Merkez** mahallesi (veride), her mahallede **Merkez Caddesi** (kodda) var ve varsayılan seçilidir.
 */
final class Addresses
{
    public const NEIGHBORHOODS = 'address_neighborhoods';

    public const STREETS = 'address_streets';

    /** Her ilçenin varsayılan mahallesi (hazır veride her ilçede var). */
    public const DEFAULT_NEIGHBORHOOD = 'Merkez';

    /** Her mahallenin varsayılan caddesi (veride yok, her listede başta). */
    public const DEFAULT_STREET = 'Merkez Caddesi';

    public const MAX_NAME = 150;

    private const FILE = __DIR__.'/data/tr.json.gz';

    /** @var array<string,mixed>|null istek içinde açılmış hazır veri (yalnızca önbellek dolarken) */
    private static ?array $data = null;

    /** @var array<string,mixed> istek içi dilimler: `index`, `p<il>` (hazır veri; siteden bağımsız) */
    private static array $memo = [];

    public static function forget(): void
    {
        self::$data = null;
        self::$memo = [];
    }

    /** @return list<array{id:int,name:string}> Türkçe sıralı */
    public static function provinces(): array
    {
        return array_map(static fn ($p) => ['id' => $p[0], 'name' => $p[1]], self::index()['provinces']);
    }

    /** @return array{id:int,name:string}|null */
    public static function province(int $id): ?array
    {
        $name = self::index()['names'][$id] ?? null;

        return $name === null ? null : ['id' => $id, 'name' => $name];
    }

    /** @return list<array{id:int,name:string}> */
    public static function districts(int $province): array
    {
        return array_map(static fn ($d) => ['id' => $d[0], 'name' => $d[2]], self::index()['byProvince'][$province] ?? []);
    }

    /** @return array{id:int,name:string,province:int}|null */
    public static function district(int $id): ?array
    {
        $d = self::index()['districts'][$id] ?? null;

        return $d === null ? null : ['id' => $id, 'name' => $d[1], 'province' => $d[0]];
    }

    /**
     * İlçenin mahalleleri: hazır veri ve sitenin eklediği, Türkçe sıralı.
     *
     * @return list<array{name:string,default:bool,added:bool}>
     */
    public static function neighborhoods(int $district): array
    {
        $d = self::district($district);
        if ($d === null) {
            return [];
        }
        $out = [];
        foreach (self::slice($d['province'])[$district] ?? [] as $name) {
            $out[self::fold($name)] = ['name' => $name, 'default' => $name === self::DEFAULT_NEIGHBORHOOD, 'added' => false];
        }
        foreach (DB::table(self::NEIGHBORHOODS)->where('district_id', $district)->pluck('name') as $name) {
            $out[self::fold((string) $name)] ??= ['name' => (string) $name, 'default' => false, 'added' => true];
        }

        return self::sorted($out);
    }

    /**
     * Mahallenin cadde ve sokakları: önce varsayılan (Merkez Caddesi), sonra sitenin ekledikleri, Türkçe sıralı.
     *
     * @return list<array{name:string,default:bool,added:bool}>
     */
    public static function streets(int $district, string $neighborhood): array
    {
        $out = [];
        // Mahalle listedeki yazılışıyla (eski kayıtta "DERE", listede "Dere"; SQLite harf duyarlı).
        foreach (DB::table(self::STREETS)->where('district_id', $district)->where('neighborhood', self::canonical($district, $neighborhood))->pluck('name') as $name) {
            $out[self::fold((string) $name)] = ['name' => (string) $name, 'default' => false, 'added' => true];
        }
        unset($out[self::fold(self::DEFAULT_STREET)]);

        return [['name' => self::DEFAULT_STREET, 'default' => true, 'added' => false], ...self::sorted($out)];
    }

    /** Mahalle bu ilçede var mı (hazır ya da eklenmiş). */
    public static function hasNeighborhood(int $district, string $name): bool
    {
        $key = self::fold($name);
        foreach (self::neighborhoods($district) as $n) {
            if (self::fold($n['name']) === $key) {
                return true;
            }
        }

        return false;
    }

    /**
     * Adresi tek satıra yazar: "Merkez Mah. Merkez Caddesi No: 12, Aladağ / Adana" (Türkiye'de adres Türkçe yazılır).
     *
     * @param  array{province?:mixed,district?:mixed,neighborhood?:mixed,street?:mixed,number?:mixed}  $value
     */
    public static function format(array $value): string
    {
        $district = self::district((int) ($value['district'] ?? 0));
        $province = self::province((int) ($value['province'] ?? ($district['province'] ?? 0)));
        $n = self::clean((string) ($value['neighborhood'] ?? ''));
        $line = trim(implode(' ', array_filter([
            $n === '' ? '' : (preg_match('/\bmah(\.|alle(si)?)?$/iu', $n) ? $n : $n.' Mah.'),
            self::clean((string) ($value['street'] ?? '')),
            ($no = self::clean((string) ($value['number'] ?? ''))) === '' ? '' : 'No: '.$no,
        ])));
        $place = implode(' / ', array_filter([$district['name'] ?? '', $province['name'] ?? '']));

        return implode(', ', array_filter([$line, $place]));
    }

    /**
     * Gelen adresi temizler ve denetler (il ile ilçe uyumlu; mahalle ve sokak serbest metin, listede olmayabilir).
     *
     * @return array{province:int|null,district:int|null,neighborhood:string,street:string,number:string}|null geçersizse null
     */
    public static function normalize(mixed $value): ?array
    {
        if (! is_array($value)) {
            return null;
        }
        $province = (int) ($value['province'] ?? 0) ?: null;
        $district = (int) ($value['district'] ?? 0) ?: null;
        if ($district !== null) {
            $d = self::district($district);
            if ($d === null || ($province !== null && $province !== $d['province'])) {
                return null;
            }
            $province = $d['province'];
        }
        if ($province !== null && self::province($province) === null) {
            return null;
        }

        return [
            'province' => $province,
            'district' => $district,
            'neighborhood' => mb_substr(self::clean((string) ($value['neighborhood'] ?? '')), 0, self::MAX_NAME),
            'street' => mb_substr(self::clean((string) ($value['street'] ?? '')), 0, self::MAX_NAME),
            'number' => mb_substr(self::clean((string) ($value['number'] ?? '')), 0, 20),
        ];
    }

    /**
     * Mahalle ekler (hazırda ya da eklenmişte varsa eklemez).
     *
     * @return bool eklendi mi
     */
    public static function addNeighborhood(int $district, string $name): bool
    {
        $name = self::clean($name);
        if ($name === '' || self::district($district) === null || self::hasNeighborhood($district, $name)) {
            return false;
        }

        return DB::table(self::NEIGHBORHOODS)->insertOrIgnore(['district_id' => $district, 'name' => mb_substr($name, 0, self::MAX_NAME), 'created_at' => Clock::now()]) > 0;
    }

    /**
     * Cadde / sokak ekler; mahalle yoksa önce mahalleyi.
     *
     * @return bool sokak eklendi mi
     */
    public static function addStreet(int $district, string $neighborhood, string $name): bool
    {
        $neighborhood = self::clean($neighborhood);
        $name = self::clean($name);
        if ($name === '' || $neighborhood === '' || self::district($district) === null || self::fold($name) === self::fold(self::DEFAULT_STREET)) {
            return false;
        }
        self::addNeighborhood($district, $neighborhood);
        $neighborhood = self::canonical($district, $neighborhood);
        $exists = DB::table(self::STREETS)->where('district_id', $district)->where('neighborhood', $neighborhood)->pluck('name')
            ->contains(static fn ($n) => self::fold((string) $n) === self::fold($name));

        return ! $exists && DB::table(self::STREETS)->insertOrIgnore([
            'district_id' => $district, 'neighborhood' => mb_substr($neighborhood, 0, self::MAX_NAME), 'name' => mb_substr($name, 0, self::MAX_NAME), 'created_at' => Clock::now(),
        ]) > 0;
    }

    /** Mahallenin listedeki yazılışı (büyük / küçük harf farkıyla gelen ad listedekine çevrilir). */
    public static function canonical(int $district, string $name): string
    {
        $key = self::fold($name);
        foreach (self::neighborhoods($district) as $n) {
            if (self::fold($n['name']) === $key) {
                return $n['name'];
            }
        }

        return self::clean($name);
    }

    /** Boşlukları sadeleştirir. */
    public static function clean(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /** Karşılaştırma anahtarı: Türkçe küçük harf, tek boşluk. */
    public static function fold(string $text): string
    {
        return mb_strtolower(str_replace(['I', 'İ'], ['ı', 'i'], self::clean($text)), 'UTF-8');
    }

    /** Türkçe alfabeyle sıralar. @param array<string,array{name:string}> $items @return list<array> */
    private static function sorted(array $items): array
    {
        uksort($items, static fn ($a, $b) => self::collate($a) <=> self::collate($b));

        return array_values($items);
    }

    /** Türkçe sıralama anahtarı (ç ğ ı ö ş ü yerinde). */
    private static function collate(string $folded): string
    {
        return strtr($folded, ['ç' => 'c~', 'ğ' => 'g~', 'ı' => 'h~', 'i' => 'i', 'ö' => 'o~', 'ş' => 's~', 'ü' => 'u~', 'â' => 'a', 'î' => 'i', 'û' => 'u']);
    }

    /**
     * İl, ilçe ve isim tabloları (önbellekte).
     *
     * @return array{provinces:list<array{0:int,1:string}>,names:array<int,string>,districts:array<int,array{0:int,1:string}>,byProvince:array<int,list<array{0:int,1:int,2:string}>>}
     */
    private static function index(): array
    {
        return self::$memo['index'] ??= Cache::rememberForever(self::cacheKey('index'), static function () {
            $data = self::data();
            $districts = $byProvince = [];
            foreach ($data['districts'] as $d) {
                $districts[$d[0]] = [$d[1], $d[2]];
                $byProvince[$d[1]][] = $d;
            }

            return ['provinces' => $data['provinces'], 'names' => array_column($data['provinces'], 1, 0), 'districts' => $districts, 'byProvince' => $byProvince];
        });
    }

    /** @return array<int,list<string>> ilin ilçelerinin mahalleleri (hazır veri) */
    private static function slice(int $province): array
    {
        return self::$memo['p'.$province] ??= Cache::rememberForever(self::cacheKey('p'.$province), static function () use ($province) {
            $out = [];
            foreach (self::index()['byProvince'][$province] ?? [] as $d) {
                $out[$d[0]] = self::data()['neighborhoods'][$d[0]] ?? [];
            }

            return $out;
        });
    }

    private static function cacheKey(string $part): string
    {
        return 'km.addresses.'.filemtime(self::FILE).'.'.filesize(self::FILE).'.'.$part;
    }

    /** @return array{provinces:list<array{0:int,1:string}>,districts:list<array{0:int,1:int,2:string}>,neighborhoods:array<int,list<string>>} */
    private static function data(): array
    {
        if (self::$data === null) {
            $json = json_decode((string) gzdecode((string) file_get_contents(self::FILE)), true);
            self::$data = is_array($json) && ($json['format'] ?? '') === 'kodmob-addresses' ? $json : ['provinces' => [], 'districts' => [], 'neighborhoods' => []];
        }

        return self::$data;
    }
}
