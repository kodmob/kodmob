<?php

namespace App\Core\Http;

use App\Core\Database\Sql;
use App\Core\Support\Text;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use JsonSerializable;

/**
 * Liste yanıtı: `{ items, total, totals, facets, page, per_page, pages }`.
 *
 * - `totals`: filtreye uyan **bütün** kayıtların toplamları (yalnızca bu sayfanın değil).
 * - `facets`: sekme sayıları, ör. `{ status: { new: 12, read: 3 } }`. Sayılar o
 *   sekmenin kendi filtresi hariç tutularak hesaplanır; bir sekme seçiliyken
 *   diğer sekmelerin sayısı da görünür.
 */
final class ListResult implements JsonSerializable
{
    /**
     * @param  list<array<string,mixed>|object>  $items  fromQuery'nin satırları stdClass (`->map()` biçimler)
     * @param  array<string,int|float>  $totals
     * @param  array<string,array<string,int>>  $facets
     */
    public function __construct(
        public readonly array $items,
        public readonly int $total,
        public readonly ListQuery $query,
        public readonly array $totals = [],
        public readonly array $facets = []
    ) {}

    /**
     * Bellekte hesaplanan liste (rapor: SEO denetimi, bağlantı denetimi; kaynağı tablo değil) için sayfa. Anlam ön
     * yüzün `localSource`'u ile aynı: süzgeç yalnızca `$facets` ve `$filters` alanlarında (değer dizi ya da virgüllü
     * metin: IN), `q` `$search` alanlarında (büyük/küçük harf ve aksan duyarsız, her sözcük), sekme sayıları süzgecin
     * kendisi hariç. Sıralama `$sortable` alanlarında (bilinmeyen 422). Kaynak tablo ise TableRepository kullanın.
     *
     * @param  list<array<string,mixed>>  $rows
     * @param  list<string>  $search
     * @param  list<string>  $facets
     * @param  list<string>  $sortable
     * @param  list<string>  $filters
     */
    public static function fromRows(array $rows, ListQuery $query, array $search = [], array $facets = [], array $sortable = [], ?string $defaultSort = null, string $defaultOrder = 'desc', array $filters = []): self
    {
        $query->assertSortable($sortable);
        $wanted = [];
        foreach ([...$facets, ...$filters] as $key) {
            $value = $query->filter($key);
            $list = array_values(array_filter(array_map('strval', is_array($value) ? $value : explode(',', (string) $value)), static fn ($v) => $v !== ''));
            if ($list !== []) {
                $wanted[$key] = $list;
            }
        }
        $words = $query->search === '' ? [] : explode('-', Text::slug($query->search));
        $text = static fn (array $row): string => ' '.str_replace('-', ' ', Text::slug(implode(' ', array_map(static fn ($k) => is_scalar($row[$k] ?? null) ? (string) $row[$k] : '', $search)))).' ';
        $match = static function (array $row, ?string $skip = null) use ($wanted, $words, $text): bool {
            foreach ($wanted as $key => $list) {
                if ($key !== $skip && ! in_array((string) (is_bool($row[$key] ?? null) ? (int) $row[$key] : ($row[$key] ?? '')), $list, true)) {
                    return false;
                }
            }
            if ($words !== []) {
                $hay = $text($row);
                foreach ($words as $word) {
                    if ($word !== '' && ! str_contains($hay, ' '.$word)) {
                        return false;
                    }
                }
            }

            return true;
        };
        $found = array_values(array_filter($rows, static fn (array $row) => $match($row)));
        $sort = $query->sort ?? $defaultSort;
        if ($sort !== null) {
            $desc = ($query->sort === null ? $defaultOrder : $query->order) === 'desc';
            usort($found, static function (array $a, array $b) use ($sort, $desc): int {
                [$x, $y] = [$a[$sort] ?? null, $b[$sort] ?? null];
                $cmp = is_numeric($x) && is_numeric($y) ? $x <=> $y : strcmp(Text::slug((string) $x), Text::slug((string) $y));

                return $desc ? -$cmp : $cmp;
            });
        }
        $counts = [];
        foreach ($facets as $key) {
            foreach ($rows as $row) {
                if ($match($row, $key)) {
                    $value = (string) (is_bool($row[$key] ?? null) ? (int) $row[$key] : ($row[$key] ?? ''));
                    $counts[$key][$value] = ($counts[$key][$value] ?? 0) + 1;
                }
            }
        }

        return new self(array_slice($found, $query->offset(), $query->perPage), count($found), $query, [], $counts);
    }

