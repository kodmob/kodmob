<?php

namespace App\Core\Setup;

use App\Core\Exceptions\ValidationException;

/**
 * Çatı güncellemesi (`php artisan kodmob:upgrade --from=<paket>`). Üç özet karşılaştırılır: projenin
 * kilidi (kurulu sürümde dosyanın özeti), projedeki dosya, yeni sürümdeki dosya.
 *
 *   projede değişmemiş            → yeni sürümle değişir (yoksa eklenir)
 *   projede değişmiş, çatıda da   → dokunulmaz; yenisi yanına `<dosya>.kodmob-new` (elle birleştirilir)
 *   projede değişmiş, çatıda değil → dokunulmaz
 *   yeni sürümden kalkmış         → projede değişmemişse silinir, değişmişse bırakılır (uyarı); eski resmî modülün
 *                                   projede kullanılan dosyası `extensions/`'a taşınır (LEGACY_MODULES)
 *   projenin dosyası (kodmob.json `project`) → hiç dokunulmaz
 *   birleştirilen dosya (kodmob.json `merge`, .gitignore) → çatının eksik satırları sona eklenir (yoksa eklenir)
 *   üretilen dosya (kodmob.json `generated`) → çakışma yerine yenisi; proje yeniden üretir
 *
 * Sonunda kilit ve kodmob.json yeni sürüme yazılır (projenin eklediği `project` desenleri kalır; çatının
 * bir dosyasını bilerek değiştiren proje onu oraya ekleyebilir). `plan()` yazmadan gösterir (--dry-run).
 */
final class Upgrader
{
    public const NEW_SUFFIX = '.kodmob-new';

    /**
     * 4.11'e kadar çatıyla gelen modüllerin klasörü. 4.11'den beri bu modüller Keşfet paketidir: güncellemede projenin
     * kullandıkları (profilin `modules` listesi, `.env` KODMOB_MODULES ve bunların `requires`'ı) silinmez, `extensions/`'a
     * taşınır (`adopt`); kullanılmayanlar silinir, gerekirse `php artisan kodmob:add <anahtar>` ile gelir.
     */
    public const LEGACY_MODULES = 'kodmob-core/modules/';

    public const PACKAGES = 'kodmob-core/extensions/';

    /** @param array{dir:string,lock:array{name:string,version:string,files:array<string,string>}} $package */
    public function __construct(private readonly FrameworkFiles $project, private readonly array $package) {}

    /**
     * @return list<array{path:string,action:string,to?:string}> action: add | update | merge | regenerate | conflict | keep | delete | orphan | removed | adopt (`to`: yeni yeri)
     */
    public function plan(): array
    {
        $old = $this->project->lock();
        if ($old === null) {
            throw ValidationException::field('lock', 'Projede kodmob.lock.json yok: kurulu çatı sürümü bilinmiyor. Değiştirilmemiş bir kurulumda `php artisan kodmob:lock` ile oluşturun.');
        }
        $oldFiles = $old['files'];
        $newFiles = $this->package['lock']['files'];
        $newManifest = $this->packageManifest();
        $projectPatterns = array_merge($this->project->manifest['project'], $newManifest['project'] ?? []);

        $generated = array_values(array_map('strval', (array) ($newManifest['generated'] ?? [])));
        $plan = [];
        foreach ($newFiles as $path => $newHash) {
            if (FrameworkFiles::matches($path, $projectPatterns)) {
                continue;
            }
            $local = $this->localHash($path);
            $before = $oldFiles[$path] ?? null;
            $action = match (true) {
                $local === $newHash => null,
                $local === null && $before === null => 'add',
                $local === null => $before === $newHash ? 'removed' : 'conflict',
                $local === $before => 'update',
                $before === $newHash => 'keep',
                default => 'conflict',
            };
            // Üretilen dosya: projedeki kopya türetilmiştir; çatı değiştiyse yenisi yazılır, proje yeniden üretir.
            if (in_array($path, $generated, true) && in_array($action, ['conflict', 'keep'], true)) {
                $action = $action === 'conflict' ? 'regenerate' : null;
            }
            if ($action !== null) {
                $plan[] = ['path' => $path, 'action' => $action];
            }
        }
        $merge = array_values(array_map('strval', (array) ($newManifest['merge'] ?? [])));
        foreach ($merge as $path) {
            $source = $this->package['dir'].'/'.$path;
            if (! is_file($source) || FrameworkFiles::matches($path, $projectPatterns)) {
                continue;
            }
            $local = $this->project->root.'/'.$path;
            if (! is_file($local)) {
                $plan[] = ['path' => $path, 'action' => 'add'];
            } elseif (self::mergeLines((string) file_get_contents($local), (string) file_get_contents($source)) !== null) {
                $plan[] = ['path' => $path, 'action' => 'merge'];
            }
        }
        $adopt = $this->adoptedModules($oldFiles, $newFiles);
        foreach ($oldFiles as $path => $before) {
            if (isset($newFiles[$path]) || in_array($path, $merge, true) || FrameworkFiles::matches($path, $projectPatterns)) {
                continue;
            }
            $local = $this->localHash($path);
            if ($local === null) {
                continue;
            }
            $module = self::legacyModule($path);
            if ($module !== null && in_array($module, $adopt, true)) {
                $plan[] = ['path' => $path, 'action' => 'adopt', 'to' => self::PACKAGES.substr($path, strlen(self::LEGACY_MODULES))];

                continue;
            }
            $plan[] = ['path' => $path, 'action' => $local === $before ? 'delete' : 'orphan'];
        }
        usort($plan, static fn ($a, $b) => strcmp($a['path'], $b['path']));

        return $plan;
    }

