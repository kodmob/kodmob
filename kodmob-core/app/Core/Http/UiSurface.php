<?php

namespace App\Core\Http;

/**
 * İsteğin geldiği yüzey (6.0, K19, K89): yönetim (`manage`) ya da app (`app`). Ön yüz `X-Kodmob-Surface` başlığıyla
 * gönderir (kodmob-frontend services/http.js; yüzey açılışta `<html data-km-surface>`'a yazar). İşlem kaydı
 * (Core\Events\EventBus) işlemin nerede yapıldığını bununla tutar: İşlemlerim iki yüzeyde ayrı (Modules\History).
 * Başlık yoksa (site, dış istemci, komut satırı) ya da tanınmazsa `null`: yönetimin İşlemlerim'inde görünür.
 */
final class UiSurface
{
    public const HEADER = 'X-Kodmob-Surface';

    public const MANAGE = 'manage';

    public const APP = 'app';

    public static function current(): ?string
    {
        // Komut satırının isteği başlıksızdır: null.
        return self::clean(request()->header(self::HEADER));
    }

    /** Tanınan yüzey ya da `null` (sorgudaki `surface` de bununla süzülür). */
    public static function clean(mixed $value): ?string
    {
        return in_array($value, [self::MANAGE, self::APP], true) ? $value : null;
    }
}
