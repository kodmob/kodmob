<?php

namespace App\Modules\Addresses;

use App\Core\Activity\Activity;
use App\Core\Exceptions\DomainException;
use App\Core\Exceptions\ValidationException;
use App\Core\Http\Controller;
use App\Core\Http\Field;
use App\Core\Http\Middleware\Bounded;
use App\Core\Http\Schema;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * Adresler (1.7). Herkese açık, yalnızca okuma (seçici; tarayıcı önbelleğe alır):
 *
 *   GET /addresses/provinces                          { items: [{ id, name }] }
 *   GET /addresses/provinces/{id}/districts           { items: [{ id, name }] }
 *   GET /addresses/districts/{id}/neighborhoods       { district: { id, name, province }, items: [{ name, default, added }] }
 *   GET /addresses/districts/{id}/streets?neighborhood=…   { items: [{ name, default, added }] }
 *
 * Mahalle ve sokak listeleri `q` ile süzülür (adın içinde, büyük / küçük harf ayrımsız) ve en çok 500 satırdır.
 *
 * Yönetim (`km_manage_addresses`):
 *
 *   GET    /admin/addresses/districts/{id}            { district, neighborhoods: [{ name, default, added, id, streets }] }
 *   GET    /admin/addresses/districts/{id}/streets?neighborhood=…   { items: [{ name, default, added, id }] }
 *   POST   /admin/addresses/neighborhoods             { district, name }
 *   POST   /admin/addresses/streets                   { district, neighborhood, name }
 *   DELETE /admin/addresses/neighborhoods/{id}        (sokaklarıyla)
 *   DELETE /admin/addresses/streets/{id}
 *   POST   /admin/addresses/import                    dosya (`file`, CSV ya da .csv.gz) ya da { csv } → özet
 *   GET    /admin/addresses/export?district=&all=1    CSV
 */
final class AddressesController extends Controller
{
    public function provinces(): JsonResponse
    {
        return $this->cached(['items' => Addresses::provinces()], 86400);
    }

    public function districts(int $id): JsonResponse
    {
        Addresses::province($id) ?? throw new DomainException('km_not_found', 'İl bulunamadı.', 404);

        return $this->cached(['items' => Addresses::districts($id)], 86400);
    }

    public function neighborhoods(Request $request, int $id): JsonResponse
    {
        $district = Addresses::district($id) ?? throw new DomainException('km_not_found', 'İlçe bulunamadı.', 404);

        return $this->cached(['district' => $district, 'items' => self::limit(Addresses::neighborhoods($id), $request)], 300);
    }

    public function streets(Request $request, int $id): JsonResponse
    {
        Addresses::district($id) ?? throw new DomainException('km_not_found', 'İlçe bulunamadı.', 404);

        return $this->cached(['items' => self::limit(Addresses::streets($id, (string) $request->query('neighborhood', '')), $request)], 300);
    }

    // ------------------------------------------------------------ yönetim

    public function district(Request $request, int $id): array
    {
        $district = Addresses::district($id) ?? throw new DomainException('km_not_found', 'İlçe bulunamadı.', 404);
        $ids = DB::table(Addresses::NEIGHBORHOODS)->where('district_id', $id)->pluck('id', 'name')->mapWithKeys(static fn ($v, $k) => [Addresses::fold((string) $k) => (int) $v]);
        $counts = DB::table(Addresses::STREETS)->where('district_id', $id)->groupBy('neighborhood')->selectRaw('neighborhood, count(*) as n')->pluck('n', 'neighborhood')
            ->mapWithKeys(static fn ($v, $k) => [Addresses::fold((string) $k) => (int) $v]);

        return [
            'district' => $district + ['province_name' => Addresses::province($district['province'])['name'] ?? ''],
            'neighborhoods' => array_map(static fn ($n) => $n + [
                'id' => $ids[Addresses::fold($n['name'])] ?? null, 'streets' => $counts[Addresses::fold($n['name'])] ?? 0,
            ], self::limit(Addresses::neighborhoods($id), $request)),
        ];
    }

    public function districtStreets(Request $request, int $id): array
    {
        Addresses::district($id) ?? throw new DomainException('km_not_found', 'İlçe bulunamadı.', 404);
        $neighborhood = Addresses::canonical($id, (string) $request->query('neighborhood', ''));
        $ids = DB::table(Addresses::STREETS)->where('district_id', $id)->where('neighborhood', $neighborhood)->pluck('id', 'name')
            ->mapWithKeys(static fn ($v, $k) => [Addresses::fold((string) $k) => (int) $v]);

        return ['items' => array_map(static fn ($s) => $s + ['id' => $ids[Addresses::fold($s['name'])] ?? null], self::limit(Addresses::streets($id, $neighborhood), $request))];
    }

