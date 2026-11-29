<?php

namespace App\Core;

/**
 * Kodmob'un kaynak koduna bağlantı (AGPL-3.0 md. 13 ve LICENSE-EXCEPTION.md, Ek izin 2): panelde menünün sürüm satırı
 * ve sitenin alt bilgisi bu adrese bağlanır. Varsayılan: kurulu sürümün resmî depodaki etiketi. Kodmob'u değiştiren
 * proje kendi kaynağının adresini verir: .env `KODMOB_SOURCE_URL` (panel) ve site.config.js `sourceUrl` (site).
 */
final class SourceCode
{
    public const REPOSITORY = 'https://github.com/kodmob/kodmob';

    public static function url(): string
    {
        $custom = trim((string) config('kodmob.source_url'));

        return $custom !== '' ? $custom : self::REPOSITORY.'/tree/v'.config('kodmob.version');
    }
}
