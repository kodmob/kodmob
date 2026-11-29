<?php

namespace App\Modules\Content\Transfer;

/**
 * Aktarımın birimi: seçilebilen bir veri kümesi (bir içerik türü, blog, bir modül parçası, ayarlar…). Satırlar doğal
 * anahtarla ve taşınabilir biçimde (Context) okunur; içe aktarmada anahtar anahtar yazılır (K1: hedefte olup dosyada
 * olmayan silinmez; K2: iki tarafta değişmişse dosyadaki geçer).
 */
abstract class Unit
{
    /** Birimin anahtarı (dosyada ve komutta `--only`): `content:projects`, `posts`, `part:news`, `settings`… */
    abstract public function key(): string;

    abstract public function label(): string;

    /** Panelde grup: `content` (içerik), `module` (modül verisi), `site` (ayar, düzen, SEO, metin). */
    public function group(): string
    {
        return 'site';
    }

    /** Kişisel veri taşır: yalnızca açıkça istenince. */
    public function personal(): bool
    {
        return false;
    }

    /**
     * Bu sitedeki satırlar, taşınabilir biçimde.
     *
     * @return array<string,array<string,mixed>> anahtar → satır
     */
    abstract public function rows(Context $ctx): array;

    /** Bir satırı yazar: `$exists` hedefte aynı anahtarlı satır var mı. */
    abstract public function write(string $key, array $row, bool $exists, Context $ctx): void;

    /** Bütün satırlar yazıldıktan sonra (ikinci geçiş, önbellek). */
    public function finish(Context $ctx): void {}

    /** Satırın hedefte "değişmiş" sayılmasını etkilemeyen alanları (ör. güncelleme tarihi) karşılaştırmadan çıkarır. */
    public function comparable(array $row): array
    {
        unset($row['_updated']);

        return $row;
    }
}
