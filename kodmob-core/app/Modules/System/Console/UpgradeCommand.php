<?php

namespace App\Modules\System\Console;

use App\Core\Exceptions\ValidationException;
use App\Core\Setup\FrameworkFiles;
use App\Core\Setup\FrameworkPackage;
use App\Core\Setup\Upgrader;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

final class UpgradeCommand extends Command
{
    use FrameworkRoot;

    protected $signature = 'kodmob:upgrade {--from= : Çatı paketi (zip, açılmış klasör ya da çatının kaynak deposu)} {--ref= : Kaynak depodan: etiket ya da commit (boşsa v<sürüm>, yoksa HEAD)} {--dry-run : Yazmadan göster} {--force : Git\'te kaydedilmemiş değişiklik varken de çalış} {--root= : Deponun kökü}';

    protected $description = 'Çatıyı yeni sürüme günceller; projenin dosyalarına ve projede değişmiş çatı dosyalarına dokunmaz';

    public function handle(): int
    {
        $root = $this->frameworkRoot();
        $from = (string) $this->option('from');
        if ($from === '') {
            $this->error('Paket gerekli: --from=<kodmob-x.y.z.zip ya da klasör>');

            return 1;
        }
        // Geri dönüş için: git'te kaydedilmemiş değişiklik varken güncelleme yapılmaz. Paket açılmadan önce bakılır
        // (açılan geçici klasör değişiklik sayılmasın).
        if (! $this->option('dry-run') && is_dir($root.'/.git') && ! $this->option('force')) {
            $dirty = trim(Process::path($root)->run(['git', 'status', '--porcelain'])->output());
            if ($dirty !== '') {
                $this->error('Kaydedilmemiş değişiklikler var: önce commit edin (güncellemeyi geri alabilmek için) ya da --force.');

                return 1;
            }
        }
        $temp = storage_path('framework');
        try {
            $project = FrameworkFiles::load($root);
            $package = FrameworkPackage::open($from, $temp, (string) $this->option('ref') ?: null);
            if ($package['lock']['name'] !== $project->manifest['name']) {
                throw ValidationException::field('from', "Paket başka bir çatının: {$package['lock']['name']}");
            }
            $fresh = $this->runFreshUpgrader($root, $from, $package);
            if ($fresh !== null) {
                return $fresh;
            }
            $upgrader = new Upgrader($project, $package);
            $plan = $upgrader->plan();
        } catch (ValidationException $e) {
            $this->error($e->getMessage());

            return 1;
        }
        $counts = $this->describe($plan, $project, $package);
        if ($this->option('dry-run')) {
            self::cleanup($package);
            $this->info('Deneme: hiçbir dosya yazılmadı.');

            return 0;
        }
        $upgrader->apply($plan);
        self::cleanup($package);
        $this->info("Çatı {$package['lock']['version']} sürümüne güncellendi.");
        $this->nextSteps($root, $counts);

        return 0;
    }

    /**
     * Yükseltici önce kendini yeniler: planı yeni sürümün kuralı çıkarsın (ör. 4.11'de eski modüllerin taşınması).
     * Paketteki Upgrader projedekinden farklıysa yerine konur ve komut yeni süreçte yeniden çalışır; denemede ya da
     * hata olursa eski hali geri yazılır. (Ağaç temiz bulundu: alt süreç --force ile.) Yenilenmediyse null.
     *
     * @param  array{dir:string,lock:array{name:string,version:string,files:array<string,string>},temp:bool,ref?:string}  $package
     */
    private function runFreshUpgrader(string $root, string $from, array $package): ?int
    {
        $self = 'kodmob-core/app/Core/Setup/Upgrader.php';
        $fresh = $package['dir'].'/'.$self;
        $mine = $root.'/'.$self;
        if (getenv('KODMOB_UPGRADER_FRESH') === '1' || ! is_file($fresh) || ! is_file($mine) || hash_file('sha256', $fresh) === hash_file('sha256', $mine)) {
            return null;
        }
        $original = (string) file_get_contents($mine);
        copy($fresh, $mine);
        $this->line('Yükseltici paketteki sürümüyle yenilendi; plan onunla çıkar.');
        $argv = [PHP_BINARY, 'artisan', 'kodmob:upgrade', '--from='.(realpath($from) ?: $from), '--force', '--root='.$root];
        if ((string) $this->option('ref') !== '') {
            $argv[] = '--ref='.$this->option('ref');
        }
        if ($this->option('dry-run')) {
            $argv[] = '--dry-run';
        }
        $run = Process::path(base_path())->env(['KODMOB_UPGRADER_FRESH' => '1'])->forever()
            ->run($argv, fn (string $type, string $output) => $this->output->write($output));
        if ($this->option('dry-run') || ! $run->successful()) {
            file_put_contents($mine, $original);
        }
        self::cleanup($package);

        return $run->exitCode() ?? 1;
    }

