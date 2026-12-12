<?php

namespace App\Core\Content;

use App\Core\Database\Sql;
use App\Core\Support\Text;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * İçerik türlerinin indeksi:
 *
 * - dil indeksi (`content_locales`): kayıt × dil başına adres, başlık, sitede görünürlük ve sıra;
 * - kategori bağları (`content_terms`): `terms` alanlarının değerleri;
 * - filtre indeksi (`content_values`): `filter: true` alanlarının değerleri (sayı `num`, metin / seçim / tarih `str`);
 * - arama metni (`content_locales.search`): kaydın o dildeki metni sadeleştirilmiş (ContentType::searchText, words();
 *   sorgu Core\Database\Sql::search);
 * - dil durumu (`content_locales.state`): `publish`, `draft`, `stale` (kaynak değişmiş), `missing` (dil eklenmemiş);
 *   panel listesinin çeviri süzgeci (ContentList).
 *
 * Kaynak `contents.data`'dır; satırlar her yazmada ondan türetilir (ContentRepository çağırır). Adresle bulma,
 * sayfalı, süzülmüş ve sıralanmış liste (ListFilter), kategori sayıları ve adres benzersizliği bu tablolardan, JSON
 * çözmeden. Çöpteki kaydın satırı yoktur.
 *
 * Kendini onarır: bir türün bir dilde hiç satırı yokken kaydı varsa (yükseltmeden sonraki ilk istek, yeni eklenen
 * dil) tür yeniden kurulur (`ensure`). Elle: php artisan kodmob:reindex (alana `filter` eklenince de).
 */
final class ContentIndex
{
    private const TABLE = 'content_locales';

    private const TERMS = 'content_terms';

    private const VALUES = 'content_values';

    /** Filtre alanının türü → indeks sütunu. */
    public const COLUMNS = ['int' => 'num', 'money' => 'num', 'bool' => 'num', 'select' => 'str', 'multiselect' => 'str', 'text' => 'str', 'slug' => 'str', 'url' => 'str', 'date' => 'str'];

    /** @var array<string,true> bu istekte denetlenmiş tür|dil */
    private static array $ensured = [];

    /** @var array<string,bool> bağlantı|tablo → var mı (yükseltmede önceki migration indeksi kurarken sonraki tablolar henüz yok; veritabanı taşımada hedefte de) */
    private static array $tables = [];

    /** Kaydın satırları yeniden yazılır (tür bilinmiyorsa yalnızca silinir). */
    public static function sync(Record $record): void
    {
        self::remove($record->id);
        $type = Types::forPostType($record->type);
        if ($type === null) {
            return;
        }
        DB::table(self::TABLE)->insert(self::rows($type, $record));
        if (($links = self::links($type, $record)) && self::has(self::TERMS)) {
            DB::table(self::TERMS)->insert(self::existing($links));
        }
        if (($values = self::values($type, $record)) && self::has(self::VALUES)) {
            DB::table(self::VALUES)->insert($values);
        }
    }

    public static function remove(int $id): void
    {
        DB::table(self::TABLE)->where('content_id', $id)->delete();
        foreach ([self::TERMS, self::VALUES] as $table) {
            if (self::has($table)) {
                DB::table($table)->where('content_id', $id)->delete();
            }
        }
    }

    /**
     * Arama sözcükleri ve arama metni aynı biçimde: küçük harf, aksansız ("Çiğ Süt" → cig, sut; Arapça önce
     * Text::foldArabic, sonra Latin harfe); en çok `$max` sözcük, metnin ilk `$length` karakterinden.
     *
     * @return list<string>
     */
    public static function words(string $text, int $max = 8, int $length = 300): array
    {
        $words = array_values(array_unique(array_filter(explode('-', Text::slug(Text::foldArabic(mb_substr($text, 0, $length)))), static fn ($w) => $w !== '')));

        return array_slice(array_map(static fn ($w) => substr($w, 0, 40), $words), 0, $max);
    }

    /** Sıra değişti (sürükle-bırak): yalnızca sıra sütunu. */
    public static function position(int $id, int $position): void
    {
        DB::table(self::TABLE)->where('content_id', $id)->update(['position' => $position]);
    }

