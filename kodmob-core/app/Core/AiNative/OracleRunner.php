<?php

namespace App\Core\AiNative;

use Throwable;

/**
 * Katman 4: Pre-check ve Post-check doğrulama çalıştırıcısı (Oracle Runner).
 *
 * Yeteneğe bağlı orakılları çalıştırır, genel kararı (`passed` / `degraded` / `failed`)
 * belirler ve sonucu Nedensellik Günlüğü'ne (`oracle.check`) yazar.
 */
final class OracleRunner
{
    private const RANK = [
        OracleProbe::STATUS_PASSED => 0,
        OracleProbe::STATUS_DEGRADED => 1,
        OracleProbe::STATUS_FAILED => 2,
    ];

    public function __construct(private readonly CausalLedger $ledger) {}

    /**
     * @param  list<string>  $oracleIds
     * @param  array<string,mixed>  $context
     * @param  array{trace_id?:?string,causal_parent_id?:?string,capability_id?:?string,actor_type?:string,actor_id?:?string}  $meta
     * @return array{phase:string,status:string,probes:list<array<string,mixed>>,event_id:?string}
     */
    public function run(array $oracleIds, string $phase = 'post', array $context = [], array $meta = []): array
    {
        $probes = [];
        $overall = OracleProbe::STATUS_PASSED;

        foreach (array_values(array_unique($oracleIds)) as $id) {
            if (! OracleRegistry::has($id)) {
                $item = [
                    'id' => $id,
                    'kind' => OracleProbe::KIND_CONTRACT,
                    'title' => $id,
                    'status' => OracleProbe::STATUS_FAILED,
                    'summary' => 'Kayıtlı olmayan doğrulama orakılı.',
                    'metrics' => [],
                    'violations' => ["Tanımsız oracle: {$id}"],
                ];
                $probes[] = $item;
                $overall = OracleProbe::STATUS_FAILED;

                continue;
            }

            $probe = OracleRegistry::get($id);
            try {
                $result = $probe->check($context);
                $status = $result['status'];
                if (! isset(self::RANK[$status])) {
                    $status = OracleProbe::STATUS_FAILED;
                }
                $item = [
                    'id' => $probe->id(),
                    'kind' => $probe->kind(),
                    'title' => $probe->title(),
                    'status' => $status,
                    'summary' => $result['summary'],
                    'metrics' => $result['metrics'] ?? [],
                    'violations' => array_map('strval', $result['violations'] ?? []),
                ];
            } catch (Throwable $e) {
                $item = [
                    'id' => $probe->id(),
                    'kind' => $probe->kind(),
                    'title' => $probe->title(),
                    'status' => OracleProbe::STATUS_FAILED,
                    'summary' => 'Doğrulama çalıştırılırken hata oluştu.',
                    'metrics' => [],
                    'violations' => [mb_substr($e->getMessage(), 0, 240)],
                ];
            }

            $probes[] = $item;
            if (self::RANK[$item['status']] > self::RANK[$overall]) {
                $overall = $item['status'];
            }
        }

        $eventId = null;
        if ($probes !== []) {
            $severity = match ($overall) {
                OracleProbe::STATUS_FAILED => 'error',
                OracleProbe::STATUS_DEGRADED => 'warning',
                default => 'info',
            };
            $event = $this->ledger->record(
                category: 'oracle.check',
                summary: sprintf('Oracle %s doğrulaması (%s): %d sonda', $phase, $overall, count($probes)),
                payload: ['phase' => $phase, 'status' => $overall, 'probes' => $probes],
                severity: $severity,
                meta: [
                    'trace_id' => $meta['trace_id'] ?? null,
                    'causal_parent_id' => $meta['causal_parent_id'] ?? null,
                    'capability_id' => $meta['capability_id'] ?? null,
                    'actor_type' => $meta['actor_type'] ?? 'system',
                    'actor_id' => $meta['actor_id'] ?? null,
                    'status' => $overall,
                ],
            );
            $eventId = $event['event_id'];
        }

        return [
            'phase' => $phase,
            'status' => $overall,
            'probes' => $probes,
            'event_id' => $eventId,
        ];
    }
}
