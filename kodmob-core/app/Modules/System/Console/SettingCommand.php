<?php

namespace App\Modules\System\Console;

use App\Core\Settings\SettingsService;
use Illuminate\Console\Command;
use Throwable;

/**
 * Ayar yazma (kurulum betikleri, masaüstü kurulum sihirbazı): paneldeki ayarla aynı doğrulama (SettingDefinition).
 *   php artisan kodmob:setting site.name "Örnek Ltd."
 */
final class SettingCommand extends Command
{
    protected $signature = 'kodmob:setting {key : Ayarın anahtarı (ör. site.name)} {value : Yeni değer}';

    protected $description = 'Bir ayarı komut satırından yazar (paneldeki doğrulamayla)';

    public function handle(): int
    {
        $key = (string) $this->argument('key');
        $value = (string) $this->argument('value');
        try {
            SettingsService::instance()->set($key, $value);
        } catch (Throwable $e) {
            $this->error("{$key}: ".$e->getMessage());

            return 1;
        }
        $this->info("{$key} kaydedildi.");

        return 0;
    }
}
