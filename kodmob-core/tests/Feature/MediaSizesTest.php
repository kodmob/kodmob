<?php

namespace Tests\Feature;

use App\Core\Content\MediaPayload;
use App\Modules\Media\MakeImageSizes;
use App\Modules\Media\MediaLibrary;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Ara boyutlar arka planda (A8): yükleme yeniden kodlanmış aslı yazar ve hemen döner; iş boyutları üretir. Arada
 * görsel aslıyla gösterilir.
 */
class MediaSizesTest extends TestCase
{
    public function test_upload_queues_sizes_and_job_makes_them(): void
    {
        Queue::fake();
        config(['queue.default' => 'database', 'kodmob.queue_worker' => true]);
        $path = tempnam(sys_get_temp_dir(), 'kmimg');
        imagepng(imagecreatetruecolor(800, 600), $path);
        $id = (new MediaLibrary)->storeFile($path, 'tarla.png');
        @unlink($path);

        Queue::assertPushed(MakeImageSizes::class, fn (MakeImageSizes $job) => $job->id === $id);
        $this->assertSame([], MediaLibrary::find($id)['sizes']);
        $this->assertStringEndsWith('/tarla.png', MediaPayload::image($id, 'medium')['src'], 'boyut gelene kadar aslı');

        (new MakeImageSizes($id))->handle();
        $row = MediaLibrary::find($id);
        $this->assertSame(['thumbnail', 'medium', 'medium_large'], array_keys($row['sizes']));
        $this->assertFileExists(MediaLibrary::filePath($row, $row['sizes']['medium']['file']));
        $this->assertStringContainsString('-300x225.', MediaPayload::image($id, 'medium')['src']);
        $this->assertNotSame('', MediaPayload::image($id, 'large')['srcset']);

        // Tekrar çalışırsa (yeniden deneme) bir şey yapmaz.
        (new MakeImageSizes($id))->handle();
        $this->assertSame($row['sizes'], MediaLibrary::find($id)['sizes']);
    }
}
