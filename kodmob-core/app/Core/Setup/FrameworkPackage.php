<?php

namespace App\Core\Setup;

use App\Core\Exceptions\ValidationException;
use Symfony\Component\Process\Process;
use ZipArchive;

/**
 * Çatı paketi (`php artisan kodmob:pack`): kodmob.json'daki çatı dosyaları + kilit (kodmob.lock.json:
 * sürüm ve özetler) tek zip'te. Projeler `kodmob:upgrade --from=<zip>` ile bundan günceller. Projenin
 * dosyaları (profiller, app/Project, config/project.php…) pakete girmez.
 */
final class FrameworkPackage
{
    /** @return array{file:string,count:int,version:string} */
    public static function build(FrameworkFiles $framework, string $outDir): array
    {
        $files = $framework->scan();
        if (! $files) {
            throw ValidationException::field('root', 'Pakete girecek çatı dosyası yok (kodmob.json desenleri).');
        }
        @mkdir($outDir, 0755, true);
        $version = $framework->manifest['version'];
        $target = rtrim($outDir, '/\\').'/'.$framework->manifest['name'].'-'.$version.'.zip';
        @unlink($target);

        $zip = new ZipArchive;
        if ($zip->open($target, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw ValidationException::field('out', "Paket yazılamadı: {$target}");
        }
        foreach (array_keys($files) as $path) {
            $zip->addFile($framework->root.'/'.$path, $path);
        }
        // Birleştirilen dosyalar (.gitignore) da gider; kilitte değil: güncelleme eksik satırlarını ekler.
        foreach ($framework->manifest['merge'] as $path) {
            if (is_file($framework->root.'/'.$path)) {
                $zip->addFile($framework->root.'/'.$path, $path);
            }
        }
        // Çatının tanımı da gider (güncelleme yeni desenleri alır; kilitte değil, projenin desenleri birleşir).
        $zip->addFile($framework->root.'/'.FrameworkFiles::MANIFEST, FrameworkFiles::MANIFEST);
        ksort($files);
        $zip->addFromString(FrameworkFiles::LOCK, json_encode([
            'name' => $framework->manifest['name'],
            'version' => $version,
            'files' => $files,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
        $zip->close();

        return ['file' => $target, 'count' => count($files), 'version' => $version];
    }

    /**
     * Pakete girecek çatı dosyalarından commit'lenmemiş olanlar (değişmiş, eklenmiş, izlenmeyen, silinmiş): paket
     * dosyaları diskten okur (`scan`), commit'ten değil. Aynı depoda yarım kalmış başka bir iş (yeni modül, kaydedilmemiş
     * değişiklik) böylece pakete ve onu alan projelere sızardı; `kodmob:pack` bunları gösterip durur (`--allow-dirty`).
     * Kök bir git deposunda değilse (açılmış paket, test ağacı) ya da git yoksa boş döner.
     *
     * @return list<string> kökten göreli yollar
     */
    public static function uncommitted(FrameworkFiles $framework): array
    {
        $git = static function (array $args) use ($framework): ?string {
            $process = new Process(['git', ...$args], $framework->root);
            $process->run();

            return $process->isSuccessful() ? $process->getOutput() : null;
        };
        // Yollar deponun kökünden gelir; kök deponun alt klasörüyse öneki atılır.
        $prefix = $git(['rev-parse', '--show-prefix']);
        $status = $prefix === null ? null : $git(['status', '--porcelain=v1', '-z', '--untracked-files=all', '--', '.']);
        if ($status === null) {
            return [];
        }
        $prefix = trim($prefix);
        $entries = explode("\0", rtrim($status, "\0"));
        $out = [];
        for ($i = 0; $i < count($entries); $i++) {
            $entry = $entries[$i];
            if (strlen($entry) < 4) {
                continue;
            }
            $code = substr($entry, 0, 2);
            $path = substr($entry, 3);
            // Yeniden adlandırma / kopya: ardından eski yol gelir.
            if ($code[0] === 'R' || $code[0] === 'C') {
                $i++;
            }
            if ($prefix !== '' && str_starts_with($path, $prefix)) {
                $path = substr($path, strlen($prefix));
            }
            // Pakete giren her şey: çatının dosyaları, birleştirilenler (.gitignore) ve çatının tanımı (kodmob.json).
            if ($framework->owns($path) || in_array($path, [...$framework->manifest['merge'], FrameworkFiles::MANIFEST], true)) {
                $out[] = $path;
            }
        }
        sort($out);

        return array_values(array_unique($out));
    }

    /** Çatının geliştirildiği depoyu işaretleyen dosya (kökte); ürün depolarına girmez. */
    public const SOURCE_MARKER = '.kodmob-source';

    /**
     * Paketi (zip, açılmış klasör ya da çatının kaynak deposu) okunur hale getirir: klasör yolu ve kilidi.
     * Kaynak depo (kökte .kodmob-source) zip'siz kullanılır: paket commit'lenmiş halden üretilir (git archive;
     * `$ref` boşsa kodmob.json sürümünün etiketi `v<sürüm>`, etiket yoksa HEAD), yarım iş pakete giremez.
     *
     * @return array{dir:string,lock:array{name:string,version:string,files:array<string,string>},temp:bool,ref?:string}
     */
    public static function open(string $source, string $tempDir, ?string $ref = null): array
    {
        if (is_dir($source) && is_file(rtrim($source, '/\\').'/'.self::SOURCE_MARKER)) {
            return self::fromSource(rtrim($source, '/\\'), $tempDir, $ref);
        }
        $temp = false;
        if (is_file($source)) {
            $zip = new ZipArchive;
            if ($zip->open($source) !== true) {
                throw ValidationException::field('from', "Paket açılamadı: {$source}");
            }
            $dir = rtrim($tempDir, '/\\').'/kodmob-upgrade-'.bin2hex(random_bytes(4));
            @mkdir($dir, 0755, true);
            // Zip'teki yol klasör dışına çıkamaz (../).
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if (str_contains($name, '..') || str_starts_with($name, '/') || preg_match('#^[A-Za-z]:#', $name)) {
                    $zip->close();
                    throw ValidationException::field('from', "Pakette geçersiz yol: {$name}");
                }
            }
            $zip->extractTo($dir);
            $zip->close();
            $source = $dir;
            $temp = true;
        }
        $lockFile = rtrim($source, '/\\').'/'.FrameworkFiles::LOCK;
        $lock = is_file($lockFile) ? json_decode((string) file_get_contents($lockFile), true) : null;
        if (! is_array($lock) || ! is_array($lock['files'] ?? null)) {
            throw ValidationException::field('from', "Pakette kilit yok: {$lockFile} (paket kodmob:pack ile üretilir).");
        }

        return ['dir' => rtrim($source, '/\\'), 'lock' => ['name' => (string) ($lock['name'] ?? ''), 'version' => (string) ($lock['version'] ?? ''), 'files' => $lock['files']], 'temp' => $temp];
    }

    /**
     * Kaynak depodan paket: `git archive <ref>` geçici klasöre açılır, kilit oradaki çatı dosyalarından hesaplanır.
     *
     * @return array{dir:string,lock:array{name:string,version:string,files:array<string,string>},temp:bool,ref:string}
     */
    private static function fromSource(string $repo, string $tempDir, ?string $ref): array
    {
        $git = static function (array $args) use ($repo): string {
            $process = new Process(['git', ...$args], $repo);
            $process->run();
            if (! $process->isSuccessful()) {
                throw ValidationException::field('from', 'Kaynak depo okunamadı (git '.implode(' ', $args).'): '.trim($process->getErrorOutput()));
            }

            return $process->getOutput();
        };
        if ($ref === null || $ref === '') {
            $manifest = json_decode($git(['show', 'HEAD:'.FrameworkFiles::MANIFEST]), true);
            $tag = 'v'.(string) ($manifest['version'] ?? '');
            $ref = trim($git(['tag', '--list', $tag])) === $tag ? $tag : 'HEAD';
        }
        $dir = rtrim($tempDir, '/\\').'/kodmob-upgrade-'.bin2hex(random_bytes(4));
        @mkdir($dir, 0755, true);
        $archive = $dir.'.zip';
        $git(['archive', '--format=zip', '-o', $archive, $ref]);
        $zip = new ZipArchive;
        if ($zip->open($archive) !== true) {
            @unlink($archive);
            throw ValidationException::field('from', "Kaynak deponun arşivi açılamadı ({$ref}).");
        }
        $zip->extractTo($dir);
        $zip->close();
        @unlink($archive);

        $framework = FrameworkFiles::load($dir);
        $files = $framework->scan();
        $framework->writeLock($files);

        return ['dir' => $dir, 'lock' => ['name' => $framework->manifest['name'], 'version' => $framework->manifest['version'], 'files' => $files], 'temp' => true, 'ref' => $ref];
    }
}
