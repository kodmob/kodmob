<?php

namespace App\Core\Hooks;

/**
 * Kişinin modüldeki verisi (6.0, K58; KVKK): Hesabım › Gizlilik'teki "verimi indir"de dışa verilir. Kişiye bağlı satır
 * tutan her modül (çatının, projenin, paketin) uygular, silmesi `ErasesPersonalData`'da. Kimlik tabloları (oturumlar,
 * jetonlar, geçiş anahtarları, dış hesaplar) Üyelik'in kendisinde.
 */
interface ProvidesPersonalData
{
    /**
     * Kişinin bu modüldeki verisi, okunur biçimde: bölümün anahtarı → satırlar (her satır düz alan → değer). Gizli değer
     * (şifre özeti, jeton) verilmez. Boşsa boş dizi.
     *
     * @return array<string,list<array<string,mixed>>>
     */
    public function personalData(int $userId): array;
}