    /**
     * SQL sorgusundan sayfa. `$base` her çağrıda süzgeçsiz temel sorguyu kurar (tablo, birleşimler, kapsam, seçilen
     * sütunlar); `q` `$search` sütunlarında aranır, `$facets` (süzgeç anahtarı => sütun ya da geliştiricinin yazdığı
     * SQL ifadesi) hem süzer hem sayar (bir sekmenin sayısı kendi süzgeci hariç), sıralama `$sorts` (anahtar => sütun ya
     * da `DB::raw` ifadesi) beyaz listesinden; bilinmeyen 422. Eşit sıralar `$key` ile kararlı; `$sums` (ad => sütun) süzgece uyan bütün
     * satırların toplamı (`totals`). Satırlar stdClass döner: `->map()` ile biçimlenir.
     *
     * @param  callable():Builder  $base
     * @param  array<string,string|Expression>  $sorts
     * @param  list<string>  $search
     * @param  array<string,string>  $facets
     * @param  array<string,string>  $sums
     */
    public static function fromQuery(callable $base, ListQuery $query, array $sorts, string $defaultSort, array $search = [], array $facets = [], string $defaultOrder = 'desc', string $key = 'id', array $sums = []): self
    {
        $query->assertSortable(array_keys($sorts));
        $build = static function (?string $skip = null) use ($base, $query, $search, $facets): Builder {
            $q = $base();
            if ($query->search !== '' && $search) {
                $like = Sql::pattern($query->search);
                $q->where(static function ($w) use ($search, $like) {
                    foreach ($search as $column) {
                        $w->orWhereRaw(Sql::like($column), [$like]);
                    }
                });
            }
            foreach ($facets as $name => $column) {
                $value = $query->filter($name);
                if ($name !== $skip && $value !== null && $value !== '' && $value !== []) {
                    $q->whereIn(DB::raw($column), is_array($value) ? $value : explode(',', $value));
                }
            }

            return $q;
        };
        $sort = $query->sort ?? $defaultSort;
        $order = $query->sort === null ? $defaultOrder : $query->order;
        $rows = $build()->orderBy($sorts[$sort], $order)->orderBy($key, $order)
            ->limit($query->perPage)->offset($query->offset())->get()->all();
        $counts = [];
        foreach ($facets as $name => $column) {
            // select(): temel sorgunun sütunları (ör. `s.*`) düşer; yoksa MySQL only_full_group_by GROUP BY'ı reddeder.
            $counts[$name] = $build($name)->reorder()->select(DB::raw($column.' as k'), DB::raw('COUNT(*) as n'))->groupByRaw($column)
                ->pluck('n', 'k')->mapWithKeys(static fn ($n, $k) => [(string) $k => (int) $n])->all();
        }

        $totals = [];
        foreach ($sums as $name => $column) {
            $totals[$name] = (float) $build()->sum($column);
        }

        return new self($rows, $build()->count(), $query, $totals, $counts);
    }

    /** Öğeleri dönüştürür (ör. Entity → API dizisi), sayılar aynı kalır. */
    public function map(callable $fn): self
    {
        return new self(array_map($fn, $this->items), $this->total, $this->query, $this->totals, $this->facets);
    }

    public function toArray(): array
    {
        return [
            'items' => $this->items,
            'total' => $this->total,
            'totals' => (object) $this->totals,
            'facets' => (object) $this->facets,
            'page' => $this->query->page,
            'per_page' => $this->query->perPage,
            'pages' => (int) ceil($this->total / max(1, $this->query->perPage)),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
