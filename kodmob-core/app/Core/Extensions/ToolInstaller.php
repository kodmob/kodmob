<?php

namespace App\Core\Extensions;

use App\Core\Exceptions\ValidationException;
use App\Core\Http\MessageCatalog;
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
 *   `sha256` özeti tutmazsa kurulmaz. Ücretli paket (lisans sunucusu tanımlı) anahtarla: kod lisans sunucusunun
 *   verdiği adresten gelir (PackageLicenses); anahtar kurulumda saklanır, güncellemede yeniden sorulmaz.
 *
 * Katalogdaki vitrin kopyası (`"shell": true`: ücretli paketin tanımı ve belgeleri, kodu yok) hiçbir kaynaktan kurulmaz;
 * indirilen paketin anahtarı istenenle aynı olmalı.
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
    public static function add(string $source, string $root, bool $update = false, ?string $catalog = null, bool $catalogOnly = false, ?string $license = null): array
    {
        $temp = storage_path('framework/kodmob-tool-'.bin2hex(random_bytes(4)));
        try {
            [$fetched, $usedLicense] = self::fetch($source, $temp, $catalog, $catalogOnly, $license);
            $dir = self::locate($fetched);
            $tool = ToolManifest::read($dir, false);
            $key = $tool->key();
            if (! empty($tool->data['shell'])) {
                throw ValidationException::field('source', MessageCatalog::format('{name}: bu ücretli paketin vitrin kopyası (kodu yok); satın alınca lisans anahtarıyla kurulur.', ['name' => $tool->data['label']]));
            }
            if (preg_match(ToolManifest::KEY, $source) && ! is_dir($source) && ! is_file($source) && $key !== $source) {
                throw ValidationException::field('source', MessageCatalog::format('İndirilen paket başka bir paket ({key}); kurulmadı.', ['key' => $key]));
            }
            if (Extensions::reserved($key)) {
                throw ValidationException::field('key', MessageCatalog::format('"{key}" çatının bir modülü; paket kurulamaz.', ['key' => $key]));
            }
            $version = (string) config('kodmob.version');
            if (! $tool->compatible($version)) {
                throw ValidationException::field('kodmob', MessageCatalog::format('Paket çatının {version} sürümüyle uyumsuz ({needs}).', ['version' => $version, 'needs' => $tool->data['kodmob']]));
            }
            $target = rtrim($root, '/\\').'/'.$key;
            $exists = is_dir($target);
            if ($exists && ! $update) {
                throw ValidationException::field('key', MessageCatalog::format('{name} zaten kurulu ({dir}); güncellemek için --update.', ['name' => $tool->data['label'], 'dir' => $target]));
            }
            if (realpath($dir) === realpath($target)) {
                throw ValidationException::field('source', 'Paket zaten kurulu olduğu klasörde.');
            }
            if ($exists) {
                File::deleteDirectory($target);
            }
            self::copy($dir, $target);
            Extensions::forget();
            if ($usedLicense !== null) {
                PackageLicenses::remember($key, $usedLicense);
            }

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
    public static function fromCatalog(string $key, bool $update = false, ?string $license = null): array
    {
        if (! preg_match(ToolManifest::KEY, $key)) {
            throw ValidationException::field('key', 'Geçersiz paket anahtarı.');
        }
        $result = self::add($key, Extensions::path(), $update, null, true, $license);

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
                throw ValidationException::field('file', MessageCatalog::format('"{key}" çatının bir modülü; paket olarak kurulamaz.', ['key' => $tool->key()]));
            }
            if (! empty($tool->data['shell'])) {
                throw ValidationException::field('file', MessageCatalog::format('{name}: bu ücretli paketin vitrin kopyası (kodu yok); satın alınca lisans anahtarıyla kurulur.', ['name' => $tool->data['label']]));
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
        $dependents = Modules::dependents($key);
        if ($dependents !== []) {
            throw ValidationException::field('key', MessageCatalog::format('{name} kaldırılamaz: önce ona takılı {dependents} kaldırılmalı.', ['name' => $tool?->data['label'] ?? $key, 'dependents' => implode(', ', $dependents)]));
        }
        if (is_link($dir)) {
            // Kaynağa bağlantı (çatının deposu, tools/paketler.mjs bagla): yalnızca bağlantı kalkar; deleteDirectory
            // bağlantının içine girip kaynağı silerdi. Linux'ta unlink, Windows'ta dizin bağlantısı rmdir ile kalkar.
            @unlink($dir) || @rmdir($dir);
        } else {
            File::deleteDirectory($dir);
        }
        Extensions::forget();
        PackageLicenses::forget($key);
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
            throw ValidationException::field('out', MessageCatalog::format('Zip yazılamadı: {file}', ['file' => $file]));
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

    /**
     * Kaynağı okunur bir klasöre çevirir (zip açılır, katalogdaki paket indirilir). `$catalogOnly`: yalnızca katalog.
     * Ücretli paket anahtarla (verilen ya da saklanan): indirme adresini ve özeti lisans sunucusu verir.
     *
     * @return array{0:string,1:?string} klasör, kullanılan lisans anahtarı
     */
    private static function fetch(string $source, string $temp, ?string $catalog, bool $catalogOnly = false, ?string $license = null): array
    {
        if (! $catalogOnly && is_dir($source)) {
            return [$source, null];
        }
        if (! $catalogOnly && is_file($source)) {
            return [self::unzip($source, $temp.'/paket'), null];
        }
        if (! preg_match(ToolManifest::KEY, $source)) {
            throw ValidationException::field('source', MessageCatalog::format('Klasör, zip ya da katalogdaki bir anahtar olmalı: {source}', ['source' => $source]));
        }
        if ($catalog === null) {
            Marketplace::refresh(true);
        }
        $entry = Marketplace::find($source, $catalog);
        if ($entry === null) {
            throw ValidationException::field('source', MessageCatalog::format('Katalogda yok: {source} (klasör ya da zip ile kurulabilir).', ['source' => $source]));
        }
        $used = null;
        if (PackageLicenses::required($entry)) {
            $used = trim((string) $license) !== '' ? trim((string) $license) : PackageLicenses::key($source);
            if ($used === null) {
                throw ValidationException::field('license', MessageCatalog::format('{name} ücretli: satın alın ({url}), gelen lisans anahtarıyla kurun (panelde Anahtarla kur; komutla --license=).', ['name' => $entry['label'], 'url' => $entry['commercial']['purchase_url']]));
            }
            $grant = PackageLicenses::grant($entry, $used);
            [$url, $sha, $from] = [$grant['url'], $grant['sha256'], 'lisans sunucusunun verdiğiyle'];
        } else {
            if (! str_starts_with($entry['download'], 'https://') || ! preg_match('/^[0-9a-f]{64}$/', $entry['sha256'])) {
                throw ValidationException::field('source', MessageCatalog::format('Katalog kaydı eksik: {source} (https indirme adresi ve sha256 gerekli).', ['source' => $source]));
            }
            [$url, $sha, $from] = [$entry['download'], $entry['sha256'], 'katalogdakiyle'];
        }
        $response = Http::timeout(60)->get($url);
        if (! $response->successful()) {
            throw ValidationException::field('source', MessageCatalog::format('Paket indirilemedi ({status}): {url}', ['status' => $response->status(), 'url' => $url]));
        }
        if (! hash_equals($sha, hash('sha256', $response->body()))) {
            throw ValidationException::field('source', MessageCatalog::format('İndirilen paketin özeti {from} aynı değil; kurulmadı.', ['from' => $from]));
        }
        File::ensureDirectoryExists($temp);
        file_put_contents($zip = $temp.'/paket.zip', $response->body());

        return [self::unzip($zip, $temp.'/paket'), $used];
    }

    private static function unzip(string $file, string $dir): string
    {
        $zip = new ZipArchive;
        if ($zip->open($file) !== true) {
            throw ValidationException::field('source', MessageCatalog::format('Zip açılamadı: {file}', ['file' => $file]));
        }
        // Zip'teki yol klasör dışına çıkamaz (../, mutlak yol).
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = str_replace('\\', '/', (string) $zip->getNameIndex($i));
            if (preg_match('#(^|/)\.\.(/|$)#', $name) || str_starts_with($name, '/') || preg_match('#^[A-Za-z]:#', $name)) {
                $zip->close();
                throw ValidationException::field('source', MessageCatalog::format('Pakette geçersiz yol: {name}', ['name' => $name]));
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
        throw ValidationException::field('source', MessageCatalog::format('Pakette {file} bulunamadı.', ['file' => ToolManifest::FILE]));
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