    public function storeNeighborhood(Request $request): JsonResponse
    {
        $body = self::neighborhoodSchema()->validate($this->input($request));
        Addresses::district($body['district']) ?? throw ValidationException::field('district', 'İlçe seçin.');
        if (! Addresses::addNeighborhood($body['district'], $body['name'])) {
            throw ValidationException::field('name', 'Bu mahalle bu ilçede zaten var.');
        }
        Activity::subject('address', $body['district'], $body['name']);

        return $this->created(['name' => Addresses::clean($body['name'])]);
    }

    public function storeStreet(Request $request): JsonResponse
    {
        $body = self::streetSchema()->validate($this->input($request));
        Addresses::district($body['district']) ?? throw ValidationException::field('district', 'İlçe seçin.');
        if (! Addresses::addStreet($body['district'], $body['neighborhood'], $body['name'])) {
            throw ValidationException::field('name', 'Bu cadde / sokak bu mahallede zaten var.');
        }
        Activity::subject('address', $body['district'], Addresses::clean($body['neighborhood']).' · '.Addresses::clean($body['name']));

        return $this->created(['name' => Addresses::clean($body['name'])]);
    }

    public function destroyNeighborhood(int $id): Response
    {
        $row = DB::table(Addresses::NEIGHBORHOODS)->where('id', $id)->first() ?? throw new DomainException('km_not_found', 'Mahalle bulunamadı.', 404);
        DB::transaction(static function () use ($row) {
            DB::table(Addresses::STREETS)->where('district_id', $row->district_id)->where('neighborhood', $row->name)->delete();
            DB::table(Addresses::NEIGHBORHOODS)->where('id', $row->id)->delete();
        });
        Activity::subject('address', (int) $row->district_id, (string) $row->name);

        return $this->noContent();
    }

    public function destroyStreet(int $id): Response
    {
        $row = DB::table(Addresses::STREETS)->where('id', $id)->first() ?? throw new DomainException('km_not_found', 'Cadde / sokak bulunamadı.', 404);
        DB::table(Addresses::STREETS)->where('id', $id)->delete();
        Activity::subject('address', (int) $row->district_id, $row->neighborhood.' · '.$row->name);

        return $this->noContent();
    }

    public function import(Request $request): array
    {
        $file = $request->file('file');
        $csv = $file ? (string) file_get_contents($file->getRealPath()) : (string) ($this->input($request)['csv'] ?? '');
        if (trim($csv) === '') {
            throw ValidationException::field('file', 'CSV dosyası boş.');
        }
        $result = AddressTransfer::importCsv($csv);
        Activity::subject('address', 0, 'CSV');
        Activity::with(['neighborhoods' => $result['neighborhoods'], 'streets' => $result['streets'], 'errors' => count($result['errors']), 'fields' => []]);

        return $result;
    }

    public function export(Request $request): Response
    {
        $district = $request->integer('district') ?: null;

        return $this->csv('adresler'.($district ? '-'.$district : '').'.csv', AddressTransfer::COLUMNS, (static function () use ($district, $request) {
            foreach (AddressTransfer::export($district, $request->boolean('all')) as $row) {
                yield ['province' => $row['il'], 'district' => $row['ilce'], 'neighborhood' => $row['mahalle'], 'street' => $row['sokak']];
            }
        })());
    }

    public static function neighborhoodSchema(): Schema
    {
        return Schema::object([
            'district' => Field::integer('İlçe seçin.')->min(1)->describe('İlçe kimliği (GET /addresses/provinces/{id}/districts).'),
            'name' => Field::string('Mahallenin adını yazın (en çok 150 karakter).')->min(1)->max(Addresses::MAX_NAME)->describe('Mahallenin adı.'),
        ]);
    }

    public static function streetSchema(): Schema
    {
        return Schema::object([
            'district' => Field::integer('İlçe seçin.')->min(1)->describe('İlçe kimliği.'),
            'neighborhood' => Field::string('Mahalle seçin.')->min(1)->max(Addresses::MAX_NAME)->describe('Mahallenin adı (yoksa o da eklenir).'),
            'name' => Field::string('Caddenin / sokağın adını yazın (en çok 150 karakter).')->min(1)->max(Addresses::MAX_NAME)->describe('Cadde ya da sokağın adı.'),
        ]);
    }

    /**
     * `q` ile süzer (adın içinde), en çok Bounded::MAX satır; varsayılan satır süzgeçte de kalır.
     *
     * @param  list<array{name:string,default:bool}>  $items
     * @return list<array{name:string,default:bool}>
     */
    private static function limit(array $items, Request $request): array
    {
        $q = Addresses::fold((string) $request->query('q', ''));
        if ($q !== '') {
            $items = array_values(array_filter($items, static fn ($i) => $i['default'] || str_contains(Addresses::fold($i['name']), $q)));
        }

        return array_slice($items, 0, Bounded::MAX);
    }

    /** Herkese açık liste: tarayıcı ve ara sunucu önbelleğe alır. */
    private function cached(array $body, int $seconds): JsonResponse
    {
        return response()->json($body)->header('Cache-Control', 'public, max-age='.$seconds);
    }
}
