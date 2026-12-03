<?php

namespace App\Core\AiNative\Oracles;

use App\Core\AiNative\OracleProbe;
use App\Core\Health\Health;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Sağlık Orakılı: Veritabanı bağlantısı, gecikme süresi ve bekleyen migration denetimi.
 */
final class DatabaseHealthOracle implements OracleProbe
{
    public function id(): string
    {
        return 'health.database';
    }

    public function kind(): string
    {
        return self::KIND_HEALTH;
    }

    public function title(): string
    {
        return 'Veritabanı bağlantısı ve şema sağlığı';
    }

    public function check(array $context = []): array
    {
        $started = microtime(true);
        try {
            DB::select('select 1');
        } catch (Throwable $e) {
            return [
                'status' => self::STATUS_FAILED,
                'summary' => 'Veritabanına erişilemedi.',
                'metrics' => ['reachable' => false],
                'violations' => [mb_substr($e->getMessage(), 0, 200)],
            ];
        }

        $latencyMs = (int) round((microtime(true) - $started) * 1000);
        $pending = Health::pendingMigrations();
        $violations = [];
        if ($pending !== []) {
            $violations[] = sprintf('%d bekleyen tablo güncellemesi var.', count($pending));
        }

        return [
            'status' => $pending === [] ? self::STATUS_PASSED : self::STATUS_DEGRADED,
            'summary' => $pending === []
                ? sprintf('Veritabanı sağlıklı (%d ms).', $latencyMs)
                : sprintf('Veritabanı erişilebilir ancak %d migration bekliyor.', count($pending)),
            'metrics' => [
                'reachable' => true,
                'latency_ms' => $latencyMs,
                'pending_migrations' => count($pending),
            ],
            'violations' => $violations,
        ];
    }
}
