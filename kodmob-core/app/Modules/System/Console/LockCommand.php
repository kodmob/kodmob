<?php

namespace App\Modules\System\Console;

use App\Core\Exceptions\ValidationException;
use App\Core\Setup\FrameworkFiles;
use Illuminate\Console\Command;

final class LockCommand extends Command
{
    use FrameworkRoot;

    protected $signature = 'kodmob:lock {--force : Var olan kilidin üstüne yaz} {--root= : Deponun kökü}';

    protected $description = 'Projede kurulu çatı sürümünü işaretler (kodmob.lock.json)';

    public function handle(): int
    {
        try {
            $framework = FrameworkFiles::load($this->frameworkRoot());
        } catch (ValidationException $e) {
            $this->error($e->getMessage());

            return 1;
        }
        if ($framework->lock() !== null && ! $this->option('force')) {
            $this->error('kodmob.lock.json zaten var. Yeniden yazmak için --force (çatı dosyalarının şu anki hali "değişmemiş" sayılır).');

            return 1;
        }
        $files = $framework->scan();
        $framework->writeLock($files);
        $this->info('Kilit yazıldı: '.count($files)." çatı dosyası, sürüm {$framework->manifest['version']}. Değiştirilmemiş bir kurulumda çalıştırın.");

        return 0;
    }
}
