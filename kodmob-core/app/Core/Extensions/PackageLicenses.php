<?php

namespace App\Core\Extensions;

use App\Core\Exceptions\ValidationException;
use App\Core\Http\MessageCatalog;
use App\Core\Support\Secret;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Ücretli paketin anahtarla kurulumu (Keşfet; docs/arac-paketi.md "Ücretli paket"). Katalogdaki kaydı yalnızca
 * vitrindir (tanım, README, LICENSE); kodun kendisi satın alınca lisans sunucusundan gelir:
 *
 *   POST {server}/v1/license/download { key, device, product } → { url, sha256, version, product }
 *
 * İndirilenin özeti sunucunun verdiğiyle aynı olmalı. Anahtar kurulumda şifreli saklanır
 * (`storage/app/package-licenses.json`, APP_KEY ile): güncellemede yeniden sorulmaz. Cihaz kimliği masaüstünde
 * programdan (`KODMOB_DEVICE_ID`), sunucuda kurulumun anahtarından türer (her kurulum bir cihaz).
 */
final class PackageLicenses
{
    /** Anahtarın biçimi: KML1.<yük>.<imza> (base64url). */
    public const KEY = '/^KML1\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/';

    /** Katalog kaydı anahtarla mı kurulur (ticari ve lisans sunucusu tanımlı). */
    public static function required(?array $entry): bool
    {
        return ($entry['commercial']['server'] ?? '') !== '' && ($entry['commercial']['product'] ?? '') !== '';
    }

    /**
     * Lisans sunucusundan paketin indirme adresi ve özeti. Anahtar geçersiz, lisans kapalı ya da cihaz sınırı
     * aşılmışsa sunucunun iletisiyle hata.
     *
     * @return array{url:string,sha256:string,version:string}
     */
    public static function grant(array $entry, string $key): array
    {
        $key = trim($key);
        if (! preg_match(self::KEY, $key) || strlen($key) > 4096) {
            throw ValidationException::field('license', 'Lisans anahtarı geçersiz (KML1. ile başlar).');
        }
        $server = rtrim((string) $entry['commercial']['server'], '/');
        try {
            $response = Http::timeout(20)->acceptJson()->post($server.'/v1/license/download', [
                'key' => $key, 'device' => self::device(), 'product' => $entry['commercial']['product'],
            ]);
        } catch (Throwable $e) {
            throw ValidationException::field('license', MessageCatalog::format('Lisans sunucusuna ulaşılamadı: {error}', ['error' => mb_substr($e->getMessage(), 0, 160)]));
        }
        $data = (array) $response->json();
        if (! $response->successful()) {
            $message = trim((string) ($data['message'] ?? $data['error']['message'] ?? ''));

            throw ValidationException::field('license', $message !== ''
                ? MessageCatalog::format('Lisans sunucusu indirmeye izin vermedi: {error}', ['error' => $message])
                : MessageCatalog::format('Lisans sunucusu indirmeye izin vermedi (HTTP {status}).', ['status' => $response->status()]));
        }
        $url = (string) ($data['url'] ?? '');
        $sha = strtolower((string) ($data['sha256'] ?? ''));
        if (! str_starts_with($url, 'https://') || ! preg_match('/^[0-9a-f]{64}$/', $sha)) {
            throw ValidationException::field('license', 'Lisans sunucusunun yanıtı eksik (https indirme adresi ve sha256 gerekli).');
        }

        return ['url' => $url, 'sha256' => $sha, 'version' => (string) ($data['version'] ?? '')];
    }

    /** Kurulumda saklanan anahtar (yoksa null). */
    public static function key(string $package): ?string
    {
        // APP_KEY değişmişse açılmaz: anahtar yeniden sorulur.
        $key = Secret::open(self::read()[$package] ?? null);

        return $key !== '' ? $key : null;
    }

    public static function remember(string $package, string $key): void
    {
        $all = self::read();
        $all[$package] = Secret::seal(trim($key));
        self::write($all);
    }

    public static function forget(string $package): void
    {
        $all = self::read();
        unset($all[$package]);
        self::write($all);
    }

    /** Lisans sunucusunun gördüğü cihaz: masaüstünde programınki, sunucuda kurulumun anahtarından (32 onaltılık; APP_KEY değişirse yeni cihaz sayılır). */
    public static function device(): string
    {
        $configured = trim((string) config('kodmob.device_id'));
        if (preg_match('/^[A-Za-z0-9_-]{8,128}$/', $configured)) {
            return $configured;
        }

        return substr(hash('sha256', 'kodmob-device|'.config('app.key')), 0, 32);
    }

    /** @return array<string,string> */
    private static function read(): array
    {
        $file = self::file();
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return is_array($data) ? array_filter($data, 'is_string') : [];
    }

    private static function write(array $all): void
    {
        $file = self::file();
        if ($all === []) {
            @unlink($file);

            return;
        }
        @mkdir(dirname($file), 0755, true);
        file_put_contents($file, (string) json_encode($all, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    }

    private static function file(): string
    {
        return storage_path('app/package-licenses.json');
    }
}
