<?php

namespace App\Modules\System\Console;

use App\Core\Setup\SetupController;
use App\Modules\Auth\Models\User;
use App\Modules\Content\Backup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;

final class ImportCommand extends Command
{
    protected $signature = 'kodmob:import {file?} {--media=} {--as=} {--personal : Yedekteki kişisel kayıtlar da yazılır (mevcutların yerine geçer)}';

    protected $description = 'Kodmob yedeğini (JSON) içe aktarır; mevcut içerik çöpe taşınır';

    public function handle(): int
    {
        $file = $this->argument('file');
        $file ??= Backup::dir().'/'.SetupController::SEED;
        if (! is_file($file)) {
            $this->error('Yedek dosyası yok: '.$file);

            return 1;
        }
        if ($media = $this->option('media')) {
            // Görsel asılları backups/media/ klasörüne kopyalanır (geri yükleme oradan alır).
            @mkdir(Backup::mediaDir(), 0755, true);
            foreach (glob(rtrim($media, '/\\').'/*') ?: [] as $source) {
                if (is_file($source)) {
                    copy($source, Backup::mediaDir().'/'.basename($source));
                }
            }
        }
        $user = $this->option('as') ? User::query()->where('username', $this->option('as'))->first() : User::query()->where('role', User::ADMIN)->orderBy('id')->first();
        if ($user) {
            Auth::setUser($user);
        }
        $result = (new Backup)->import((array) json_decode((string) file_get_contents($file), true), (bool) $this->option('personal'));
        $this->info('İçerik: '.json_encode($result['counts'], JSON_UNESCAPED_UNICODE));
        $this->info(sprintf('Görseller: %d alındı, %d mevcut, %d bulunamadı', $result['media']['downloaded'], $result['media']['reused'], count($result['media']['failed'])));
        foreach ($result['media']['failed'] as $name) {
            $this->warn('  bulunamadı: '.$name);
        }
        $this->line('Önceki durumun yedeği: '.$result['snapshot']);

        return 0;
    }
}
