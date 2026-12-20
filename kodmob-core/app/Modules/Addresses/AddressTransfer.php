<?php

namespace App\Modules\Addresses;

use App\Core\Support\Clock;
use Illuminate\Support\Facades\DB;

/**
 * Adreslerin CSV ile içe / dışa aktarımı (yönetimde Adresler sayfası; büyük dosya `php artisan kodmob:addresses`).
 * Sütunlar: `il;ilce;mahalle;sokak` (başlık isteğe bağlı, ayraç `;` `,` ya da sekme; il ve ilçe ad ya da numara,
 * sokak boş olabilir). Hazırda ya da sitede olan satır atlanır; dosyada olmayan silinmez. Siteden siteye taşıma
 * ayrıca Aktarım'la (yedek parçası `addresses`).
 */
final class AddressTransfer
{
    public const COLUMNS = ['province' => 'il', 'district' => 'ilce', 'neighborhood' => 'mahalle', 'street' => 'sokak'];

    /** Başlıkta tanınan adlar (Türkçe, İngilizce). */
    private const HEADERS = [
        'province' => ['il', 'şehir', 'sehir', 'province', 'city'],
        'district' => ['ilçe', 'ilce', 'district'],
        'neighborhood' => ['mahalle', 'neighborhood', 'neighbourhood'],
        'street' => ['sokak', 'cadde', 'cadde / sokak', 'sokak_cadde', 'street'],
    ];

    /** Hatalı satır listesinin sınırı. */
    private const MAX_ERRORS = 50;

    /** @var array<int,array<string,string>> ilçe → katlanmış mahalle adı → listedeki adı (hazır + eklenmiş) */
    private array $neighborhoods = [];

    /** @var array<string,true> `ilçe|mahalle|sokak` (katlanmış) eklenmiş sokaklar */
    private array $streets = [];

    /** @var array<int,true> sokakları belleğe alınan ilçeler */
    private array $streetsLoaded = [];

    /** @var array{neighborhoods:int,streets:int,skipped:int,errors:list<string>} */
    private array $result = ['neighborhoods' => 0, 'streets' => 0, 'skipped' => 0, 'errors' => []];

    /** @var array<string,int>|null katlanmış il adı → plaka */
    private ?array $provinceNames = null;

    /** @var array<int,array<string,int>> il → katlanmış ilçe adı → kimlik */
    private array $districtNames = [];

    public function __construct(private readonly bool $dryRun = false) {}

    /**
     * CSV metnini (gzip de olur) içe aktarır.
     *
     * @return array{neighborhoods:int,streets:int,skipped:int,errors:list<string>}
     */
    public static function importCsv(string $csv, bool $dryRun = false): array
    {
        if (str_starts_with($csv, "\x1f\x8b")) {
            $csv = (string) @gzdecode($csv);
        }
        $import = new self($dryRun);
        $lines = preg_split('/\r\n|\r|\n/', trim((string) preg_replace('/^\xEF\xBB\xBF/', '', $csv))) ?: [];

        return $import->lines($lines)->result();
    }

    /**
     * Satır satır (komut büyük dosyayı akıtarak verir). İlk satır başlıksa sütunlar ondan.
     *
     * @param  iterable<string>  $lines
     */
    public function lines(iterable $lines): self
    {
        $delimiter = null;
        $columns = array_keys(self::COLUMNS);
        $batch = [];
        $n = 0;
        foreach ($lines as $line) {
            $n++;
            $line = $n === 1 ? (string) preg_replace('/^\xEF\xBB\xBF/', '', $line) : $line;
            if (trim($line) === '') {
                continue;
            }
            $delimiter ??= self::delimiter($line);
            $cells = array_map(static fn ($c) => Addresses::clean((string) $c), str_getcsv($line, $delimiter, '"', '\\'));
            if ($n === 1 && ($header = self::header($cells)) !== null) {
                $columns = $header;

                continue;
            }
            $row = [];
            foreach ($columns as $i => $key) {
                $row[$key] = $cells[$i] ?? '';
            }
            $batch[$n] = $row;
            if (count($batch) >= 2000) {
                $this->rows($batch);
                $batch = [];
            }
        }
        $this->rows($batch);

        return $this;
    }

