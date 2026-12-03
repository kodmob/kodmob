<?php

namespace App\Core\AiNative\Oracles;

use App\Core\AiNative\OracleProbe;

/**
 * Sağlık Orakılı: Depolama klasörünün yazılabilirliği ve boş disk oranı denetimi.
 */
final class StorageHealthOracle implements OracleProbe
{
    public function id(): string
    {
        return 'health.storage';
    }

    public function kind(): string
    {
        return self::KIND_HEALTH;
    }

    public function title(): string
    {
        return 'Depolama yazılabilirliği ve disk eşiği';
    }

    public function check(array $context = []): array
    {
        $path = storage_path();
        if (! is_dir($path) || ! is_writable($path)) {
            return [
                'status' => self::STATUS_FAILED,
                'summary' => 'Depolama klasörü yazılabilir değil.',
                'metrics' => ['writable' => false],
                'violations' => ['Depolama dizinine yazılamıyor.'],
            ];
        }

        $free = @disk_free_space($path);
        $total = @disk_total_space($path);
        $ratio = (is_numeric($free) && is_numeric($total) && $total > 0) ? ((float) $free / (float) $total) : null;

        $status = self::STATUS_PASSED;
        $violations = [];
        if ($ratio !== null && $ratio < 0.05) {
            $status = self::STATUS_FAILED;
            $violations[] = 'Boş disk alanı %5 eşiğinin altında.';
        } elseif ($ratio !== null && $ratio < 0.15) {
            $status = self::STATUS_DEGRADED;
            $violations[] = 'Boş disk alanı %15 eşiğinin altında.';
        }

        return [
            'status' => $status,
            'summary' => $status === self::STATUS_PASSED
                ? 'Depolama yazılabilir ve disk eşiği güvenli.'
                : $violations[0],
            'metrics' => [
                'writable' => true,
                'free_ratio' => $ratio !== null ? round($ratio, 4) : null,
            ],
            'violations' => $violations,
        ];
    }
}