    /** Türün (verilmezse hepsinin) satırları baştan. */
    public static function rebuild(?string $postType = null): int
    {
        // Tablolar yeniden bakılır: migration'lar sırayla tablo ve sütun ekler (migrate:fresh de aynı istekte siler).
        self::$tables = [];
        $count = 0;
        $extra = array_values(array_filter([self::TERMS, self::VALUES], [self::class, 'has']));
        DB::transaction(function () use ($postType, $extra, &$count) {
            if ($postType === null) {
                foreach ([self::TABLE, ...$extra] as $table) {
                    DB::table($table)->delete();
                }
            } else {
                DB::table(self::TABLE)->where('type', $postType)->delete();
                foreach ($extra as $table) {
                    DB::table($table)->whereIn('content_id', DB::table('contents')->select('id')->where('type', $postType))->delete();
                }
            }
            $query = DB::table('contents')->whereNull('deleted_at');
            if ($postType !== null) {
                $query->where('type', $postType);
            }
            $query->orderBy('id')->chunk(500, function ($rows) use ($extra, &$count) {
                $batch = [];
                $links = [];
                $values = [];
                foreach ($rows as $row) {
                    $record = Record::fromRow((array) $row);
                    if ($type = Types::forPostType($record->type)) {
                        array_push($batch, ...self::rows($type, $record));
                        array_push($links, ...self::links($type, $record));
                        array_push($values, ...self::values($type, $record));
                        $count++;
                    }
                }
                foreach (array_chunk($batch, 200) as $part) {
                    DB::table(self::TABLE)->insert($part);
                }
                foreach (in_array(self::TERMS, $extra, true) ? array_chunk(self::existing($links), 300) : [] as $part) {
                    DB::table(self::TERMS)->insert($part);
                }
                foreach (in_array(self::VALUES, $extra, true) ? array_chunk($values, 250) : [] as $part) {
                    DB::table(self::VALUES)->insert($part);
                }
            });
        });
        self::$ensured = [];

        return $count;
    }

    /** Bu dilde yayındaki kaydın kimliği (adresle); `$visibleOnly: false` taslak da (önizleme). */
    public static function idBySlug(string $postType, string $locale, string $slug, bool $visibleOnly = true): ?int
    {
        self::ensure($postType, $locale);
        $query = DB::table(self::TABLE)->where('type', $postType)->where('locale', $locale)->where('slug', $slug);
        $id = self::ordered($visibleOnly ? $query->where('visible', true) : $query)->value('content_id');

        return $id !== null ? (int) $id : null;
    }

    /** Adres başka bir dilde yayındaki kayda mı ait (404'te doğru dile yönlendirme). */
    public static function idBySlugElsewhere(string $postType, string $locale, string $slug): ?int
    {
        self::ensure($postType, $locale);
        $id = self::ordered(DB::table(self::TABLE)->where('type', $postType)->where('locale', '<>', $locale)->where('slug', $slug)->where('visible', true))->value('content_id');

        return $id !== null ? (int) $id : null;
    }

    /**
     * Bu dilde sitede görünen kayıtlar: sitedeki sırayla (sıra, sonra yeniden eskiye) ya da süzmenin sırasıyla.
     *
     * @return list<int>
     */
    public static function visibleIds(string $postType, string $locale, ?int $limit = null, int $offset = 0, ?ListFilter $filter = null): array
    {
        self::ensure($postType, $locale);
        $query = self::visible($postType, $locale, $filter);
        if ($filter?->sort !== null) {
            ['field' => $field, 'column' => $column, 'desc' => $desc] = $filter->sort;
            // Değeri olmayan kayıt sona: alt sorgu (kayıt başına tek değer; çoklu seçim sıralanmaz).
            $value = DB::table(self::VALUES)->select($column)->whereColumn(self::VALUES.'.content_id', self::TABLE.'.content_id')->where('field', $field)->limit(1);
            $query->orderByRaw('case when ('.$value->toSql().') is null then 1 else 0 end', $value->getBindings())
                ->orderBy($value, $desc ? 'desc' : 'asc');
        }
        $query = self::ordered($query);
        if ($limit !== null) {
            $query->limit($limit)->offset($offset);
        }

        return array_map('intval', $query->pluck('content_id')->all());
    }

