<?php

namespace App\Core\Content;

/**
 * İçerik türünün kategori (taksonomi) yüzü: bağlı kayıtlar, terim sayıları, üst kategori zinciri,
 * liste süzgeçleri. ContentType'ın parçası (yöntemleri onun; alt sınıf ezebilir).
 *
 * Kategori de bir içerik türüdür (adı, adresi, sırası, sayfası, çevirileri bu türden). Başka tür onu `terms` alanıyla
 * bağlar (Fields); hiyerarşi kategorinin `parentField()` alanındaki üst kategoriden.
 */
trait ContentTaxonomy
{
    /**
     * Bu türün `post` alanıyla (`$field`) verilen kayda bağlanan kayıtları, her durumda (yeniden eskiye; çöptekiler
     * yok): "bu ilanın teklifleri", "bu kategorinin alt kategorileri". İndeks `content_links` (ContentLinks).
     *
     * @return list<Record>
     */
    public function linkedTo(string $field, int $id, int $limit = 100): array
    {
        return ContentRepository::many($this->postType(), ContentLinks::linkedTo($this->postType(), $field, $id, $limit));
    }

    /**
     * Bir kategori alanında kategori başına yayındaki kayıt sayısı (süzme hapları); üst kategori alt kategorilerinin
     * kayıtlarını da sayar (bir kayıt bir kez). `$filter`: öteki alanların seçimi.
     *
     * @param  array<string,mixed>  $filter
     * @return array<int,int> kategori kimliği → kayıt sayısı (kaydı olmayan kategori yok)
     */
    public function termCounts(string $locale, string $field, array $filter = []): array
    {
        $taxonomy = $this->taxonomyOf($field);
        $filter = $this->listFilter($filter);
        if ($taxonomy === null || $taxonomy->parentField() === null) {
            return $taxonomy === null ? [] : ContentIndex::termCounts($this->postType(), $locale, $field, $filter);
        }
        $records = ContentIndex::termRecords($this->postType(), $locale, $field, $filter);
        $ancestry = $taxonomy->ancestry();
        $out = [];
        foreach (array_keys($ancestry) as $term) {
            $ids = [];
            foreach ([$term, ...$taxonomy->descendantsOf($term, $ancestry)] as $member) {
                foreach ($records[$member] ?? [] as $id) {
                    $ids[$id] = true;
                }
            }
            if ($ids) {
                $out[$term] = count($ids);
            }
        }

        return $out;
    }

    /** Üst kategori alanı (kendi türüne `post` alanı); hiyerarşisi olmayan türde null. */
    public function parentField(): ?string
    {
        return null;
    }

    /**
     * Kayıt → üst kategorileri (yakından uzağa), yayındaki kayıtlarla. Döngü (A'nın üstü B, B'nin üstü A) kırılır.
     *
     * @return array<int,list<int>>
     */
    public function ancestry(): array
    {
        $field = $this->parentField();
        $parents = [];
        foreach ($this->records(true) as $record) {
            $parents[$record->id] = $field !== null ? (int) ($record->data[$field] ?? 0) : 0;
        }
        $out = [];
        foreach (array_keys($parents) as $id) {
            $chain = [];
            for ($p = $parents[$id]; $p > 0 && isset($parents[$p]) && ! in_array($p, $chain, true) && $p !== $id; $p = $parents[$p]) {
                $chain[] = $p;
            }
            $out[$id] = $chain;
        }

        return $out;
    }

    /**
     * Kaydın bütün alt kategorileri (her derinlikte).
     *
     * @param  array<int,list<int>>|null  $ancestry  ancestry() (döngüde bir kez kurulup verilir)
     * @return list<int>
     */
    public function descendantsOf(int $id, ?array $ancestry = null): array
    {
        $out = [];
        foreach ($ancestry ?? $this->ancestry() as $term => $ancestors) {
            if (in_array($id, $ancestors, true)) {
                $out[] = $term;
            }
        }

        return $out;
    }

    /** Kategori alanının bağlandığı tür (`terms` alanı değilse null). */
    public function taxonomyOf(string $field): ?ContentType
    {
        $definition = $this->shared()[$field] ?? null;

        return ($definition['type'] ?? '') === 'terms' ? Types::forPostType((string) ($definition['postType'] ?? '')) : null;
    }

