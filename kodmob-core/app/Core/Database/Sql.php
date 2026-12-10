<?php

namespace App\Core\Database;

use Illuminate\Database\Connection;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * Veritabanından bağımsız SQL parçaları. Kodmob SQLite, MySQL/MariaDB ve PostgreSQL'de çalışır
 * (testler üçünde: kodmob-frontend `npm run test:db`); sürüme özgü bir şey gerekiyorsa burada toplanır.
 *
 *   ->whereRaw(Sql::like('title'), [Sql::pattern($q)])     büyük/küçük harften bağımsız "içerir"
 *   Sql::search($query, 'content_locales.search', ['elma', 'konya'])   tam metin araması (sözcüklerin hepsi, ön ek)
 */
final class Sql
{
    /**
     * Büyük/küçük harften bağımsız LIKE: MySQL ve SQLite'ta LIKE zaten öyle, PostgreSQL'de ILIKE.
     * Joker karakterler `pattern()` ile kaçırılır (`ESCAPE '!'`).
     */
    public static function like(string $column, ?ConnectionInterface $db = null): string
    {
        $operator = self::driver($db) === 'pgsql' ? 'ILIKE' : 'LIKE';

        return "{$column} {$operator} ? ESCAPE '!'";
    }

    /** "içerir" deseni: % ve _ düz metin sayılır. */
    public static function pattern(string $value): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value).'%';
    }

    /**
     * Tam metin araması: sütunda sözcüklerin hepsi geçer (ön ek: "elm" → "elma"). Sözcükler ve sütun aynı biçimde
     * sadeleştirilmiş olmalı (küçük harf, aksansız, a-z0-9; Core\Content\ContentIndex::words). İndeks `fullText()` ile:
     *
     * - MySQL / MariaDB: FULLTEXT, `MATCH … AGAINST` (boolean, `+sözcük*`); 3 harften kısa sözcük (InnoDB'nin en kısa
     *   sözcüğü) LIKE ile;
     * - PostgreSQL: GIN `to_tsvector('simple', …)`, `to_tsquery('simple', 'sözcük:* & …')`;
     * - SQLite: her sözcük LIKE (küçük siteler; indeks yok).
     *
     * @param  list<string>  $words
     */
    public static function search(Builder $query, string $column, array $words): Builder
    {
        $words = array_values(array_unique(array_filter($words, static fn (string $w) => preg_match('/^[a-z0-9]{1,40}$/', $w) === 1)));
        if ($words === []) {
            return $query;
        }
        $like = static function (Builder $query, array $words) use ($column): void {
            foreach ($words as $word) {
                $query->where($column, 'like', '%'.$word.'%');
            }
        };
        switch (self::driver($query->getConnection())) {
            case 'mysql':
            case 'mariadb':
                // InnoDB'nin FULLTEXT dizini commit edilmemiş satırları görmez: açık işlemde (içe aktarım, test) aynı kural
                // LIKE ile (her sözcük geçmeli); işlem dışında dizin.
                if ($query->getConnection()->transactionLevel() > 0) {
                    $like($query, $words);
                    break;
                }
                $long = array_values(array_filter($words, static fn ($w) => strlen($w) >= 3));
                if ($long !== []) {
                    $query->whereRaw("MATCH({$column}) AGAINST(? IN BOOLEAN MODE)", [implode(' ', array_map(static fn ($w) => '+'.$w.'*', $long))]);
                }
                $like($query, array_values(array_diff($words, $long)));
                break;
            case 'pgsql':
                $query->whereRaw("to_tsvector('simple', {$column}) @@ to_tsquery('simple', ?)", [implode(' & ', array_map(static fn ($w) => $w.':*', $words))]);
                break;
            default:
                $like($query, $words);
        }

        return $query;
    }

    /** Tam metin indeksi (MySQL / MariaDB FULLTEXT, PostgreSQL GIN 'simple'); SQLite'ta yok (LIKE). */
    public static function fullText(Blueprint $table, string $column): void
    {
        if (in_array(self::driver(), ['mysql', 'mariadb', 'pgsql'], true)) {
            $table->fullText($column)->language('simple');
        }
    }

    public static function driver(?ConnectionInterface $db = null): string
    {
        return ($db ?? DB::connection())->getDriverName();
    }

    /**
     * Kimliği verilerek yazılan satırlardan sonra (kopyalama, geri yükleme) sayaç en büyük kimliğin üstüne. Yalnızca
     * PostgreSQL'de gerekir; MySQL ve SQLite kendisi alır.
     */
    public static function resetSequence(string $table, ?Connection $db = null): void
    {
        $db ??= DB::connection();
        if (self::driver($db) !== 'pgsql' || ! $db->getSchemaBuilder()->hasColumn($table, 'id')) {
            return;
        }
        $sequence = $db->selectOne('select pg_get_serial_sequence(?, ?) as s', [$table, 'id'])->s ?? null;
        if ($sequence) {
            $db->statement("select setval(?, coalesce((select max(id) from \"{$table}\"), 0) + 1, false)", [$sequence]);
        }
    }
}
