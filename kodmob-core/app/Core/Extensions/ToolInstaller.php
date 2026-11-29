<?php

namespace App\Core\Extensions;

use App\Core\Exceptions\ValidationException;
use App\Core\Modules;
use App\Core\Sites\SiteRegistry;
use App\Core\Sites\Sites;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Console\Output\BufferedOutput;
use ZipArchive;

/**
 * Araç paketini kurar (`php artisan kodmob:add <kaynak>`; docs/arac-paketi.md). Kaynak:
 *
 * - paketin klasörü (kodmob-tool.json kökte ya da tek alt klasörde),
 * - paketin zip'i (GitHub'ın "Download ZIP"i gibi tek üst klasörlü olabilir),
 * - Keşfet kataloğundaki anahtar (github.com/kodmob/kodmob-explore; Marketplace): `download` adresinden indirilir,
 *   `sha256` özeti tutmazsa kurulmaz.
 *
 * Tanım denetlenir (ToolManifest), çatı sürümüyle uyumu ve anahtarın çatının modülleriyle çakışmadığı
 * bakılır; paket `extensions/<anahtar>/`'a kopyalanır. Kurulu paketin üstüne yalnızca `--update` ile.
 *
 * Panelden (Araç Pazarı; docs/modul-sozlesmesi-raporu.md): katalogdaki paket (`fromCatalog`) ya da yüklenen zip
 * (`fromZip`, önce `inspect` ile tanımı okunur; K14), kurulunca tabloları her projede kurulur (`migrate`); `remove`
 * klasörü siler, tabloları ve verisi kalır.
 */
final class ToolInstaller
{
    /** Kopyalanmayan klasörler. */
    private const SKIP = ['.git', 'node_modules', 'vendor', '.idea', '.vscode'];

    /**
     * @return array{key:string,version:string,dir:string,updated:bool}
     */
    public static function add(string $source, string $root, bool $update = false, ?string $catalog = null, bool $catalogOnly = false): array
    {
        $temp = storage_path('framework/kodmob-tool-'.bin2hex(random_bytes(4)));
        try {
            $dir = self::locate(self::fetch($source, $temp, $catalog, $catalogOnly));
            $tool = ToolManifest::read($dir, false);
            $key = $tool->key();
            if (Extensions::reserved($key)) {
                throw ValidationException::field('key', "\"{$key}\" çatının bir modülü; paket kurulamaz.");
            }
            $version = (string) config('kodmob.version');
            if (! $tool->compatible($version)) {
                throw ValidationException::field('kodmob', "Paket çatının {$version} sürümüyle uyumsuz ({$tool->data['kodmob']}).");
            }
            $target = rtrim($root, '/\\').'/'.$key;
            $exists = is_dir($target);
            if ($exists && ! $update) {
                throw ValidationException::field('key', "{$tool->data['label']} zaten kurulu ({$target}); güncellemek için --update.");
            }
            if (realpath($dir) === realpath($target)) {
                throw ValidationException::field('source', 'Paket zaten kurulu olduğu klasörde.');
            }
            if ($exists) {
                File::deleteDirectory($target);
            }
            self::copy($dir, $target);
            Extensions::forget();

            return ['key' => $key, 'version' => $tool->data['version'], 'dir' => $target, 'updated' => $exists];
        } finally {
            File::deleteDirectory($temp);
        }
    }

    /**
     * Panelden: katalogdaki paketi kurar ya da günceller, tablolarını her projede kurar.
     *
     * @return array{key:string,version:string,dir:string,updated:bool,migrations:list<array{site:string,ok:bool,output:string}>}
     */
    public static function fromCatalog(string $key, bool $update = false): array
    {
        if (! preg_match(ToolManifest::KEY, $key)) {
            throw ValidationException::field('key', 'Geçersiz paket anahtarı.');
        }
        $result = self::add($key, Extensions::path(), $update, null, true);

        return $result + ['migrations' => self::migrate($result['dir'])];
    }

