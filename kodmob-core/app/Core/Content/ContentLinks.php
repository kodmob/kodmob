<?php

namespace App\Core\Content;

use App\Modules\Media\MediaLibrary;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kayıtların ilişkileri (`content_links`): kaydın başka kayda (`post` alanı: teklif → ilan, üst kategori) ve kitaplıktaki
 * görsellere (`image`, `gallery`, tablo sütunundaki görsel, metindeki `<img>`) bağları. Kategori bağları ayrı
 * (`content_terms`, ContentIndex).
 *
 * Kaynak `contents.data`'dır; satırlar her yazmada ondan türetilir (ContentRepository). Çöpteki kaydın bağları kalır:
 * görsel "kullanılıyor" sayılır, geri alınan kaydın görseli silinmiş olmasın. Kalıcı silmede yabancı anahtarla gider.
 * Bağlanılan kayıt / görsel silinince satır kalır; ters sorgu bağlayan kaydı okur.
 */
final class ContentLinks
{
    public const CONTENT = 'content';

    public const MEDIA = 'media';

    private const TABLE = 'content_links';

    /** @var array<string,bool> bağlantı → tablo var mı (yükseltmede önceki migration'lar kayıt yazarken henüz yok) */
    private static array $ready = [];

    /**
     * Kaydın bağları yeniden yazılır. Türü bilinmeyen kaydın (modülü kapalı) bağlarına dokunulmaz: alanlarını bilmeden
     * silmek görsellerini "kullanılmıyor" gösterirdi.
     */
    public static function sync(Record $record): void
    {
        $type = Types::forPostType($record->type);
        if ($type === null || ! self::ready()) {
            return;
        }
        DB::table(self::TABLE)->where('content_id', $record->id)->delete();
        if ($rows = self::rows($type, $record)) {
            DB::table(self::TABLE)->insert($rows);
        }
    }

    /** Türün (verilmezse bilinen hepsinin) bağları baştan; çöptekiler de. */
    public static function rebuild(?string $postType = null): int
    {
        self::$ready = [];
        if (! self::ready()) {
            return 0;
        }
        $count = 0;
        DB::transaction(static function () use ($postType, &$count) {
            $query = DB::table('contents');
            if ($postType !== null) {
                $query->where('type', $postType);
            }
            $query->orderBy('id')->chunk(500, static function ($rows) use (&$count) {
                $batch = [];
                $ids = [];
                foreach ($rows as $row) {
                    $record = Record::fromRow((array) $row);
                    if ($type = Types::forPostType($record->type)) {
                        array_push($batch, ...self::rows($type, $record));
                        $ids[] = $record->id;
                        $count++;
                    }
                }
                if ($ids !== []) {
                    DB::table(self::TABLE)->whereIn('content_id', $ids)->delete();
                }
                foreach (array_chunk($batch, 300) as $part) {
                    DB::table(self::TABLE)->insert($part);
                }
            });
        });

        return $count;
    }

    /**
     * Bir türün, bir alanıyla verilen kayda bağlanan kayıtları (yeniden eskiye; çöptekiler yok): "bu ilanın teklifleri".
     *
     * @return list<int>
     */
    public static function linkedTo(string $postType, string $field, int $target, int $limit = 100): array
    {
        return array_map('intval', DB::table(self::TABLE)
            ->join('contents', 'contents.id', '=', self::TABLE.'.content_id')
            ->where(self::TABLE.'.kind', self::CONTENT)->where(self::TABLE.'.target_id', $target)->where(self::TABLE.'.field', $field)
            ->where('contents.type', $postType)->whereNull('contents.deleted_at')
            ->orderByDesc('contents.id')->limit($limit)->pluck('contents.id')->all());
    }

