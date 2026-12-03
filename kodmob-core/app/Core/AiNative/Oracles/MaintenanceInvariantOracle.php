<?php

namespace App\Core\AiNative\Oracles;

use App\Core\AiNative\OracleProbe;
use App\Core\Support\Options;

/**
 * İş Kuralı (Invariant) Orakılı: Bakım modu kaydının tutarlılığını ve beklenen durumla eşleşmesini doğrular.
 */
final class MaintenanceInvariantOracle implements OracleProbe
{
    public const OPTION_KEY = 'site_maintenance';

    public function id(): string
    {
        return 'invariant.maintenance';
    }

    public function kind(): string
    {
        return self::KIND_INVARIANT;
    }

    public function title(): string
    {
        return 'Bakım modu durum tutarlılığı';
    }

    public function check(array $context = []): array
    {
        $raw = Options::get(self::OPTION_KEY, ['enabled' => false, 'message' => '']);
        if (! is_array($raw) || ! array_key_exists('enabled', $raw) || ! is_bool($raw['enabled'])) {
            return [
                'status' => self::STATUS_FAILED,
                'summary' => 'Bakım modu yapılandırması bozuk.',
                'metrics' => [],
                'violations' => ['site_maintenance seçeneği geçerli bir boolean enabled alanı içermiyor.'],
            ];
        }

        $phase = (string) ($context['phase'] ?? 'post');
        $input = (array) ($context['input'] ?? []);
        if ($phase === 'post' && array_key_exists('enabled', $input)) {
            $expected = (bool) $input['enabled'];
            if ($raw['enabled'] !== $expected) {
                return [
                    'status' => self::STATUS_FAILED,
                    'summary' => 'Bakım modu hedef duruma geçmedi.',
                    'metrics' => ['expected' => $expected, 'actual' => $raw['enabled']],
                    'violations' => ['Bakım modu değeri beklenen durumla eşleşmiyor.'],
                ];
            }
        }

        return [
            'status' => self::STATUS_PASSED,
            'summary' => $raw['enabled'] ? 'Bakım modu tutarlı biçimde açık.' : 'Bakım modu tutarlı biçimde kapalı.',
            'metrics' => ['enabled' => $raw['enabled']],
            'violations' => [],
        ];
    }
}
