<?php

namespace App\Core\Pdf;

use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * HTML → PDF (dompdf; sunucuda, internetsiz). Dış kaynak indirilmez (uzak görsel / yazı tipi kapalı), görseller
 * gömülü (data:) verilir. Türkçe karakterler için varsayılan yazı tipi DejaVu Sans. Yazı tipi önbelleği depolamada
 * (masaüstü kurulumda kurulum klasörü salt okunur olabilir).
 *
 *   $bytes = Pdf::fromHtml('<h1>Merhaba</h1>');
 */
final class Pdf
{
    public static function fromHtml(string $html, string $paper = 'A4', string $orientation = 'portrait'): string
    {
        $cache = storage_path('framework/pdf');
        if (! is_dir($cache)) {
            @mkdir($cache, 0755, true);
        }
        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setDefaultFont('DejaVu Sans');
        $options->setFontCache($cache);
        $options->setTempDir($cache);
        $options->setChroot([base_path()]);

        $pdf = new Dompdf($options);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper($paper, $orientation);
        $pdf->render();

        return (string) $pdf->output();
    }
}
