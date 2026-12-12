<?php

namespace App\Core\Content;

use App\Core\Support\Clock;
use App\Core\Support\Text;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * `contents` tablosu: içerik türlerinin kayıtları (`type` = km_project, km_service…). Silinen kayıt çöpe gider
 * (`deleted_at`).
 *
 * Okuma: tek kayıt kimlikle (`find`), birkaç kayıt kimliklerle (`many`; sayfalı liste ContentIndex'ten kimlik
 * alır), türün bütünü yalnızca gerektiğinde (`all`: panel listesi, yedek, site haritası). Okunanlar istek
 * boyunca bellekte; her yazma belleği bırakır ve dil indeksini (ContentIndex) eşitler.
 */
final class ContentRepository
{
    /** @var array<string,list<Record>> tür → bütün kayıtları */
    private static array $cache = [];

    /** @var array<int,Record|null> kimlik → kayıt (çöpteyse null) */
    private static array $rows = [];

    /** @return list<Record> sıraya göre (position, sonra yeniden eskiye) */
    public static function all(string $type, bool $publishedOnly): array
    {
        self::$cache[$type] ??= DB::table('contents')
            ->where('type', $type)
            ->whereNull('deleted_at')
            ->orderBy('position')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn ($row) => Record::fromRow((array) $row))
            ->all();

