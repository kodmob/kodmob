<?php

namespace App\Modules\Files;

use App\Core\Database\BackupPart;
use App\Core\Hooks\ProvidesBackup;
use App\Core\Hooks\ProvidesEvents;
use App\Core\Hooks\ProvidesSettings;
use App\Core\Module;
use App\Core\Settings\SettingDefinition;
use App\Core\Storage\Attachments;

/**
 * Dosya ekleri (çekirdek): ayarlar (izinli türler, en büyük boyut), uçlar (FilesController), işlem geçmişi adları,
 * yedekteki kayıt listesi. Hangi kayda dosya eklenebileceği modüllerin kaydıdır (Core\Storage\Attachments::subject).
 * Dosyaların kendisi `storage/app/attachments`'ta; yedek kayıtları alır, dosyalar sunucu yedeğiyle korunur.
 */
final class FilesModule extends Module implements ProvidesBackup, ProvidesEvents, ProvidesSettings
{
    public function settings(): array
    {
        return [
            new SettingDefinition('files.'.Attachments::EXTENSIONS, 'string', Attachments::DEFAULT_EXTENSIONS, 'İzinli dosya türleri', 'Dosyalar',
                'Kayıtlara eklenebilen uzantılar, virgülle (ör. pdf, dxf, ncn, csv, kml). Betik ve sayfa türleri (php, html, svg, js…) hiçbir zaman kabul edilmez.'),
            new SettingDefinition('files.'.Attachments::MAX_MB, 'int', 20, 'En büyük dosya', 'Dosyalar',
                'Tek dosyanın en büyük boyutu. Sunucunun yükleme sınırı (upload_max_filesize) daha küçükse o geçerlidir.', 1, 500, 'MB'),
        ];
    }

    public function events(): array
    {
        $name = static fn ($p) => (string) ($p['name'] ?? '');

        return [
            'attachments.uploaded' => ['Dosya eklendi', 'primary', $name],
            'attachments.deleted' => ['Dosya silindi', 'warning', $name],
        ];
    }

    public function backup(): array
    {
        // Dosya adı ve yükleyen kişisel bilgi taşıyabilir (müşteri adı): yedeğe istenince girer.
        return [new BackupPart('attachments', 'Dosya ekleri (kayıt listesi; dosyalar sunucuda)', ['attachments'], personal: true)];
    }
}
