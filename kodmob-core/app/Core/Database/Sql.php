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
        $db ??= DB::connection();

        return $db instanceof Connection ? $db->getDriverName() : '';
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

    /**
     * Başka tablolardan verilen tablolara giden yabancı anahtarlar, tek sorguda (Laravel'in tablo başına sorgusu
     * MySQL'in information_schema'sında tablo başına saniyeler sürer; migration paylaşımlı hostingte süreye takılır).
     * Adlar öneksiz; verilen tabloların kendi aralarındaki bağlar dönmez.
     *
     * @param  list<string>  $tables
     * @return list<array{table:string,name:string,columns:list<string>}>
     */
    public static function foreignKeysTo(array $tables, ?Connection $db = null): array
    {
        $db ??= DB::connection();
        $prefix = $db->getTablePrefix();
        $targets = array_map(static fn (string $t) => $prefix.$t, $tables);
        if ($targets === []) {
            return [];
        }
        $in = implode(', ', array_fill(0, count($targets), '?'));
        $rows = match (self::driver($db)) {
            'mysql', 'mariadb' => $db->select(
                "SELECT TABLE_NAME AS t, CONSTRAINT_NAME AS n, COLUMN_NAME AS c FROM information_schema.KEY_COLUMN_USAGE
                 WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IN ({$in}) ORDER BY TABLE_NAME, CONSTRAINT_NAME, ORDINAL_POSITION",
                $targets
            ),
            'pgsql' => $db->select(
                "SELECT rel.relname AS t, con.conname AS n, att.attname AS c
                 FROM pg_constraint con
                 JOIN pg_class rel ON rel.oid = con.conrelid
                 JOIN pg_class ref ON ref.oid = con.confrelid
                 JOIN pg_namespace ns ON ns.oid = rel.relnamespace AND ns.nspname = current_schema()
                 CROSS JOIN LATERAL unnest(con.conkey) WITH ORDINALITY AS k(attnum, pos)
                 JOIN pg_attribute att ON att.attrelid = con.conrelid AND att.attnum = k.attnum
                 WHERE con.contype = 'f' AND ref.relname IN ({$in}) ORDER BY rel.relname, con.conname, k.pos",
                $targets
            ),
            default => self::sqliteForeignKeysTo($db, $targets),
        };
        $keys = [];
        foreach ($rows as $row) {
            $table = (string) $row->t;
            if (in_array($table, $targets, true) || ! str_starts_with($table, $prefix)) {
                continue;
            }
            $id = $table."\0".$row->n;
            $keys[$id] ??= ['table' => substr($table, strlen($prefix)), 'name' => (string) $row->n, 'columns' => []];
            $keys[$id]['columns'][] = (string) $row->c;
        }

        return array_values($keys);
    }

    /**
     * SQLite: tablo başına (hızlı); bağın adı yok, sütunlarıyla kaldırılır.
     *
     * @param  list<string>  $targets
     * @return list<object{t:string,n:string,c:string}>
     */
    private static function sqliteForeignKeysTo(Connection $db, array $targets): array
    {
        $rows = [];
        foreach ($db->getSchemaBuilder()->getTables() as $info) {
            foreach ($db->select('PRAGMA foreign_key_list('.$db->getQueryGrammar()->wrap($info['name']).')') as $fk) {
                if (in_array($fk->table, $targets, true)) {
                    $rows[] = (object) ['t' => $info['name'], 'n' => $info['name'].'#'.$fk->id, 'c' => $fk->from];
                }
            }
        }

        return $rows;
    }
}