    /**
     * Planı uygular ve kilidi yeni sürüme yazar.
     *
     * @param  list<array{path:string,action:string,to?:string}>  $plan
     */
    public function apply(array $plan): void
    {
        $root = $this->project->root;
        foreach ($plan as $step) {
            $target = $root.'/'.$step['path'];
            $source = $this->package['dir'].'/'.$step['path'];
            switch ($step['action']) {
                case 'add':
                case 'update':
                case 'regenerate':
                    @mkdir(dirname($target), 0755, true);
                    copy($source, $target);
                    break;
                case 'conflict':
                    @mkdir(dirname($target), 0755, true);
                    copy($source, $target.self::NEW_SUFFIX);
                    break;
                case 'merge':
                    $merged = self::mergeLines((string) file_get_contents($target), (string) file_get_contents($source));
                    if ($merged !== null) {
                        file_put_contents($target, $merged);
                    }
                    break;
                case 'delete':
                    @unlink($target);
                    break;
                case 'adopt':
                    $to = $root.'/'.$step['to'];
                    @mkdir(dirname($to), 0755, true);
                    if (is_file($target) && @rename($target, $to)) {
                        self::removeEmptyParents(dirname($target), $root.'/'.rtrim(self::LEGACY_MODULES, '/'));
                    }
                    break;
            }
        }
        // Silinen dosyanın boşalan klasörü de gider: git boş klasörü izlemez, ama klasörü tarayan derleme (yasal belgeler,
        // bloklar) onu yarım kayıt sanar. Eski modül klasörü boşalırsa kendisi de gider; öbürlerinde proje kökü kalır.
        foreach ($plan as $step) {
            if ($step['action'] === 'delete') {
                $legacy = str_starts_with($step['path'], self::LEGACY_MODULES);
                self::removeEmptyParents(dirname($root.'/'.$step['path']), $legacy ? $root.'/'.rtrim(self::LEGACY_MODULES, '/') : $root);
            }
        }
        // Çatının tanımı yeni sürümünkidir; projenin eklediği proje desenleri korunur.
        $manifest = $this->packageManifest();
        if ($manifest) {
            $manifest['project'] = array_values(array_unique(array_merge((array) ($manifest['project'] ?? []), $this->project->manifest['project'])));
            file_put_contents($root.'/'.FrameworkFiles::MANIFEST, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
        }
        $this->project->writeLock($this->package['lock']['files'], $this->package['lock']['version']);
    }

    /**
     * Birleştirilen dosya (.gitignore): çatının projede olmayan satırları, bölüm bölüm (boş satırla ayrılan blok ve
     * yorumlarıyla) projenin dosyasının sonuna. Projenin satırları ve sırası kalır; satır sonu projenin dosyasınınki.
     *
     * @return string|null yeni içerik; eklenecek satır yoksa null
     */
    public static function mergeLines(string $project, string $framework): ?string
    {
        $eol = str_contains($project, "\r\n") ? "\r\n" : "\n";
        $have = [];
        foreach (preg_split('/\R/', $project) ?: [] as $line) {
            if (trim($line) !== '') {
                $have[trim($line)] = true;
            }
        }
        $blocks = [];
        foreach (preg_split('/\n[ \t]*\n/', trim(str_replace("\r\n", "\n", $framework))) ?: [] as $block) {
            $lines = [];
            $added = false;
            foreach (explode("\n", $block) as $line) {
                $rule = trim($line);
                if (str_starts_with($rule, '#')) {
                    $lines[] = rtrim($line);
                } elseif ($rule !== '' && ! isset($have[$rule])) {
                    $have[$rule] = true;
                    $lines[] = $rule;
                    $added = true;
                }
            }
            if ($added) {
                $blocks[] = implode($eol, $lines);
            }
        }
        if ($blocks === []) {
            return null;
        }
        $head = rtrim($project, "\r\n");

        return ($head === '' ? '' : $head.$eol.$eol).implode($eol.$eol, $blocks).$eol;
    }

    /** `kodmob-core/modules/<anahtar>/…` yolundaki modülün anahtarı (değilse null). */
    private static function legacyModule(string $path): ?string
    {
        return str_starts_with($path, self::LEGACY_MODULES) && preg_match('#^([a-z][a-z0-9-]*)/.#', substr($path, strlen(self::LEGACY_MODULES)), $m) ? $m[1] : null;
    }

    /**
     * Yeni sürümde çatıdan kalkan, projenin kullandığı ve henüz paket olarak kurulmamış eski modüller (bağımlılıklarıyla).
     *
     * @param  array<string,string>  $oldFiles
     * @param  array<string,string>  $newFiles
     * @return list<string>
     */
    private function adoptedModules(array $oldFiles, array $newFiles): array
    {
        $gone = [];
        foreach (array_keys($oldFiles) as $path) {
            $key = self::legacyModule($path);
            if ($key !== null && ! isset($newFiles[$path]) && is_file($this->project->root.'/'.self::LEGACY_MODULES.$key.'/kodmob-tool.json')) {
                $gone[$key] = true;
            }
        }
        $queue = array_values(array_filter($this->usedModules(), static fn ($key) => isset($gone[$key])));
        $adopt = [];
        while ($queue !== []) {
            $key = array_shift($queue);
            if (isset($adopt[$key]) || is_dir($this->project->root.'/'.self::PACKAGES.$key)) {
                continue;
            }
            $adopt[$key] = true;
            $manifest = json_decode((string) @file_get_contents($this->project->root.'/'.self::LEGACY_MODULES.$key.'/kodmob-tool.json'), true);
            foreach ((array) ($manifest['requires'] ?? []) as $needed) {
                if (isset($gone[(string) $needed])) {
                    $queue[] = (string) $needed;
                }
            }
        }

        return array_keys($adopt);
    }

    /**
     * Projenin açtığı modüller: profillerin `modules` listesi (kodmob-frontend/src/profiles/<ad>/site.config.js) ve
     * `.env` KODMOB_MODULES. Panelden eklenen (veritabanındaki) modül burada görünmez: Keşfet'ten kurulur.
     *
     * @return list<string>
     */
    private function usedModules(): array
    {
        $root = $this->project->root;
        $keys = [];
        foreach (glob($root.'/kodmob-frontend/src/profiles/*/site.config.js') ?: [] as $file) {
            if (preg_match_all('/\bmodules\s*:\s*\[([^\]]*)\]/', (string) file_get_contents($file), $lists)) {
                foreach ($lists[1] as $list) {
                    preg_match_all('/[\'"]([a-z][a-z0-9-]*)[\'"]/', $list, $m);
                    array_push($keys, ...$m[1]);
                }
            }
        }
        if (preg_match('/^KODMOB_MODULES=(.*)$/m', (string) @file_get_contents($root.'/kodmob-core/.env'), $m)) {
            array_push($keys, ...array_filter(array_map('trim', explode(',', trim($m[1], " \t\r\"'")))));
        }

        return array_values(array_unique($keys));
    }

    /** Boşalan klasörleri `$stop`'a kadar yukarı doğru siler ($stop da boşsa o da gider). */
    private static function removeEmptyParents(string $dir, string $stop): void
    {
        $stop = rtrim(str_replace('\\', '/', $stop), '/');
        $dir = rtrim(str_replace('\\', '/', $dir), '/');
        while (str_starts_with($dir, $stop) && is_dir($dir) && (scandir($dir) ?: []) === ['.', '..']) {
            @rmdir($dir);
            if ($dir === $stop) {
                break;
            }
            $dir = dirname($dir);
        }
    }

    private function localHash(string $path): ?string
    {
        $file = $this->project->root.'/'.$path;

        return is_file($file) ? FrameworkFiles::hash($file) : null;
    }

    /** @return array<string,mixed> */
    private function packageManifest(): array
    {
        $file = $this->package['dir'].'/'.FrameworkFiles::MANIFEST;
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return is_array($data) ? $data : [];
    }
}