    public static function countVisible(string $postType, string $locale, ?ListFilter $filter = null): int
    {
        self::ensure($postType, $locale);

        return self::visible($postType, $locale, $filter)->count();
    }

    /**
     * Bir kategori alanında kategori başına görünen kayıt sayısı (süzme haplarındaki sayılar); öteki alanların
     * seçimi geçerli (ör. il seçiliyken kategorilerin sayısı).
     *
     * @return array<int,int> kategori kimliği → kayıt sayısı
     */
    public static function termCounts(string $postType, string $locale, string $field, ?ListFilter $filter = null): array
    {
        self::ensure($postType, $locale);
        $ids = self::visible($postType, $locale, $filter?->without($field))->select('content_id');

        return DB::table(self::TERMS)->where('field', $field)->whereIn('content_id', $ids)
            ->groupBy('term_id')->selectRaw('term_id, count(*) as total')->pluck('total', 'term_id')
            ->mapWithKeys(static fn ($total, $id) => [(int) $id => (int) $total])->all();
    }

    /**
     * Bir kategori alanında kategori → görünen kayıtları (hiyerarşik sayım: üst kategori alt kategorilerinin kayıtlarını
     * bir kez sayar; ContentType::termCounts).
     *
     * @return array<int,list<int>>
     */
    public static function termRecords(string $postType, string $locale, string $field, ?ListFilter $filter = null): array
    {
        self::ensure($postType, $locale);
        $out = [];
        $ids = self::visible($postType, $locale, $filter?->without($field))->select('content_id');
        foreach (DB::table(self::TERMS)->where('field', $field)->whereIn('content_id', $ids)->get(['term_id', 'content_id']) as $row) {
            $out[(int) $row->term_id][] = (int) $row->content_id;
        }

        return $out;
    }

    /**
     * Bir filtre alanının görünen kayıtlardaki değerleri ve sayıları (seçim hapları: il → kayıt sayısı) ve sayı alanında
     * en küçük / en büyük (fiyat aralığı); öteki alanların seçimi geçerli.
     *
     * @return array{values:array<string,int>,min:int|null,max:int|null}
     */
    public static function valueStats(string $postType, string $locale, string $field, string $column, ?ListFilter $filter = null): array
    {
        self::ensure($postType, $locale);
        $ids = self::visible($postType, $locale, $filter?->without($field))->select('content_id');
        $query = DB::table(self::VALUES)->where('field', $field)->whereIn('content_id', $ids)->whereNotNull($column);
        if ($column === 'num') {
            $row = $query->selectRaw('min(num) as low, max(num) as high')->first();

            return ['values' => [], 'min' => $row?->low !== null ? (int) $row->low : null, 'max' => $row?->high !== null ? (int) $row->high : null];
        }
        $values = $query->groupBy('str')->selectRaw('str, count(distinct content_id) as total')->orderBy('str')->limit(500)->pluck('total', 'str')
            ->mapWithKeys(static fn ($total, $value) => [(string) $value => (int) $total])->all();

        return ['values' => $values, 'min' => null, 'max' => null];
    }

    /**
     * Görünen kayıtların adresi ve başlığı (JSON çözmeden; 404 önerileri).
     *
     * @return list<array{id:int,slug:string,title:string}>
     */
    public static function entries(string $postType, string $locale, int $limit): array
    {
        self::ensure($postType, $locale);

        return self::ordered(self::visible($postType, $locale)->whereNotNull('slug'))->limit($limit)->get(['content_id', 'slug', 'title'])
            ->map(static fn ($r) => ['id' => (int) $r->content_id, 'slug' => (string) $r->slug, 'title' => (string) $r->title])->all();
    }

