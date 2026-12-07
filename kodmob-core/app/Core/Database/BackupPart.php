<?php

namespace App\Core\Database;

/**
 * Modülün yedeğe giren tabloları (`ProvidesBackup`; Modules\Content\Backup). Satırlar kimlikleriyle taşınır
 * (sipariş numarası gibi kimlikten türeyen değerler aynı kalır); geri yüklemede tablolar yedektekiyle değişir.
 *
 * Kişisel veri taşıyan parça (`personal`: siparişler, talepler, aboneler) indirilen yedeğe yalnızca istenince girer,
 * geri yüklemede ayrıca seçilir (yoksa mevcut kayıtlar kalır); uzak depoya giden yedek her zaman şifrelidir.
 *
 * Tablo tutmayan ayarlar (`options`: Core\Support\Options anahtarları, ör. bir aracın fiyat tablosu) da parçaya girer;
 * geri yüklemede yedekteki değerle yazılır. Tablosuz parça yalnızca tam yedekte (aktarımda yok).
 *
 * Aktarım (Modules\Content\Transfer; docs/aktarim-raporu.md): parça başka siteye seçilerek ve birleştirilerek
 * taşınabilsin diye her tablonun **doğal anahtarı** (`keys`) verilir; anahtarı olmayan parça yalnızca tam yedekte.
 */
final class BackupPart
{
    /**
     * @param  list<string>  $tables  yazılış sırasıyla
     * @param  array<string,list<string>>  $contentLinks  tablo → içerik kaydına bağlanan sütunlar (ör. siparişteki
     *                                                    ürün): içerik geri yüklemede yeni kimlik alır, bağ ona taşınır
     * @param  array<string,list<string>>  $mediaLinks  tablo → kitaplıktaki görsele bağlanan sütunlar (ör. üyenin
     *                                                  avatarı): görsel yedeğe girer, geri yüklemede yeni kimliğine eşlenir
     * @param  array<string,list<string>>  $keys  aktarım: tablo → iki sitede aynı satırı bulan sütunlar (ör. kaynağın
     *                                            adresi); her tablonun anahtarı yoksa parça aktarımda görünmez
     * @param  array<string,array<string,string>>  $refs  aktarım: tablo → sütun → aynı parçadaki başka tablo (kimlikle
     *                                                    bağ; karşı satırın anahtarıyla taşınır, hedefte kimliğine çevrilir)
     * @param  array<string,array<string,mixed>>  $transferReset  aktarım: tablo → sütun → değer; **yeni** satır bu
     *                                                            değerle yazılır, var olan satırda bu sütunlara dokunulmaz
     *                                                            (ör. yayın durumu hedefte kendi kuyruğundan işlesin)
     * @param  list<string>  $options  seçenek anahtarları (Options; panelin `SettingDefinition` ayarları değil, onlar
     *                                 yedekte zaten): değer olduğu gibi taşınır, okuyan sınıf bozuk değeri ayıklar
     */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly array $tables,
        public readonly bool $personal = false,
        public readonly array $contentLinks = [],
        public readonly array $mediaLinks = [],
        public readonly array $keys = [],
        public readonly array $refs = [],
        public readonly array $transferReset = [],
        public readonly array $options = [],
    ) {}

    /** Aktarılabilir mi: her tablonun doğal anahtarı var. */
    public function transferable(): bool
    {
        return $this->tables !== [] && array_diff($this->tables, array_keys($this->keys)) === [];
    }
}