    /**
     * Filtre alanının (`filter: true`) değerleri: metin / seçim alanında değer → kayıt sayısı (il hapları), sayı
     * alanında en küçük / en büyük (fiyat aralığı; para kuruş). `$filter`: öteki alanların seçimi.
     *
     * @param  array<string,mixed>  $filter
     * @return array{values:array<string,int>,min:int|null,max:int|null}
     */
    public function valueStats(string $locale, string $field, array $filter = []): array
    {
        $column = $this->filterColumn($field);

        return $column === null ? ['values' => [], 'min' => null, 'max' => null] : ContentIndex::valueStats($this->postType(), $locale, $field, $column, $this->listFilter($filter));
    }

    /**
     * Ziyaretçi girdisinden süzme ve sıra (yalnızca türün alanları; bilinmeyen alan ve biçim atılır):
     *
     * - kategori alanı (`terms`): kategori kimliği ya da listesi; alt kategorileriyle, alan içinde biri;
     * - filtre alanı (`filter: true`): değer ya da liste (biri), ya da ['min' => …, 'max' => …] (aralık; para kuruş);
     * - `q`: arama metni; sözcüklerin hepsi kaydın o dildeki metninde (searchText; ön ek, aksansız);
     * - `$sort`: filtre alanının adı, azalan için başına `-` (ör. `-price`); çoklu seçim alanına göre sıralanmaz.
     *
     * Alanlar arasında hepsi geçerli.
     *
     * @param  array<string,mixed>  $filter
     */
    public function listFilter(array $filter = [], ?string $sort = null): ListFilter
    {
        $terms = [];
        $values = [];
        $words = [];
        foreach ($filter as $field => $wanted) {
            $field = (string) $field;
            if ($field === 'q') {
                // Arama (alan adı değil): sözcükler kaydın metninde (sunucu araması).
                $words = is_string($wanted) ? ContentIndex::words($wanted) : [];

                continue;
            }
            if (($taxonomy = $this->taxonomyOf($field)) !== null) {
                $ids = array_values(array_unique(array_filter(array_map('intval', is_array($wanted) ? $wanted : [$wanted]))));
                if ($ids === []) {
                    continue;
                }
                if ($taxonomy->parentField() !== null) {
                    $ancestry = $taxonomy->ancestry();
                    foreach ($ids as $id) {
                        array_push($ids, ...$taxonomy->descendantsOf($id, $ancestry));
                    }
                }
                $terms[$field] = array_slice(array_values(array_unique($ids)), 0, 500);
            } elseif (($column = $this->filterColumn($field)) !== null) {
                $cast = static fn ($v) => $column === 'num' ? (int) $v : mb_substr((string) $v, 0, 190);
                if (is_array($wanted) && (array_key_exists('min', $wanted) || array_key_exists('max', $wanted))) {
                    $range = ['column' => $column];
                    foreach (['min', 'max'] as $end) {
                        if (isset($wanted[$end]) && $wanted[$end] !== '' && is_scalar($wanted[$end])) {
                            $range[$end] = $cast($wanted[$end]);
                        }
                    }
                    if (count($range) > 1) {
                        $values[$field] = $range;
                    }
                } else {
                    $in = array_values(array_unique(array_map($cast, array_filter(is_array($wanted) ? $wanted : [$wanted], static fn ($v) => is_scalar($v) && $v !== ''))));
                    if ($in !== []) {
                        $values[$field] = ['column' => $column, 'in' => array_slice($in, 0, 100)];
                    }
                }
            }
        }
        $order = null;
        if ($sort !== null && $sort !== '') {
            $name = ltrim($sort, '-');
            $column = $this->filterColumn($name);
            if ($column !== null && ($this->shared()[$name]['type'] ?? '') !== 'multiselect') {
                $order = ['field' => $name, 'column' => $column, 'desc' => str_starts_with($sort, '-')];
            }
        }

        return new ListFilter($terms, $values, $order, $words);
    }

    /** Filtre alanının indeks sütunu (num | str); filtre alanı değilse null. */
    public function filterColumn(string $field): ?string
    {
        $definition = $this->shared()[$field] ?? null;

        return ! empty($definition['filter']) ? (ContentIndex::COLUMNS[$definition['type']] ?? null) : null;
    }
}