    /**
     * Yüklenen zip'in tanımı (kurmadan): anahtar, ad, sürüm, uyum; kuruluysa kurulu sürüm. Tanım ya da zip bozuksa hata.
     *
     * @return array{key:string,label:string,version:string,description:string,author:string,compatible:bool,installed:?string}
     */
    public static function inspect(string $zip): array
    {
        $temp = storage_path('framework/kodmob-tool-'.bin2hex(random_bytes(4)));
        try {
            $tool = ToolManifest::read(self::locate(self::unzip($zip, $temp.'/paket')), false);
            if (Extensions::reserved($tool->key())) {
                throw ValidationException::field('file', "\"{$tool->key()}\" çatının bir modülü; paket olarak kurulamaz.");
            }
            $installed = Extensions::loaded()[$tool->key()] ?? null;

            return [
                'key' => $tool->key(), 'label' => $tool->data['label'], 'version' => $tool->data['version'], 'description' => $tool->data['description'],
                'author' => $tool->data['author'], 'compatible' => $tool->compatible((string) config('kodmob.version')),
                'installed' => $installed?->data['version'],
            ];
        } finally {
            File::deleteDirectory($temp);
        }
    }

    /**
     * Panelden yüklenen zip'i kurar (kuruluysa yalnızca `$update` ile), tablolarını her projede kurar.
     *
     * @return array{key:string,version:string,dir:string,updated:bool,migrations:list<array{site:string,ok:bool,output:string}>}
     */
    public static function fromZip(string $zip, bool $update = false): array
    {
        $result = self::add($zip, Extensions::path(), $update);

        return $result + ['migrations' => self::migrate($result['dir'])];
    }

    /**
     * Paketin tabloları (database/migrations) ana projede ve her alt projede. Bir projenin hatası ötekileri durdurmaz.
     *
     * @return list<array{site:string,ok:bool,output:string}>
     */
    public static function migrate(string $dir): array
    {
        $path = $dir.'/database/migrations';
        if (! is_dir($path)) {
            return [];
        }
        $run = static function () use ($path): string {
            $output = new BufferedOutput;
            Artisan::call('migrate', ['--path' => $path, '--realpath' => true, '--force' => true], $output);

            return trim($output->fetch());
        };
        $results = [['site' => 'main', 'ok' => true, 'output' => $run()]];
        foreach (SiteRegistry::list(false) as $site) {
            if (($site['main'] ?? false) || ($site['key'] ?? '') === '') {
                continue;
            }
            try {
                $results[] = ['site' => (string) $site['key'], 'ok' => true, 'output' => Sites::run((string) $site['key'], $run)];
            } catch (\Throwable $e) {
                $results[] = ['site' => (string) $site['key'], 'ok' => false, 'output' => $e->getMessage()];
            }
        }

        return $results;
    }

    /** Paketi kaldırır: klasörü silinir; tabloları ve verisi kalır (yeniden kurulunca döner). */
    public static function remove(string $key): void
    {
        $tool = Extensions::loaded()[$key] ?? null;
        $dir = Extensions::path().'/'.$key;
        if (! preg_match(ToolManifest::KEY, $key) || ! is_dir($dir) || Extensions::reserved($key)) {
            throw ValidationException::field('key', 'Böyle bir paket kurulu değil.');
        }
        $dependents = array_keys(array_filter(Modules::optional(), static fn (array $m) => in_array($key, (array) ($m['requires'] ?? []), true)));
        if ($dependents !== []) {
            throw ValidationException::field('key', sprintf('%s kaldırılamaz: önce ona takılı %s kaldırılmalı.', $tool?->data['label'] ?? $key, implode(', ', $dependents)));
        }
        File::deleteDirectory($dir);
        Extensions::forget();
    }

