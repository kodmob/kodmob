<?php

namespace App\Core\Http;

use App\Core\Exceptions\ValidationException;
use Illuminate\Database\Query\Builder;

/**
 * Kronolojik akışın bir dilimi (keyset): `{ items, next }`. `next` bir sonraki dilimin imleci (`?cursor=`), son dilimde
 * null. Sayfa numarası yok: araya yeni satır girse de dilimler kaymaz, derin sayfada OFFSET taraması olmaz.
 *
 *   CursorResult::fromQuery($query, CursorQuery::fromRequest($request), ['p.id' => 'desc'], fn ($row) => [...])
 *
 * Sıralama sütunları düz sütun olmalı (ifade değil), boş (NULL) değer taşımamalı; sonuncusu benzersiz (kimlik). Satırda
 * sütunun değeri noktadan sonraki adıyla okunur (`p.id` → `id`): sorgu o adla seçmelidir.
 */
final class CursorResult
{
    /**
     * @param  array<string,'asc'|'desc'>  $order  sütun => yön (sırayla)
     * @param  (callable(object):array<string,mixed>)|null  $map  satırın yanıttaki biçimi
     * @return array{items:list<mixed>,next:?string}
     */
    public static function fromQuery(Builder $query, CursorQuery $cursor, array $order, ?callable $map = null): array
    {
        $columns = array_keys($order);
        if ($cursor->after !== null) {
            if (count($cursor->after) !== count($columns)) {
                throw ValidationException::field('cursor', 'Geçersiz imleç.');
            }
            // (a < x) OR (a = x AND b < y) OR (a = x AND b = y AND id < z): sütun başına yönüne göre.
            $query->where(static function (Builder $q) use ($columns, $order, $cursor) {
                foreach ($columns as $i => $column) {
                    $q->orWhere(static function (Builder $w) use ($columns, $order, $cursor, $i, $column) {
                        for ($j = 0; $j < $i; $j++) {
                            $w->where($columns[$j], '=', $cursor->after[$j]);
                        }
                        $w->where($column, $order[$column] === 'asc' ? '>' : '<', $cursor->after[$i]);
                    });
                }
            });
        }
        foreach ($order as $column => $direction) {
            $query->orderBy($column, $direction === 'asc' ? 'asc' : 'desc');
        }
        $rows = $query->limit($cursor->limit + 1)->get();
        $next = null;
        if ($rows->count() > $cursor->limit) {
            $rows = $rows->take($cursor->limit);
            $last = $rows->last();
            $next = CursorQuery::encode(array_map(static function (string $column) use ($last) {
                $value = $last->{substr($column, (int) strrpos('.'.$column, '.'))} ?? null;

                return is_scalar($value) || $value === null ? $value : (string) $value;
            }, $columns));
        }

        return ['items' => ($map ? $rows->map($map) : $rows)->values()->all(), 'next' => $next];
    }
}
