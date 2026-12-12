<?php

namespace App\Core\Content;

use App\Core\Database\Sql;
use App\Core\Http\ListQuery;
use App\Core\Http\ListResult;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * İçerik türünün panel listesi, sayfalı (ContentType::adminPage; `GET /admin/content/{tür}`, `paged`). Süzgeç, arama,
 * sekme sayıları ve sıralama SQL'de (`contents` ve dil indeksi `content_locales`); tam veri (JSON) yalnızca sayfadaki
 * kayıtlar için okunur.
 *
 * - `status`: durum (virgüllü ya da dizi); sekme sayıları (`facets.status`).
 * - `translation`: `stale` (bir dilde kaynak değişmiş), `complete` (yayındaki her dilde yayında), `missing` (diğerleri);
 *   dil indeksinin `state` sütunundan, yayındaki diller (Locales::active) üzerinden (`facets.translation`).
 * - `q`: başlık ya da kaydın herhangi bir dildeki metni (ContentIndex::words, Sql::search).
 * - `sort`: `order` (sitedeki sıra; varsayılan), `title`, `modified`, `expires_at`.
 */
final class ContentList
{
    /** Sıralama anahtarı → sütun. */
    public const SORTS = ['order' => 'c.position', 'title' => 'c.title', 'modified' => 'c.updated_at', 'expires_at' => 'c.expires_at'];

    public const TRANSLATION = ['stale', 'missing', 'complete'];

    /** Sırala kipi (elle sıralanan tür, sürükle-bırak): en çok bu kadar kayıt, yalnızca kimlik + başlık. */
    public const ORDER_MAX = 500;

    /**
     * @param  callable(list<Record>):list<array>  $rows  sayfadaki kayıtların panel satırları
     */
    public static function page(ContentType $type, ListQuery $query, ?int $ownerId, callable $rows): ListResult
    {
        $query->assertSortable(array_keys(self::SORTS));
        $postType = $type->postType();
        foreach (Locales::active() as $locale) {
            ContentIndex::ready($postType, $locale);
        }
        $filtered = static fn (?string $skip = null): Builder => self::filtered($postType, $query, $ownerId, $skip);

        $total = $filtered()->count();
        $sort = self::SORTS[$query->sort ?? 'order'];
        $order = $query->sort === null ? 'asc' : $query->order;
        $ids = $total === 0 ? [] : $filtered()
            ->orderBy($sort, $order)->orderByDesc('c.created_at')->orderByDesc('c.id')
            ->limit($query->perPage)->offset($query->offset())
            ->pluck('c.id')->map(static fn ($id) => (int) $id)->all();

        return new ListResult(
            $rows(ContentRepository::many($postType, $ids)),
            $total,
            $query,
            [],
            ['status' => self::statusCounts($filtered('status')), 'translation' => self::translationCounts($filtered('translation'))],
        );
    }

    /**
     * Sırala kipi: türün bütün kayıtları sırasıyla, yalnızca kimlik + başlık + durum (en çok ORDER_MAX).
     *
     * @return list<array{id:int,title:string,status:string,order:int}>
     */
    public static function order(ContentType $type): array
    {
        return DB::table('contents')->where('type', $type->postType())->whereNull('deleted_at')
            ->orderBy('position')->orderByDesc('created_at')->orderByDesc('id')->limit(self::ORDER_MAX)
            ->get(['id', 'title', 'status', 'position'])
            ->map(static fn ($row) => ['id' => (int) $row->id, 'title' => (string) $row->title ?: '(Başlıksız)', 'status' => (string) $row->status, 'order' => (int) $row->position])
            ->all();
    }

    /** Süzgeçler; `$skip`: sekme sayısı için o süzgeç hariç. */
    private static function filtered(string $postType, ListQuery $query, ?int $ownerId, ?string $skip = null): Builder
    {
        $q = DB::table('contents as c')->where('c.type', $postType)->whereNull('c.deleted_at');
        if ($ownerId !== null) {
            $q->where('c.owner_type', 'user')->where('c.owner_id', $ownerId);
        }
        if ($skip !== 'status' && ($status = self::values($query->filter('status'))) !== []) {
            $q->whereIn('c.status', $status);
        }
        if ($query->search !== '') {
            $words = ContentIndex::words($query->search);
            $q->where(static function (Builder $w) use ($query, $words) {
                $w->whereRaw(Sql::like('c.title'), [Sql::pattern($query->search)]);
                if ($words !== [] && ContentIndex::searchReady()) {
                    $w->orWhereExists(static fn (Builder $e) => Sql::search($e->from('content_locales as s')->selectRaw('1')->whereColumn('s.content_id', 'c.id'), 's.search', $words));
                }
            });
        }
        $translation = $skip === 'translation' ? null : $query->filter('translation');
        if (is_string($translation) && in_array($translation, self::TRANSLATION, true) && ContentIndex::stateReady()) {
            self::translation($q, $translation);
        }

        return $q;
    }

    private static function translation(Builder $q, string $state): void
    {
        $active = Locales::active();
        $stale = static fn (Builder $e) => $e->from('content_locales as s')->selectRaw('1')->whereColumn('s.content_id', 'c.id')->whereIn('s.locale', $active)->where('s.state', 'stale');
        $open = static fn (Builder $e) => $e->from('content_locales as s')->selectRaw('1')->whereColumn('s.content_id', 'c.id')->whereIn('s.locale', $active)->where('s.state', '<>', 'publish');
        match ($state) {
            'stale' => $q->whereExists($stale),
            'complete' => $q->whereNotExists($open),
            default => $q->whereNotExists($stale)->whereExists($open),
        };
    }

    /** @return array<string,int> */
    private static function statusCounts(Builder $q): array
    {
        return $q->groupBy('c.status')->selectRaw('c.status as k, COUNT(*) as n')->pluck('n', 'k')->map(static fn ($n) => (int) $n)->all();
    }

    /** @return array<string,int> */
    private static function translationCounts(Builder $q): array
    {
        if (! ContentIndex::stateReady()) {
            return [];
        }
        $out = [];
        foreach (self::TRANSLATION as $state) {
            $part = clone $q;
            self::translation($part, $state);
            $out[$state] = $part->count();
        }

        return $out;
    }

    /** @return list<string> */
    private static function values(string|array|null $value): array
    {
        $list = is_array($value) ? $value : explode(',', (string) $value);

        return array_values(array_filter(array_map('trim', $list), static fn ($v) => $v !== ''));
    }
}