        return $publishedOnly
            ? array_values(array_filter(self::$cache[$type], static fn (Record $r) => $r->status === 'publish'))
            : self::$cache[$type];
    }

    public static function find(int $id, string $type): ?Record
    {
        if (isset(self::$cache[$type])) {
            foreach (self::$cache[$type] as $record) {
                if ($record->id === $id) {
                    return $record;
                }
            }

            return null;
        }
        if (! array_key_exists($id, self::$rows)) {
            self::load([$id]);
        }
        $record = self::$rows[$id] ?? null;

        return $record !== null && $record->type === $type ? $record : null;
    }

    /**
     * Kimliklerle kayıtlar, verilen sırayla (bulunmayan ve başka türdeki atlanır).
     *
     * @param  list<int>  $ids
     * @return list<Record>
     */
    public static function many(string $type, array $ids): array
    {
        self::load(array_values(array_filter($ids, static fn (int $id) => ! array_key_exists($id, self::$rows))));
        $out = [];
        foreach ($ids as $id) {
            $record = self::$rows[$id] ?? null;
            if ($record !== null && $record->type === $type) {
                $out[] = $record;
            }
        }

        return $out;
    }

    public static function exists(int $id, string $type): bool
    {
        return $type !== '' && self::find($id, $type) !== null;
    }

    /** @param  array<string,mixed>  $columns  sahip, yayın ve bitiş anı (owner_type, owner_id, published_at, expires_at) */
    public static function insert(string $type, string $status, int $position, string $title, array $data, ?string $createdAt = null, array $columns = []): int
    {
        $now = Clock::now();
        $id = (int) DB::table('contents')->insertGetId($columns + [
            'type' => $type,
            'status' => $status,
            'position' => $position,
            'title' => mb_substr($title, 0, 190),
            'data' => Text::json($data),
            'created_at' => $createdAt ?? $now,
            'updated_at' => $now,
        ]);
        self::forget($type);
        self::reindex($id);

        return $id;
    }

    public static function update(int $id, string $type, array $values): void
    {
        if (isset($values['data'])) {
            $values['data'] = Text::json($values['data']);
        }
        if (isset($values['title'])) {
            $values['title'] = mb_substr($values['title'], 0, 190);
        }
        DB::table('contents')->where('id', $id)->where('type', $type)->update($values + ['updated_at' => Clock::now()]);
        self::forget($type);
        if (array_keys($values) === ['position']) {
            ContentIndex::position($id, (int) $values['position']);
        } else {
            self::reindex($id);
        }
    }

    /** Çöpe taşır. */
    public static function trash(int $id, string $type): void
    {
        DB::table('contents')->where('id', $id)->where('type', $type)->update(['deleted_at' => Clock::now(), 'deleted_by' => Auth::id()]);
        self::forget($type);
        ContentIndex::remove($id);
    }

    /** Çöpten geri alır (Silinenler). */
    public static function untrash(int $id, string $type): bool
    {
        $done = DB::table('contents')->where('id', $id)->where('type', $type)->whereNotNull('deleted_at')->update(['deleted_at' => null, 'deleted_by' => null]);
        self::forget($type);
        if ($done === 1) {
            self::reindex($id);
        }

        return $done === 1;
    }

    /**
     * Bir sahibin bu türdeki kayıtları (yeniden eskiye; çöptekiler yok): üyenin "Kayıtlarım"ı.
     *
     * @return list<Record>
     */
    public static function owned(string $type, string $ownerType, int $ownerId, int $limit = 200, int $offset = 0): array
    {
        return DB::table('contents')->where('owner_type', $ownerType)->where('owner_id', $ownerId)->where('type', $type)->whereNull('deleted_at')
            ->orderByDesc('id')->limit($limit)->offset($offset)->get()->map(static fn ($row) => Record::fromRow((array) $row))->all();
    }

    /** Bir sahibin bu türdeki kayıt sayısı (çöptekiler yok). */
    public static function ownedCount(string $type, string $ownerType, int $ownerId): int
    {
        return DB::table('contents')->where('owner_type', $ownerType)->where('owner_id', $ownerId)->where('type', $type)->whereNull('deleted_at')->count();
    }

    /** Bir sahibin bu türde yayında ya da onay bekleyen kayıt sayısı (üyenin kotası). */
    public static function ownedActive(string $type, string $ownerType, int $ownerId): int
    {
        return DB::table('contents')->where('owner_type', $ownerType)->where('owner_id', $ownerId)->where('type', $type)->whereNull('deleted_at')
            ->whereIn('status', ['publish', 'pending'])->count();
    }

    /**
     * Süresi dolan yayındaki kayıtlar: türlerine göre kimlikleri (ContentLifecycle durumlarını `expired` yapar).
     *
     * @return array<string,list<int>>
     */
    public static function expiring(string $now, int $limit = 500): array
    {
        $out = [];
        foreach (DB::table('contents')->where('status', 'publish')->whereNotNull('expires_at')->where('expires_at', '<=', $now)->whereNull('deleted_at')
            ->orderBy('expires_at')->limit($limit)->get(['id', 'type']) as $row) {
            $out[(string) $row->type][] = (int) $row->id;
        }

        return $out;
    }

    public static function nextPosition(string $type): int
    {
        return 1 + (int) DB::table('contents')->where('type', $type)->whereNull('deleted_at')->max('position');
    }

    public static function forget(?string $type = null): void
    {
        if ($type === null) {
            self::$cache = [];
        } else {
            unset(self::$cache[$type]);
        }
        self::$rows = [];
    }

    /** @param list<int> $ids */
    private static function load(array $ids): void
    {
        if ($ids === []) {
            return;
        }
        foreach ($ids as $id) {
            self::$rows[$id] = null;
        }
        foreach (array_chunk($ids, 500) as $part) {
            foreach (DB::table('contents')->whereIn('id', $part)->whereNull('deleted_at')->get() as $row) {
                self::$rows[(int) $row->id] = Record::fromRow((array) $row);
            }
        }
    }

    /** Yazılan kaydın indeksi (çöpteyse satırları silinir) ve ilişkileri (çöpte de kalır). */
    private static function reindex(int $id): void
    {
        $row = DB::table('contents')->where('id', $id)->first();
        if (! $row) {
            ContentIndex::remove($id);

            return;
        }
        $record = Record::fromRow((array) $row);
        $row->deleted_at === null ? ContentIndex::sync($record) : ContentIndex::remove($id);
        ContentLinks::sync($record);
    }
}
