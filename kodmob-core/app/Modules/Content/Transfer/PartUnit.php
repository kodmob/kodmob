<?php

namespace App\Modules\Content\Transfer;

use App\Core\Database\BackupPart;
use Illuminate\Support\Facades\DB;

/**
 * Bir modülün verisi (`Module::backup()` parçası; her tablosunun doğal anahtarı `keys` ile verilmiş olmalı). Satır
 * anahtarı `tablo|değer|değer`. Kimlik sütunu taşınmaz; tablolar arası bağ (`refs`) karşı satırın anahtarıyla, içeriğe
 * bağ (`contentLinks`) `tür:anahtar` ile, görsel (`mediaLinks`) dosya adıyla. `transferReset` sütunları hedefe aittir:
 * yeni satır o değerle yazılır, var olanda dokunulmaz (karşılaştırmaya da girmez).
 */
final class PartUnit extends Unit
{
    public function __construct(private readonly BackupPart $part) {}

    public function key(): string
    {
        return 'part:'.$this->part->key;
    }

    public function label(): string
    {
        return $this->part->label;
    }

    public function group(): string
    {
        return 'module';
    }

    public function personal(): bool
    {
        return $this->part->personal;
    }

    public function rows(Context $ctx): array
    {
        $rows = [];
        foreach ($this->part->tables as $table) {
            foreach (DB::table($table)->orderBy('id')->get() as $record) {
                $row = (array) $record;
                $out = ['_table' => $table];
                foreach ($row as $column => $value) {
                    if ($column === 'id' || isset($this->part->transferReset[$table][$column])) {
                        continue;
                    }
                    $out[$column] = match (true) {
                        isset($this->part->refs[$table][$column]) => $value ? $this->rowKey($this->part->refs[$table][$column], (int) $value) : '',
                        in_array($column, $this->part->contentLinks[$table] ?? [], true) => $value ? $this->contentRef((int) $value, $ctx) : '',
                        in_array($column, $this->part->mediaLinks[$table] ?? [], true) => $ctx->mediaRef((int) $value),
                        default => $value,
                    };
                }
                $rows[$this->keyOf($table, $row)] = $out;
            }
        }

        return $rows;
    }

    public function write(string $key, array $row, bool $exists, Context $ctx): void
    {
        $table = (string) ($row['_table'] ?? '');
        if (! in_array($table, $this->part->tables, true)) {
            return;
        }
        unset($row['_table']);
        $values = [];
        foreach ($row as $column => $value) {
            $values[$column] = match (true) {
                isset($this->part->refs[$table][$column]) => $value !== '' && $value !== null ? $this->idOf($this->part->refs[$table][$column], (string) $value) : null,
                in_array($column, $this->part->contentLinks[$table] ?? [], true) => $value ? ($ctx->contentId((string) $value) ?: null) : null,
                in_array($column, $this->part->mediaLinks[$table] ?? [], true) => $ctx->mediaId((string) $value),
                default => $value,
            };
        }
        $where = array_intersect_key($values, array_flip($this->part->keys[$table]));
        if ($exists && DB::table($table)->where($where)->exists()) {
            DB::table($table)->where($where)->update($values);
        } else {
            DB::table($table)->insert($values + ($this->part->transferReset[$table] ?? []));
        }
    }

    /**
     * `tablo|["değer",…]`: anahtar sütunlarının değerleri; anahtar sütunu başka tabloya bağsa (`refs`) değer o satırın
     * anahtarıdır (iç içe), böylece kimlik değil iki sitede aynı olan değer taşınır.
     */
    private function keyOf(string $table, array $row): string
    {
        $values = array_map(fn ($c) => isset($this->part->refs[$table][$c])
            ? $this->rowKey($this->part->refs[$table][$c], (int) ($row[$c] ?? 0))
            : (string) ($row[$c] ?? ''), $this->part->keys[$table]);

        return $table.'|'.json_encode($values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function rowKey(string $table, int $id): string
    {
        $row = $id > 0 ? DB::table($table)->where('id', $id)->first() : null;

        return $row ? $this->keyOf($table, (array) $row) : '';
    }

    private function idOf(string $table, string $key): ?int
    {
        $values = json_decode((string) substr($key, strlen($table) + 1), true);
        if (! str_starts_with($key, $table.'|') || ! is_array($values)) {
            return null;
        }
        $where = [];
        foreach ($this->part->keys[$table] as $i => $column) {
            $value = (string) ($values[$i] ?? '');
            $where[$column] = isset($this->part->refs[$table][$column]) ? $this->idOf($this->part->refs[$table][$column], $value) : $value;
        }
        $id = DB::table($table)->where($where)->value('id');

        return $id !== null ? (int) $id : null;
    }

    private function contentRef(int $id, Context $ctx): string
    {
        $type = (string) DB::table('contents')->where('id', $id)->value('type');

        return $type !== '' ? $ctx->contentRef($type, $id) : '';
    }
}
