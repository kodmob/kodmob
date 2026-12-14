<?php

namespace App\Modules\System\Console;

use App\Core\Exceptions\ValidationException;
use App\Core\Extensions\Extensions;
use App\Core\Extensions\ToolInstaller;
use App\Core\Extensions\ToolLint;
use App\Core\Extensions\ToolManifest;
use App\Core\Extensions\ToolScaffold;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

/**
 * Araç paketleri (kodmob-core/extensions/<anahtar>/; App\Core\Extensions, docs/arac-paketi.md):
 *   php artisan kodmob:tool new stok-takibi --label="Stok takibi"   iskelet (modül, uç, panel sayfası, test)
 *   php artisan kodmob:tool new stok-takibi --ticari                 ücretli modül: ticari LICENSE + sözleşme şablonu
 *   php artisan kodmob:tool check stok-takibi                        tanım, uyum ve kural denetimi (klasör yolu da olur; --strict uyarıyı hata sayar)
 *   php artisan kodmob:tool list                                     kurulu ve yüklenemeyen paketler
 *   php artisan kodmob:tool pack ../explore/kodmob-stripe-integration --out=../explore/dist   paketin zip'i ve özeti
 *   php artisan kodmob:add <klasör | zip | katalogdaki anahtar>      paketi kurar (--update: üstüne yazar; ücretli
 *                                                                   paket --license=<KML1 anahtarı> ile)
 */
final class ToolCommand extends Command
{
    protected $signature = 'kodmob:tool {action : new | check | list | pack} {key?} {--label= : Aracın adı} {--author= : Yazar (LICENSE ve tanım)} {--ticari : new: ücretli modül (MIT yerine ticari LICENSE + LISANS-SOZLESMESI.md şablonu)} {--path= : Paketlerin klasörü; boşsa kodmob-core/extensions} {--out= : pack: zip\'in yazılacağı klasör} {--json : pack: sonucu JSON olarak yaz} {--strict : check: kural uyarılarını (tablo öneki, yedek) hata say}';

    protected $description = 'Araç paketi: iskelet, denetim, liste';

    public function handle(): int
    {
        $action = (string) $this->argument('action');
        $key = $this->argument('key');
        $root = rtrim((string) $this->option('path') ?: Extensions::path(), '/\\');
        try {
            if ($action === 'list') {
                foreach (Extensions::loaded() as $name => $tool) {
                    $this->line("  {$name}  {$tool->data['version']}  {$tool->data['label']} ({$tool->data['author']}, {$tool->data['license']})");
                }
                foreach (Extensions::problems() as $name => $problem) {
                    $this->warn("  {$name}  yüklenmedi: {$problem}");
                }
                if (! Extensions::loaded() && ! Extensions::problems()) {
                    $this->info("Kurulu araç paketi yok ({$root}).");
                }

                return 0;
            }
            if ((string) $key === '') {
                $this->error('Aracın anahtarı gerekli, ör. kodmob:tool new stok-takibi');

                return 1;
            }
            if ($action === 'new') {
                $files = ToolScaffold::create($root, $key, (string) $this->option('label'), (string) $this->option('author'), (bool) $this->option('ticari'));
                if (is_file(base_path('vendor/bin/pint'))) {
                    Process::path(base_path())->run([PHP_BINARY, base_path('vendor/bin/pint'), $root.'/'.$key]);
                }
                Extensions::forget();
                $this->info("Araç iskeleti: {$root}/{$key} (".count($files).' dosya).');
                $this->line('Sıradakiler: kodmob-tool.json\'da açıklama ve yazar; `php artisan test --filter='.Str::studly($key).'`; derleme gerekmez (panel sayfası tanımın `panel`\'inde). Zip: `php artisan kodmob:tool pack '.$key.'`.');

                return 0;
            }
            if ($action === 'pack') {
                $result = ToolInstaller::pack(is_dir($key) ? $key : $root.'/'.$key, (string) $this->option('out') ?: storage_path('app/paketler'));
                if ($this->option('json')) {
                    $this->line((string) json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                } else {
                    $this->info("{$result['key']} {$result['version']}: {$result['file']}");
                    $this->line("sha256: {$result['sha256']}");
                }

                return 0;
            }
            if ($action === 'check') {
                // Kurulu paketin klasörü anahtarla aynı olmalı; kaynak klasör (ör. explore/kodmob-stripe-integration) farklı olabilir.
                $tool = is_dir($key) ? ToolManifest::read($key, false) : ToolManifest::read($root.'/'.$key);
                $version = (string) config('kodmob.version');
                $this->info("{$tool->data['label']} {$tool->data['version']}: tanım geçerli.");
                if (! $tool->compatible($version)) {
                    $this->error("Çatının {$version} sürümüyle uyumsuz ({$tool->data['kodmob']}).");

                    return 1;
                }
                $this->line('Uyum: '.$tool->data['kodmob'].", çatı {$version}. Uçlar: ".($tool->routes() ? 'var' : 'yok').', tablolar: '.($tool->migrations() ? 'var' : 'yok').', panel: '.($tool->panelPages ? count($tool->panelPages).' sayfa' : 'yok').', testler: '.(is_dir($tool->dir.'/tests') ? 'var' : 'YOK').'.');

                $warnings = ToolLint::warnings($tool);
                foreach ($warnings as $warning) {
                    $this->warn('Uyarı: '.$warning);
                }

                return is_dir($tool->dir.'/tests') && ! ($warnings && $this->option('strict')) ? 0 : 1;
            }
        } catch (ValidationException $e) {
            $this->error($e->getMessage());

            return 1;
        }
        $this->error("Bilinmeyen işlem: {$action} (new | check | list | pack)");

        return 1;
    }
}