    /**
     * @param  array<int,array<string,string>>  $rows  satır numarası → { province, district, neighborhood, street }
     */
    public function rows(array $rows): self
    {
        $neighborhoods = $streets = [];
        $now = Clock::now();
        foreach ($rows as $n => $row) {
            $district = $this->district((string) ($row['province'] ?? ''), (string) ($row['district'] ?? ''));
            $name = mb_substr(Addresses::clean((string) ($row['neighborhood'] ?? '')), 0, Addresses::MAX_NAME);
            $street = mb_substr(Addresses::clean((string) ($row['street'] ?? '')), 0, Addresses::MAX_NAME);
            if ($district === null || $name === '') {
                $this->error($n, $district === null ? 'il / ilçe bulunamadı' : 'mahalle boş');

                continue;
            }
            $known = $this->neighborhoodsOf($district);
            $folded = Addresses::fold($name);
            if (! isset($known[$folded])) {
                $this->neighborhoods[$district][$folded] = $name;
                $neighborhoods[] = ['district_id' => $district, 'name' => $name, 'created_at' => $now];
            } elseif ($street === '') {
                $this->result['skipped']++;
            }
            $name = $this->neighborhoods[$district][$folded];
            if ($street === '') {
                continue;
            }
            $this->loadStreets($district);
            $key = $district.'|'.$folded.'|'.Addresses::fold($street);
            if (isset($this->streets[$key]) || Addresses::fold($street) === Addresses::fold(Addresses::DEFAULT_STREET)) {
                $this->result['skipped']++;

                continue;
            }
            $this->streets[$key] = true;
            $streets[] = ['district_id' => $district, 'neighborhood' => $name, 'name' => $street, 'created_at' => $now];
        }
        if (! $this->dryRun) {
            foreach (array_chunk($neighborhoods, 500) as $chunk) {
                DB::table(Addresses::NEIGHBORHOODS)->insertOrIgnore($chunk);
            }
            foreach (array_chunk($streets, 500) as $chunk) {
                DB::table(Addresses::STREETS)->insertOrIgnore($chunk);
            }
        }
        $this->result['neighborhoods'] += count($neighborhoods);
        $this->result['streets'] += count($streets);

        return $this;
    }

    /** @return array{neighborhoods:int,streets:int,skipped:int,errors:list<string>} */
    public function result(): array
    {
        return $this->result;
    }

    /**
     * Dışa aktarılacak satırlar: sitenin eklediği mahalle ve sokaklar; `$all` ile ilçenin hazır mahalleleri de.
     *
     * @return \Generator<int,array{il:string,ilce:string,mahalle:string,sokak:string}>
     */
    public static function export(?int $district = null, bool $all = false): \Generator
    {
        $place = static function (int $id): array {
            $d = Addresses::district($id);

            return [Addresses::province($d['province'] ?? 0)['name'] ?? '', $d['name'] ?? (string) $id];
        };
        if ($all && $district !== null) {
            [$p, $d] = $place($district);
            $streets = DB::table(Addresses::STREETS)->where('district_id', $district)->orderBy('neighborhood')->orderBy('name')->get()->groupBy('neighborhood');
            foreach (Addresses::neighborhoods($district) as $n) {
                yield ['il' => $p, 'ilce' => $d, 'mahalle' => $n['name'], 'sokak' => ''];
                foreach ($streets[$n['name']] ?? [] as $s) {
                    yield ['il' => $p, 'ilce' => $d, 'mahalle' => $n['name'], 'sokak' => (string) $s->name];
                }
            }

            return;
        }
        $query = static fn (string $table) => DB::table($table)->when($district !== null, static fn ($q) => $q->where('district_id', $district));
        foreach ($query(Addresses::NEIGHBORHOODS)->lazyById(1000) as $row) {
            [$p, $d] = $place((int) $row->district_id);
            yield ['il' => $p, 'ilce' => $d, 'mahalle' => (string) $row->name, 'sokak' => ''];
        }
        foreach ($query(Addresses::STREETS)->lazyById(1000) as $row) {
            [$p, $d] = $place((int) $row->district_id);
            yield ['il' => $p, 'ilce' => $d, 'mahalle' => (string) $row->neighborhood, 'sokak' => (string) $row->name];
        }
    }

