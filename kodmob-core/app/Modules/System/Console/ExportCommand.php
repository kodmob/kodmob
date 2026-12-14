<?php

namespace App\Modules\System\Console;

use App\Modules\Content\Backup;
use App\Modules\Media\MediaLibrary;
use Illuminate\Console\Command;

final class ExportCommand extends Command
{
    protected $signature = 'kodmob:export {file} {--media=} {--personal : Kişisel veri taşıyan modül tabloları da (görevler, talepler, aboneler)}';

    protected $description = 'İçeriği Kodmob yedeği olarak dışa aktarır (isteğe bağlı görsel asıllarıyla)';

    public function handle(): int
    {
        $file = (string) $this->argument('file');
        $backup = (new Backup)->export((bool) $this->option('personal'));
        @mkdir(dirname($file), 0755, true);
        file_put_contents($file, json_encode($backup, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        $copied = 0;
        if ($media = $this->option('media')) {
            // İçeriğin kullandığı görsellerin asılları (geri yükleme backups/media/ klasöründen alır).
            @mkdir($media, 0755, true);
            foreach ((array) $backup['media'] as $id => $item) {
                $row = MediaLibrary::find((int) $id);
                if ($row && is_file($source = MediaLibrary::filePath($row))) {
                    copy($source, rtrim($media, '/\\').'/'.$row['file']);
                    $copied++;
                }
            }
        }
        $this->info('Yedek: '.json_encode($backup['counts'], JSON_UNESCAPED_UNICODE).' · '.$copied.' görsel');

        return 0;
    }
}
