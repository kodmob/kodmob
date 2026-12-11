<?php

namespace App\Core\Http;

use Illuminate\Http\Request;

/**
 * Vekil sunucu (TRUSTED_PROXIES): ziyaretçinin gerçek IP'si `X-Forwarded-For`'dan yalnızca güvenilen vekilden gelen
 * istekte okunur. Değer virgüllü liste: IP, CIDR ya da `cloudflare` (Cloudflare'in yayımladığı aralıklar,
 * cloudflare.com/ips). `*` herkese güvenir: sunucu doğrudan da açıksa IP uydurulup giriş kilidi ve güvenlik duvarı
 * aşılır; Güvenlik denetimi uyarır.
 */
final class TrustedProxies
{
    /** Cloudflare'in vekil aralıkları (https://www.cloudflare.com/ips/; yıllardır aynı, değişirse burada). */
    public const CLOUDFLARE = [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18',
        '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
        '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29',
        '2c0f:f248::/32',
    ];

    /** Ayarın değeri → güvenilen adresler. @return list<string> */
    public static function resolve(?string $value): array
    {
        $out = [];
        foreach (array_filter(array_map('trim', explode(',', (string) $value))) as $item) {
            array_push($out, ...match (strtolower($item)) {
                '*' => ['0.0.0.0/0', '::/0'],
                'cloudflare' => self::CLOUDFLARE,
                default => [$item],
            });
        }

        return array_values(array_unique($out));
    }

    public static function apply(?string $value): void
    {
        $proxies = self::resolve($value);
        if ($proxies !== []) {
            Request::setTrustedProxies($proxies, Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);
        }
    }

    /** Herkese güveniyor mu (`*`). */
    public static function open(?string $value): bool
    {
        return in_array('*', array_map('trim', explode(',', (string) $value)), true);
    }
}
