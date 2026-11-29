<?php

namespace Tests\Feature;

use App\Core\Mail\SiteMail;
use App\Core\Pdf\Pdf;
use Tests\TestCase;

/** Çatının PDF üretimi (Core\Pdf\Pdf) ve e-postaya dosya eki (SiteMail `files`). */
class PdfTest extends TestCase
{
    public function test_htmlden_pdf_uretir_turkce_karakterle(): void
    {
        $pdf = Pdf::fromHtml('<h1>Çağrı Şükrü İğdır öğün</h1><p>Toplam: 1.250,00 TL</p>');

        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertGreaterThan(1000, strlen($pdf));
        // Yazı tipi gömülü (DejaVu Sans): Türkçe harfler kutu olmaz.
        $this->assertStringContainsString('DejaVu', $pdf);
    }

    public function test_uzak_kaynak_yuklenmez(): void
    {
        // Uzak görsel istenmez (remote kapalı); belge yine üretilir.
        $pdf = Pdf::fromHtml('<img src="https://ornek.invalid/x.png"><p>deneme</p>', 'A5', 'landscape');

        $this->assertStringStartsWith('%PDF-', $pdf);
    }

    public function test_site_postasi_dosya_eki_tasir(): void
    {
        $mail = new SiteMail('Belge', ['Ekte.'], files: [['data' => '%PDF-1.7 deneme', 'name' => 'belge-1.pdf', 'mime' => 'application/pdf']]);

        $ekler = $mail->attachments();
        $this->assertCount(1, $ekler);
        $this->assertSame('belge-1.pdf', $ekler[0]->as);
        $this->assertSame('application/pdf', $ekler[0]->mime);
        $this->assertSame([], (new SiteMail('Eksiz', ['Merhaba']))->attachments());
    }
}
