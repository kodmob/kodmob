<?php

namespace App\Core\Content;

use App\Core\Support\Paths;

/**
 * Ziyaretçi sayfalarının (ve sitemap/RSS/llms.txt'nin) hazır önbelleği; public/render.php okur,
 * Site\Render\SitePage yazar.
 *
 * Klasör: storage/framework/pages/. render.php dosyaları kabuktan (dist) eskiyse ya da süresi geçtiyse (1 gün)
 * kullanmaz. Silme iki türlü:
 *
 * - `flush()`: hepsi (ayar, dil, bölge, tema değişince).
 * - `forget($tags)`: yalnızca o etiketli sayfalar. Sayfa yazılırken okuduğu veriyle etiketlenir (`tag`):
 *   `need.<ad>` (sayfanın listesi: projects, posts…), `entry.<kayıt adı>.<kimlik>` (kayıt sayfası),
 *   `derived` (site haritası, RSS, llms.txt, 404 sayfaları: her içerik değişikliğinde). Kayıt değişince
 *   (`content()`) yalnızca onu gösteren sayfalar gider; ziyaretçi trafiği altındaki diğer sayfalar önbellekte kalır.
 *
 * Etiket listeleri: <klasör>/tags/<etiket>.txt (satır başına önbellek dosyası).
 *
 * Kenar önbelleği (CDN) açıksa her silmede o da temizlenir (EdgeCache, istek başına bir kez).
 */
final class PageCache
{
    /** Her içerik değişikliğinde silinen türetilmiş çıktılar. */
    public const DERIVED = 'derived';

    /**
     * Önbellekteki 404 sayfalarının listesi (sayaç). Her farklı bulunamayan adres ayrı dosyadır; sınır olmasa rastgele
     * adreslerle disk ve dosya sayısı kotası doldurulabilirdi. Türetilmiş çıktılarla birlikte silinir.
     */
    public const NOT_FOUND = 'notfound';

    /** Önbellekte en çok bu kadar 404 sayfası (sonrası her seferinde üretilir, diske yazılmaz). */
    public const NOT_FOUND_MAX = 2000;

    /** Önbellek dosyasının ömrü (sn); render.php daha eskisini kullanmaz, `prune()` siler. */
    public const MAX_AGE = 86400;

    public static function dir(): string
    {
        return Paths::pageCache();
    }

    public static function flush(): void
    {
        foreach ([...self::files('html'), ...self::files('xml'), ...self::files('txt'), ...(glob(self::tagDir().'/*.txt') ?: [])] as $file) {
            @unlink($file);
        }
        EdgeCache::changed();
    }

    /**
     * Bir içerik kaydı değişti: türün listesini gösteren sayfalar, kaydın kendi sayfası ve türetilmiş çıktılar.
     *
     * @param  string  $need  türün adı (projects, posts)
     * @param  string|null  $entry  `<kayıt adı>.<kimlik>` (ör. project.12); sıralama gibi kayda özgü olmayan değişiklikte null
     */
    public static function content(string $need, ?string $entry = null): void
    {
        self::forget(array_filter(['need.'.$need, $entry !== null ? 'entry.'.$entry : null, self::DERIVED]));
    }

    /** @param list<string> $tags */
    public static function forget(array $tags): void
    {
        EdgeCache::changed();
        if (in_array(self::DERIVED, $tags, true)) {
            $tags[] = self::NOT_FOUND;
        }
        foreach ($tags as $tag) {
            $list = self::tagFile($tag);
            // Önce listenin adı değişir: bu arada yazılan sayfa yeni listeye eklenir, kaybolmaz.
            $taken = $list.'.'.bin2hex(random_bytes(4));
            if (! is_file($list) || ! @rename($list, $taken)) {
                continue;
            }
            foreach (array_unique(file($taken, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) as $name) {
                if (preg_match('/^[0-9a-f]{32}-\d{3}\.(html|xml|txt)$/', $name)) {
                    @unlink(self::dir().'/'.$name);
                }
            }
            @unlink($taken);
        }
    }

    /**
     * Yazılan önbellek dosyasını etiketler.
     *
     * @param  list<string>  $tags
     */
    public static function tag(string $name, array $tags): void
    {
        $dir = self::tagDir();
        if (! is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        foreach (array_unique($tags) as $tag) {
            @file_put_contents(self::tagFile($tag), $name."\n", FILE_APPEND | LOCK_EX);
        }
    }

    public static function count(): int
    {
        return count(self::files('html'));
    }

    /** Önbellekteki 404 sayfası sayısı (liste satırları; dosya taramadan). */
    public static function notFoundCount(): int
    {
        $list = self::tagFile(self::NOT_FOUND);

        return is_file($list) ? substr_count((string) file_get_contents($list), "\n") : 0;
    }

    /** Yeni bir 404 sayfası önbelleğe yazılabilir mi (NOT_FOUND_MAX). */
    public static function acceptsNotFound(): bool
    {
        return self::notFoundCount() < self::NOT_FOUND_MAX;
    }

    /**
     * Süresi geçmiş önbellek dosyalarını siler (render.php onları zaten kullanmaz; günlük görev) ve 404 sayacını kalan
     * dosyalara göre yeniden yazar. @return int silinen dosya
     */
    public static function prune(): int
    {
        $limit = time() - self::MAX_AGE;
        $removed = 0;
        foreach ([...self::files('html'), ...self::files('xml'), ...self::files('txt')] as $file) {
            if ((int) @filemtime($file) < $limit && @unlink($file)) {
                $removed++;
            }
        }
        $list = self::tagFile(self::NOT_FOUND);
        if (is_file($list)) {
            $left = array_values(array_filter(array_unique(file($list, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []),
                static fn (string $name) => preg_match('/^[0-9a-f]{32}-404\.(html|xml|txt)$/', $name) && is_file(self::dir().'/'.$name)));
            @file_put_contents($list, $left ? implode("\n", $left)."\n" : '', LOCK_EX);
        }

        return $removed;
    }

    /** @return list<string> */
    private static function files(string $extension): array
    {
        return glob(self::dir().'/*.'.$extension) ?: [];
    }

    private static function tagDir(): string
    {
        return self::dir().'/tags';
    }

    private static function tagFile(string $tag): string
    {
        return self::tagDir().'/'.(preg_replace('/[^a-z0-9._-]/', '_', strtolower($tag)) ?? '_').'.txt';
    }
}
