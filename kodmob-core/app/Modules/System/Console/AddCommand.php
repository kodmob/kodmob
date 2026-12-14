<?php

namespace App\Modules\System\Console;

use App\Core\Exceptions\ValidationException;
use App\Core\Extensions\Extensions;
use App\Core\Extensions\ToolInstaller;
use Illuminate\Console\Command;

final class AddCommand extends Command
{
    protected $signature = 'kodmob:add {source : Paketin klasörü, zip\'i ya da katalogdaki anahtarı} {--update : Kurulu paketin üstüne yaz} {--path= : Paketlerin klasörü; boşsa kodmob-core/extensions} {--license= : Ücretli paketin lisans anahtarı (KML1…); bir kez verilir, kurulumda saklanır}';

    protected $description = 'Araç paketini kurar: klasör, zip ya da katalog (sha256 denetimli; ücretli paket lisans anahtarıyla)';

    public function handle(): int
    {
        $source = (string) $this->argument('source');
        try {
            $license = trim((string) $this->option('license'));
            $result = ToolInstaller::add($source, (string) $this->option('path') ?: Extensions::path(), (bool) $this->option('update'), null, false, $license !== '' ? $license : null);
        } catch (ValidationException $e) {
            $this->error($e->getMessage());

            return 1;
        }
        $this->info(($result['updated'] ? 'Güncellendi' : 'Kuruldu').": {$result['key']} {$result['version']} → {$result['dir']}");
        $this->line('Sıradakiler: `php artisan migrate` (tabloları varsa; canlıda kurulum adresi), `cd ../kodmob-frontend && npm run build` (panel sayfası), paketi yükleyin. Araç Pazarı\'nda her projede açılıp kapanır.');

        return 0;
    }
}
