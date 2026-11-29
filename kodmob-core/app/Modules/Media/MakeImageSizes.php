<?php

namespace App\Modules\Media;

use App\Core\Settings\SettingsService;
use App\Core\Support\Clock;
use App\Core\Support\Text;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;

/**
 * Yüklenen görselin ara boyutları (srcset), arka planda (Core\Jobs\Background): yükleyen (panel, site üyesi) altı
 * boyutun üretilmesini beklemez. Yeniden kodlama (EXIF / GPS silme) yüklemede yapılır; bu iş kaydedilmiş görselden
 * üretir. Boyutlar gelene kadar görsel aslıyla gösterilir; gelince görselin göründüğü sayfalar önbellekten düşer.
 */
final class MakeImageSizes implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public function __construct(public int $id) {}

    public static function label(): string
    {
        return 'Görsel boyutları';
    }

    public function handle(): void
    {
        MediaLibrary::forget($this->id);
        $row = MediaLibrary::find($this->id);
        if ($row === null || $row['sizes'] !== []) {
            return;
        }
        $sizes = (new ImageProcessor)->sizes(MediaLibrary::filePath($row), (string) $row['mime'], SettingsService::instance()->bool(MediaModule::WEBP));
        if ($sizes === []) {
            return;
        }
        DB::table('media')->where('id', $this->id)->update(['sizes' => Text::json((object) $sizes), 'updated_at' => Clock::now()]);
        MediaLibrary::forget($this->id);
        MediaUsage::forgetPages($this->id);
    }
}