    /**
     * Kayıtların bu dildeki adresi ve başlığı, verilen sırayla; bu dilde görünmeyen atlanır (`terms` alanının
     * ziyaretçi çıktısı).
     *
     * @param  list<int>  $ids
     * @return list<array{id:int,slug:string,title:string}>
     */
    public static function labels(string $postType, string $locale, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        self::ensure($postType, $locale);
        $rows = self::visible($postType, $locale)->whereIn('content_id', $ids)->get(['content_id', 'slug', 'title'])->keyBy('content_id');
        $out = [];
        foreach ($ids as $id) {
            if ($row = $rows[$id] ?? null) {
                $out[] = ['id' => (int) $id, 'slug' => (string) $row->slug, 'title' => (string) $row->title];
            }
        }

        return $out;
    }

    /** Adres bu dilde başka (çöpte olmayan) kayıtta var mı. */
    public static function slugTaken(string $postType, string $locale, string $slug, int $exceptId): bool
    {
        self::ensure($postType, $locale);

        return DB::table(self::TABLE)->where('type', $postType)->where('locale', $locale)->where('slug', $slug)->where('content_id', '<>', $exceptId)->exists();
    }

    public static function forget(): void
    {
        self::$ensured = [];
        self::$tables = [];
    }

    /** Tür bu dilde hiç indekslenmemişse (ve kaydı varsa) kurulur. */
    private static function ensure(string $postType, string $locale): void
    {
        $key = $postType.'|'.$locale;
        if (isset(self::$ensured[$key])) {
            return;
        }
        self::$ensured[$key] = true;
        if (! DB::table(self::TABLE)->where('type', $postType)->where('locale', $locale)->exists()
            && DB::table('contents')->where('type', $postType)->whereNull('deleted_at')->exists()) {
            self::rebuild($postType);
            self::$ensured[$key] = true;
        }
    }

    private static function visible(string $postType, string $locale, ?ListFilter $filter = null): Builder
    {
        $query = DB::table(self::TABLE)->where('type', $postType)->where('locale', $locale)->where('visible', true);
        if ($filter !== null && $filter->words !== []) {
            Sql::search($query, self::TABLE.'.search', $filter->words);
        }
        foreach ($filter->terms ?? [] as $field => $ids) {
            $query->whereExists(static fn (Builder $q) => $q->from(self::TERMS)->whereColumn(self::TERMS.'.content_id', self::TABLE.'.content_id')
                ->where(self::TERMS.'.field', $field)->whereIn(self::TERMS.'.term_id', $ids ?: [0]));
        }
        foreach ($filter->values ?? [] as $field => $spec) {
            $query->whereExists(static function (Builder $q) use ($field, $spec) {
                $column = self::VALUES.'.'.$spec['column'];
                $q->from(self::VALUES)->whereColumn(self::VALUES.'.content_id', self::TABLE.'.content_id')->where(self::VALUES.'.field', $field);
                if (isset($spec['in'])) {
                    $q->whereIn($column, $spec['in'] ?: ['']);
                }
                if (isset($spec['min'])) {
                    $q->where($column, '>=', $spec['min']);
                }
                if (isset($spec['max'])) {
                    $q->where($column, '<=', $spec['max']);
                }
            });
        }

        return $query;
    }

    private static function ordered(Builder $query): Builder
    {
        return $query->orderBy('position')->orderByDesc('created_at')->orderByDesc('content_id');
    }

    private static function has(string $table): bool
    {
        return self::$tables[DB::getDefaultConnection().'|'.$table] ??= Schema::hasTable($table);
    }

    /** Arama sütunu var mı (yükseltmede önceki migration indeksi kurarken henüz yok). */
    private static function searchable(): bool
    {
        return self::$tables[DB::getDefaultConnection().'|'.self::TABLE.'.search'] ??= Schema::hasColumn(self::TABLE, 'search');
    }

    /** Dil durumu sütunu var mı (6.2; ondan önceki migration'lar indeksi kurarken yok). */
    private static function stateful(): bool
    {
        return self::$tables[DB::getDefaultConnection().'|'.self::TABLE.'.state'] ??= Schema::hasColumn(self::TABLE, 'state');
    }

    /** Panel listesi (ContentList): arama sütunu hazır mı. */
    public static function searchReady(): bool
    {
        return self::searchable();
    }