    /**
     * Kayda ya da görsele bağlanan kayıtlar (panel: "nerede kullanılıyor"); çöptekiler de.
     *
     * @return list<array{id:int,type:string,field:string,title:string,status:string,trashed:bool}>
     */
    public static function referrers(string $kind, int $target, int $limit = 50): array
    {
        return DB::table(self::TABLE)->join('contents', 'contents.id', '=', self::TABLE.'.content_id')
            ->where(self::TABLE.'.kind', $kind)->where(self::TABLE.'.target_id', $target)
            ->orderByDesc('contents.id')->limit($limit)
            ->get(['contents.id', 'contents.type', 'contents.title', 'contents.status', 'contents.deleted_at', self::TABLE.'.field'])
            ->map(static fn ($r) => [
                'id' => (int) $r->id, 'type' => (string) $r->type, 'field' => (string) $r->field, 'title' => (string) $r->title,
                'status' => (string) $r->status, 'trashed' => $r->deleted_at !== null,
            ])->all();
    }

    /**
     * Bağlanılan kimliklerden kullanılanlar ve kaç kayıtta (görsel listesindeki sayı).
     *
     * @param  list<int>  $targets
     * @return array<int,int>
     */
    public static function counts(string $kind, array $targets): array
    {
        if ($targets === [] || ! self::ready()) {
            return [];
        }
        $out = [];
        foreach (array_chunk(array_values(array_unique($targets)), 500) as $part) {
            foreach (DB::table(self::TABLE)->where('kind', $kind)->whereIn('target_id', $part)
                ->groupBy('target_id')->selectRaw('target_id, count(distinct content_id) as total')->get() as $row) {
                $out[(int) $row->target_id] = (int) $row->total;
            }
        }

        return $out;
    }

    /** Bağlanılan kimlikler (alt sorgu: yetim görsel). */
    public static function usedQuery(string $kind): Builder
    {
        return DB::table(self::TABLE)->select('target_id')->where('kind', $kind);
    }

    public static function forget(): void
    {
        self::$ready = [];
    }

    private static function ready(): bool
    {
        return self::$ready[DB::getDefaultConnection()] ??= Schema::hasTable(self::TABLE);
    }

    /** @return list<array{content_id:int,field:string,kind:string,target_id:int}> */
    private static function rows(ContentType $type, Record $record): array
    {
        $found = [];
        $html = [];
        foreach ($type->shared() as $name => $field) {
            self::collect($name, $field, $record->data[$name] ?? null, $found, $html);
        }
        foreach ($type->localized() as $name => $field) {
            foreach (Locales::all() as $locale) {
                self::collect($name, $field, $record->data['i18n'][$locale][$name] ?? null, $found, $html);
            }
        }
        foreach ($html as $name => $texts) {
            foreach (MediaLibrary::idsInHtml(implode("\n", $texts)) as $id) {
                $found[$name.'|'.self::MEDIA.'|'.$id] = true;
            }
        }
        $rows = [];
        foreach (array_keys($found) as $key) {
            [$field, $kind, $target] = explode('|', $key);
            $rows[] = ['content_id' => $record->id, 'field' => mb_substr($field, 0, 40), 'kind' => $kind, 'target_id' => (int) $target];
        }

        return $rows;
    }

    /**
     * @param  array<string,true>  $found  "alan|tür|kimlik"
     * @param  array<string,list<string>>  $html  alan → metinler (görselleri toplu çözülür)
     */
    private static function collect(string $name, array $field, mixed $value, array &$found, array &$html): void
    {
        switch ($field['type'] ?? '') {
            case 'post':
                $id = (int) (is_array($value) ? ($value['id'] ?? 0) : $value);
                if ($id > 0) {
                    $found[$name.'|'.self::CONTENT.'|'.$id] = true;
                }
                break;
            case 'image':
            case 'gallery':
                foreach ((array) $value as $one) {
                    $id = (int) (is_array($one) ? ($one['id'] ?? 0) : $one);
                    if ($id > 0) {
                        $found[$name.'|'.self::MEDIA.'|'.$id] = true;
                    }
                }
                break;
            case 'html':
                if (is_string($value) && stripos($value, '<img') !== false) {
                    $html[$name][] = $value;
                }
                break;
            case 'rows':
                foreach ((array) $value as $row) {
                    foreach ((array) ($field['columns'] ?? []) as $column => $definition) {
                        if (is_array($row) && is_array($definition)) {
                            self::collect($name, $definition, $row[$column] ?? null, $found, $html);
                        }
                    }
                }
                break;
        }
    }
}
