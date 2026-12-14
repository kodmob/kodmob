<?php

namespace App\Modules\System\Console;

use App\Core\Security\Csp;
use Illuminate\Console\Command;

/**
 * İçerik Güvenliği Politikası (Core\Security\Csp): modüllerin dış kaynaklarıyla dosyayı (render.php) ve site kökündeki
 * .htaccess satırını eşitler, politikayı yazar.
 */
final class CspCommand extends Command
{
    protected $signature = 'kodmob:csp';

    protected $description = 'İçerik Güvenliği Politikasını modüllerin dış kaynaklarıyla eşitler';

    public function handle(): void
    {
        $result = Csp::sync();
        $this->line($result['policy']);
        $this->info('csp.json: '.($result['file'] ? 'güncel' : 'yazılamadı').' · .htaccess: '.match ($result['htaccess']) {
            true => 'güncel',
            false => 'yazılamadı',
            null => 'yok (yerel sunucu ya da CSP satırı bulunamadı)',
        });
    }
}
