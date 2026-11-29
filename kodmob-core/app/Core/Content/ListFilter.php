<?php

namespace App\Core\Content;

/**
 * Bir türün sitedeki listesinin süzmesi ve sırası (ContentIndex okur; ContentType::listFilter ziyaretçi girdisinden
 * kurar). Bütün değerler türün tanımından denetlenmiştir: alan adları türün alanları, sütunlar alan türünden.
 *
 * - `terms`: kategori alanı (`terms`) → kategori kimlikleri (alt kategorileriyle); alan içinde biri, alanlar arasında
 *   hepsi.
 * - `values`: filtre alanı (`filter: true`) → ['column' => num | str, 'in' => [...]] ya da ['column', 'min', 'max'].
 * - `sort`: ['field', 'column', 'desc'] ya da null (sitedeki sıra: panelin sırası, sonra yeniden eskiye).
 * - `words`: arama sözcükleri (sadeleştirilmiş; ContentIndex::words); hepsi kaydın metninde geçer.
 */
final class ListFilter
{
    /**
     * @param  array<string,list<int>>  $terms
     * @param  array<string,array{column:string,in?:list<int|string>,min?:int|string|null,max?:int|string|null}>  $values
     * @param  array{field:string,column:string,desc:bool}|null  $sort
     * @param  list<string>  $words
     */
    public function __construct(
        public readonly array $terms = [],
        public readonly array $values = [],
        public readonly ?array $sort = null,
        public readonly array $words = [],
    ) {}

    /** Bir alanın seçimi çıkarılmış hali (o alanın sayımında öteki alanların seçimi geçerli). */
    public function without(string $field): self
    {
        $terms = $this->terms;
        $values = $this->values;
        unset($terms[$field], $values[$field]);

        return new self($terms, $values, $this->sort, $this->words);
    }
}