    /**
     * Planı yazar: dosya başına adım, paket olarak taşınan ve kalkan eski modüller, adım türü başına sayı.
     *
     * @param  list<array{action:string,path:string,to?:string}>  $plan
     * @param  array{dir:string,lock:array{name:string,version:string,files:array<string,string>},temp:bool,ref?:string}  $package
     * @return array<string,int> adım türü → dosya sayısı
     */
    private function describe(array $plan, FrameworkFiles $project, array $package): array
    {
        $labels = [
            'update' => 'güncellenir', 'add' => 'eklenir', 'delete' => 'silinir',
            'conflict' => 'çakışma: projede değişmiş, yenisi yanına (.kodmob-new)',
            'keep' => 'projede değişmiş, çatıda aynı (dokunulmaz)',
            'merge' => 'birleştirilir: çatının yeni satırları sona eklenir (.gitignore; projenin satırları kalır)',
            'regenerate' => 'üretilen dosya, yenisi yazılır: sonra php artisan kodmob:messages',
            'orphan' => 'çatıdan kalktı ama projede değişmiş (elle silin)',
            'removed' => 'projede silinmiş (eklenmez)',
            'adopt' => 'eski resmî modülün dosyası: projede kullanıldığı için paket olarak extensions/\'a taşınır',
        ];
        $from = $project->lock()['version'] ?? '?';
        $this->line("Çatı {$from} → {$package['lock']['version']}".(isset($package['ref']) ? " (kaynak depo, {$package['ref']})" : ''));
        foreach ($plan as $step) {
            $this->line(sprintf('  %-10s %s', $step['action'], $step['path'].(isset($step['to']) ? ' → '.$step['to'] : '')));
        }
        // 4.11: çatıyla gelen modüller Keşfet paketi oldu. Taşınanlar ve silinenler (kullanılmıyordu) ayrıca söylenir.
        $legacy = static fn (string $action) => array_values(array_unique(array_filter(array_map(
            static fn ($step) => $step['action'] === $action && preg_match('#^'.preg_quote(Upgrader::LEGACY_MODULES, '#').'([a-z][a-z0-9-]*)/#', $step['path'], $m) ? $m[1] : null,
            $plan,
        ))));
        if ($adopted = $legacy('adopt')) {
            $this->line('  Paket olarak taşınan modüller (kodmob-core/extensions): '.implode(', ', $adopted).'. Güncellemeleri artık Keşfet\'ten: php artisan kodmob:add <anahtar> --update');
        }
        if ($dropped = $legacy('delete')) {
            $this->line('  Kullanılmadığı için kalkan modüller: '.implode(', ', $dropped).'. Panelden eklediyseniz: php artisan kodmob:add <anahtar> (tablolar ve veri yerinde kalır)');
        }
        $counts = array_count_values(array_column($plan, 'action'));
        foreach ($labels as $action => $label) {
            if (! empty($counts[$action])) {
                $this->line("  {$counts[$action]} dosya {$label}");
            }
        }

        return $counts;
    }

    /**
     * Güncellemeden sonra yapılacaklar (docs/rehber/guncelleme.md).
     *
     * @param  array<string,int>  $counts
     */
    private function nextSteps(string $root, array $counts): void
    {
        $this->line('Sıradakiler (docs/rehber/guncelleme.md):');
        if (is_file($root.'/kodmob.project.json')) {
            $this->line('  0. projenin paketleri: node kodmob-frontend/scripts/project-deps.mjs apply (kodmob.project.json; bağımlılık dosyalarının .kodmob-new\'i burada çözülür)');
        }
        $this->line('  1. kodmob-core:     composer install && php artisan migrate');
        $this->line('  2. üretilenler:    php artisan kodmob:messages && php artisan kodmob:contracts');
        $this->line('  3. testler:        php artisan test · kodmob-frontend: npm ci && npm test');
        $this->line('  4. sürüm notları:  CHANGELOG.md "Yükseltme" başlıkları; araç paketlerinin "kodmob" uyum aralığı');
        if (! empty($counts['conflict'])) {
            $this->warn('Çakışmalar: *.kodmob-new dosyalarını kendi dosyanızla birleştirip silin.');
        }
    }

    /**
     * Geçici klasöre açılmış paketi siler.
     *
     * @param  array{dir:string,temp:bool}  $package
     */
    private static function cleanup(array $package): void
    {
        if ($package['temp']) {
            File::deleteDirectory($package['dir']);
        }
    }
}