    /**
     * Paketin zip'i (`kodmob:tool pack`; katalog ve "Zip'ten yükle" için): `<anahtar>-<sürüm>.zip`, içinde tek üst
     * klasör `<anahtar>/`; geliştirme klasörleri (.git, node_modules…) girmez. Tanım önce denetlenir.
     *
     * @return array{key:string,version:string,file:string,sha256:string,label:string,description:string,author:string,license:string,kodmob:string,homepage:string}
     */
    public static function pack(string $dir, string $out): array
    {
        $tool = ToolManifest::read($dir, false);
        File::ensureDirectoryExists($out);
        $file = rtrim((string) realpath($out), '/\\').DIRECTORY_SEPARATOR.$tool->key().'-'.$tool->data['version'].'.zip';
        @unlink($file);
        $zip = new ZipArchive;
        if ($zip->open($file, ZipArchive::CREATE) !== true) {
            throw ValidationException::field('out', "Zip yazılamadı: {$file}");
        }
        $base = rtrim(str_replace('\\', '/', (string) realpath($dir)), '/');
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS));
        $files = [];
        foreach ($iterator as $item) {
            /** @var \SplFileInfo $item */
            $relative = substr(str_replace('\\', '/', $item->getPathname()), strlen($base) + 1);
            if ($item->isFile() && ! array_intersect(explode('/', $relative), self::SKIP)) {
                $files[$relative] = $item->getPathname();
            }
        }
        // Sıra sabit: aynı kaynaktan aynı zip (özet değişmesin diye zaman da sabit).
        ksort($files);
        foreach ($files as $relative => $path) {
            $zip->addFile($path, $tool->key().'/'.$relative);
            $zip->setMtimeName($tool->key().'/'.$relative, 1704067200);
        }
        $zip->close();

        return ['key' => $tool->key(), 'version' => $tool->data['version'], 'file' => $file, 'sha256' => hash_file('sha256', $file)]
            + array_intersect_key($tool->data, array_flip(['label', 'description', 'author', 'license', 'kodmob', 'homepage']));
    }

    /** Kaynağı okunur bir klasöre çevirir (zip açılır, katalogdaki paket indirilir). `$catalogOnly`: yalnızca katalog. */
    private static function fetch(string $source, string $temp, ?string $catalog, bool $catalogOnly = false): string
    {
        if (! $catalogOnly && is_dir($source)) {
            return $source;
        }
        if (! $catalogOnly && is_file($source)) {
            return self::unzip($source, $temp.'/paket');
        }
        if (! preg_match(ToolManifest::KEY, $source)) {
            throw ValidationException::field('source', "Klasör, zip ya da katalogdaki bir anahtar olmalı: {$source}");
        }
        if ($catalog === null) {
            Marketplace::refresh(true);
        }
        $entry = Marketplace::find($source, $catalog);
        if ($entry === null) {
            throw ValidationException::field('source', "Katalogda yok: {$source} (klasör ya da zip ile kurulabilir).");
        }
        if (! str_starts_with($entry['download'], 'https://') || ! preg_match('/^[0-9a-f]{64}$/', $entry['sha256'])) {
            throw ValidationException::field('source', "Katalog kaydı eksik: {$source} (https indirme adresi ve sha256 gerekli).");
        }
        $response = Http::timeout(60)->get($entry['download']);
        if (! $response->successful()) {
            throw ValidationException::field('source', "Paket indirilemedi ({$response->status()}): {$entry['download']}");
        }
        if (! hash_equals($entry['sha256'], hash('sha256', $response->body()))) {
            throw ValidationException::field('source', 'İndirilen paketin özeti katalogdakiyle aynı değil; kurulmadı.');
        }
        File::ensureDirectoryExists($temp);
        file_put_contents($zip = $temp.'/paket.zip', $response->body());

        return self::unzip($zip, $temp.'/paket');
    }

    private static function unzip(string $file, string $dir): string
    {
        $zip = new ZipArchive;
        if ($zip->open($file) !== true) {
            throw ValidationException::field('source', "Zip açılamadı: {$file}");
        }
        // Zip'teki yol klasör dışına çıkamaz (../, mutlak yol).
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = str_replace('\\', '/', (string) $zip->getNameIndex($i));
            if (preg_match('#(^|/)\.\.(/|$)#', $name) || str_starts_with($name, '/') || preg_match('#^[A-Za-z]:#', $name)) {
                $zip->close();
                throw ValidationException::field('source', "Pakette geçersiz yol: {$name}");
            }
        }
        File::ensureDirectoryExists($dir);
        $zip->extractTo($dir);
        $zip->close();

        return $dir;
    }

    /** Tanımın olduğu klasör: kök ya da tek alt klasör. */
    private static function locate(string $dir): string
    {
        $dir = rtrim($dir, '/\\');
        if (is_file($dir.'/'.ToolManifest::FILE)) {
            return $dir;
        }
        $subs = array_values(array_filter(glob($dir.'/*', GLOB_ONLYDIR) ?: [], static fn ($d) => is_file($d.'/'.ToolManifest::FILE)));
        if (count($subs) === 1) {
            return $subs[0];
        }
        throw ValidationException::field('source', 'Pakette '.ToolManifest::FILE.' bulunamadı.');
    }

    private static function copy(string $from, string $to): void
    {
        File::ensureDirectoryExists($to);
        foreach (new \FilesystemIterator($from, \FilesystemIterator::SKIP_DOTS) as $item) {
            /** @var \SplFileInfo $item */
            if (in_array($item->getFilename(), self::SKIP, true)) {
                continue;
            }
            $target = $to.'/'.$item->getFilename();
            $item->isDir() ? self::copy($item->getPathname(), $target) : copy($item->getPathname(), $target);
        }
    }
}
