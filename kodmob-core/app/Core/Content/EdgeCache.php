<?php

namespace App\Core\Content;

use App\Core\Settings\SettingsService;
use App\Core\Support\Files;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Kenar önbelleği (CDN; Cloudflare): ziyaretçi sayfaları uzak ziyaretçiye yakındaki sunucudan.
 *
 * - Açıksa render.php herkese açık sayfalara (200, süzmesiz, önizlemesiz) `s-maxage` + `stale-while-revalidate`
 *   başlığı yazar; tarayıcıya `max-age=0` (her seferinde doğrular). Ayar Laravel'siz okunsun diye
 *   `storage/framework/edge.json`'a derlenir (`compile`, ayar değişince).
 * - Sayfa önbelleği silinince (PageCache: içerik, ayar, dil…) istek bitince Cloudflare'in önbelleği bir kez temizlenir
 *   (`purge_everything`; kayda göre adres temizliği Cloudflare'de etiket ister, kurumsal pakette).
 * - Sayfalar herkes için aynıdır (üye durumu ayrı istekte: `/members/me`); bu yüzden kenarda tutulabilir.
 *
 * Cloudflare'de HTML'in önbelleğe girmesi için bir Önbellek Kuralı ("Eligible for cache", kaynağın başlığına uy) gerekir.
 */
final class EdgeCache
{
    public const ENABLED = 'cdn.enabled';

    public const TTL = 'cdn.ttl';

    public const ZONE = 'cdn.zone';

    public const TOKEN = 'cdn.token';

    public const FILE = 'edge.json';

    private const API = 'https://api.cloudflare.com/client/v4/zones/%s/purge_cache';

    /** Bu istekte temizlik sıraya alındı mı (istek başına bir kez). */
    private static bool $queued = false;

    public static function file(): string
    {
        return storage_path('framework/'.self::FILE);
    }

    /** render.php'nin okuduğu ayar: `{ ttl }` (kapalıysa 0). */
    public static function compile(): void
    {
        $s = SettingsService::instance();
        Files::putJson(self::file(), ['ttl' => $s->bool(self::ENABLED) ? max(60, $s->int(self::TTL)) : 0]);
    }

    /** Sayfa önbelleği silindi (PageCache): kenar önbelleği istek bitince temizlenir. */
    public static function changed(): void
    {
        if (self::$queued || ! self::purgeable()) {
            return;
        }
        self::$queued = true;
        // Uzun süren süreçte (testler) önceki isteklerin geri çağrıları da kalır: yalnızca sıradaki temizlik çalışır.
        app()->terminating(static function () {
            if (self::$queued) {
                self::$queued = false;
                self::purge();
            }
        });
    }

    /** Cloudflare'in bu bölgedeki önbelleğini temizler. */
    public static function purge(): bool
    {
        if (! self::purgeable()) {
            return false;
        }
        $s = SettingsService::instance();
        try {
            $response = Http::timeout(8)->withToken($s->string(self::TOKEN))
                ->post(sprintf(self::API, rawurlencode($s->string(self::ZONE))), ['purge_everything' => true]);
            if (! $response->successful() || ! $response->json('success')) {
                Log::warning('[Kodmob CDN] temizlenemedi: HTTP '.$response->status().' '.mb_substr($response->body(), 0, 300));

                return false;
            }

            return true;
        } catch (Throwable $e) {
            Log::warning('[Kodmob CDN] temizlenemedi: '.$e->getMessage());

            return false;
        }
    }

    private static function purgeable(): bool
    {
        try {
            $s = SettingsService::instance();

            return $s->bool(self::ENABLED) && $s->string(self::ZONE) !== '' && $s->string(self::TOKEN) !== '';
        } catch (Throwable) {
            // Kurulum ve yükseltme: ayar tablosu henüz yok.
            return false;
        }
    }
}