    /** İl ve ilçe ad ya da numarayla; ilçe numarasıysa il boş olabilir. */
    private function district(string $province, string $district): ?int
    {
        if ($district === '') {
            return null;
        }
        $provinceId = null;
        if ($province !== '') {
            $provinceId = ctype_digit($province) ? (int) $province : ($this->provinceNames()[Addresses::fold($province)] ?? null);
            if ($provinceId === null || Addresses::province($provinceId) === null) {
                return null;
            }
        }
        if (ctype_digit($district)) {
            $d = Addresses::district((int) $district);

            return $d !== null && ($provinceId === null || $d['province'] === $provinceId) ? (int) $district : null;
        }
        if ($provinceId === null) {
            return null;
        }
        $this->districtNames[$provinceId] ??= array_column(array_map(static fn ($d) => [Addresses::fold($d['name']), $d['id']], Addresses::districts($provinceId)), 1, 0);

        return $this->districtNames[$provinceId][Addresses::fold($district)] ?? null;
    }

    /** @return array<string,int> */
    private function provinceNames(): array
    {
        return $this->provinceNames ??= array_column(array_map(static fn ($p) => [Addresses::fold($p['name']), $p['id']], Addresses::provinces()), 1, 0);
    }

    /** @return array<string,string> */
    private function neighborhoodsOf(int $district): array
    {
        if (! isset($this->neighborhoods[$district])) {
            $this->neighborhoods[$district] = [];
            foreach (Addresses::neighborhoods($district) as $n) {
                $this->neighborhoods[$district][Addresses::fold($n['name'])] = $n['name'];
            }
        }

        return $this->neighborhoods[$district];
    }

    private function loadStreets(int $district): void
    {
        if (isset($this->streetsLoaded[$district])) {
            return;
        }
        $this->streetsLoaded[$district] = true;
        foreach (DB::table(Addresses::STREETS)->where('district_id', $district)->get(['neighborhood', 'name']) as $s) {
            $this->streets[$district.'|'.Addresses::fold((string) $s->neighborhood).'|'.Addresses::fold((string) $s->name)] = true;
        }
    }

    private function error(int $line, string $message): void
    {
        $this->result['skipped']++;
        if (count($this->result['errors']) < self::MAX_ERRORS) {
            $this->result['errors'][] = $line.'. satır: '.$message;
        }
    }

    private static function delimiter(string $line): string
    {
        $counts = [';' => substr_count($line, ';'), ',' => substr_count($line, ','), "\t" => substr_count($line, "\t")];
        arsort($counts);

        return (string) array_key_first($counts);
    }

    /** @param list<string> $cells @return list<string>|null başlık satırıysa sütun anahtarları */
    private static function header(array $cells): ?array
    {
        $out = [];
        foreach ($cells as $cell) {
            $folded = Addresses::fold($cell);
            $key = null;
            foreach (self::HEADERS as $k => $names) {
                if (in_array($folded, $names, true)) {
                    $key = $k;
                }
            }
            if ($key === null) {
                return null;
            }
            $out[] = $key;
        }

        return in_array('district', $out, true) && in_array('neighborhood', $out, true) ? $out : null;
    }
}