    /** Panel listesi (ContentList): dil durumu sütunu hazır mı. */
    public static function stateReady(): bool
    {
        return self::stateful();
    }

    /** Türün bu dildeki indeksi kurulu (yoksa kurulur; ensure). */
    public static function ready(string $postType, string $locale): void
    {
        self::ensure($postType, $locale);
    }

    /** @return list<array<string,mixed>> her dil için bir satır */
    private static function rows(ContentType $type, Record $record): array
    {
        $data = $record->data;
        $slugs = isset($type->localized()['slug']);
        $search = self::searchable();
        $states = self::stateful() ? array_column($type->languageStates($data), null, 'code') : null;
        $rows = [];
        foreach (Locales::all() as $locale) {
            $l = (array) ($data['i18n'][$locale] ?? []);
            $slug = $slugs ? (string) ($l['slug'] ?? '') : '';
            $rows[] = [
                'content_id' => $record->id,
                'type' => $record->type,
                'locale' => $locale,
                'slug' => $slug !== '' ? mb_substr($slug, 0, 190) : null,
                'title' => mb_substr(Text::stripTags((string) ($l['title'] ?? '')), 0, 190),
                'visible' => $record->status === 'publish' && $type->visibleIn($data, $locale),
                'position' => $record->position,
                // Sitedeki sıra (aynı sırada yeniden eskiye): yayın anı (yenilenen üye kaydı başa çıkar), yoksa oluşturulma.
                'created_at' => $record->publishedAt ?? $record->createdAt,
            ] + ($search ? ['search' => mb_substr(implode(' ', self::words($type->searchText($data, $locale), 2000, 30000)), 0, 8000)] : [])
                + ($states !== null ? ['state' => isset($states[$locale]) ? ($states[$locale]['stale'] ? 'stale' : (string) $states[$locale]['status']) : 'missing'] : []);
        }

        return $rows;
    }

    /**
     * Kategorisi hâlâ var olan bağlar (JSON'da kalıcı silinmiş kategoriye işaret eden eski değer yabancı anahtarı bozmasın).
     *
     * @param  list<array{content_id:int,field:string,term_id:int}>  $links
     * @return list<array{content_id:int,field:string,term_id:int}>
     */
    private static function existing(array $links): array
    {
        $wanted = array_values(array_unique(array_column($links, 'term_id')));
        $found = [];
        foreach (array_chunk($wanted, 500) as $part) {
            foreach (DB::table('contents')->whereIn('id', $part)->pluck('id') as $id) {
                $found[(int) $id] = true;
            }
        }

        return array_values(array_filter($links, static fn (array $link) => isset($found[$link['term_id']])));
    }

    /** @return list<array{content_id:int,field:string,term_id:int}> kaydın `terms` alanlarının değerleri */
    private static function links(ContentType $type, Record $record): array
    {
        $links = [];
        foreach ($type->shared() as $name => $field) {
            if ($field['type'] === 'terms') {
                foreach (array_unique(array_map('intval', (array) ($record->data[$name] ?? []))) as $term) {
                    if ($term > 0) {
                        $links[] = ['content_id' => $record->id, 'field' => $name, 'term_id' => $term];
                    }
                }
            }
        }

        return $links;
    }

    /** @return list<array{content_id:int,field:string,num:int|null,str:string|null}> kaydın filtre alanlarının değerleri */
    private static function values(ContentType $type, Record $record): array
    {
        $rows = [];
        foreach ($type->shared() as $name => $field) {
            $column = empty($field['filter']) ? null : (self::COLUMNS[$field['type']] ?? null);
            if ($column === null) {
                continue;
            }
            $value = $record->data[$name] ?? null;
            foreach ($field['type'] === 'multiselect' ? array_unique((array) $value) : [$value] as $one) {
                if ($one === null || $one === '' || (is_array($one))) {
                    continue;
                }
                $rows[] = ['content_id' => $record->id, 'field' => $name] + ($column === 'num'
                    ? ['num' => is_bool($one) ? (int) $one : (int) $one, 'str' => null]
                    : ['num' => null, 'str' => mb_substr((string) $one, 0, 190)]);
            }
        }

        return $rows;
    }
}
