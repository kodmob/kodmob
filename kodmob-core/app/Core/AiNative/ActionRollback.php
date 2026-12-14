<?php

namespace App\Core\AiNative;

use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\DomainException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Security\OneTimeCode;
use App\Core\Support\Clock;
use App\Core\Support\Text;
use Illuminate\Support\Facades\DB;

/**
 * Yürütmenin geri alınması: post-check başarısızsa otomatik geri alma ve sigorta sayacı, tek kullanımlık
 * anahtarla elle geri alma. ActionEngine'in parçası (yöntemleri onun).
 */
trait ActionRollback
{
    /**
     * Post-check başarısız: yetenek izin veriyorsa otomatik geri alınır, sigorta sayacı artar (eşikte Safe Mode).
     *
     * @param  array{execution_id:string,simulation_id:string,capability_id:string}  $run
     * @param  array<string,mixed>  $preOracle
     * @param  array<string,mixed>  $postOracle
     * @return array<string,mixed>
     */
    private function afterFailedOracle(
        CapabilityHandler $handler,
        CapabilityDefinition $def,
        ActionContext $ctx,
        array $run,
        mixed $result,
        mixed $finalDiff,
        mixed $rollbackPayload,
        ?string $rollbackToken,
        array $preOracle,
        array $postOracle,
        string $traceId,
        ?string $parentId,
    ): array {
        $autoRollbackResult = null;
        if ($def->autoRollbackOnFail && $def->reversible && $rollbackPayload !== null) {
            $autoRollbackResult = $handler->rollback($ctx, $rollbackPayload);
            $finalStatus = 'auto_rolled_back';
        } else {
            $finalStatus = 'oracle_failed';
        }

        $breaker = $this->policy->recordOracleOutcome(
            passed: false,
            reason: sprintf('%s post-check oracle başarısız.', $def->id),
            capabilityId: $def->id,
            traceId: $traceId,
            parentId: $postOracle['event_id'] ?? $parentId,
        );

        DB::table('ai_action_executions')->where('execution_id', $run['execution_id'])->update([
            'status' => $finalStatus,
            'result_json' => Text::json($result),
            'diff_json' => Text::json($finalDiff),
            'rollback_payload' => $rollbackPayload !== null ? Text::json($rollbackPayload) : null,
            'post_oracle_json' => Text::json($postOracle),
            'error_message' => 'Post-check doğrulama orakılı başarısız oldu.',
            'rolled_back_at' => $finalStatus === 'auto_rolled_back' ? Clock::now() : null,
            'completed_at' => Clock::now(),
        ]);

        $event = $this->ledger->record(
            category: $finalStatus === 'auto_rolled_back' ? 'capability.auto_rolled_back' : 'capability.execute',
            summary: $finalStatus === 'auto_rolled_back'
                ? sprintf('Oracle başarısız oldu, aksiyon otomatik geri alındı: %s', $def->title)
                : sprintf('Aksiyon uygulandı ancak post-check oracle başarısız: %s', $def->title),
            payload: [
                'execution_id' => $run['execution_id'],
                'simulation_id' => $run['simulation_id'],
                'post_oracle' => $postOracle['status'],
                'auto_rollback' => $autoRollbackResult,
                'safe_mode' => $breaker['safe_mode'],
            ],
            severity: 'critical',
            meta: self::meta($ctx, $def, $traceId, $postOracle['event_id'] ?? $parentId, status: $finalStatus, device: true),
        );

        return $run + [
            'status' => $finalStatus,
            'result' => $result,
            'diff' => $finalDiff,
            'pre_oracle' => $preOracle,
            'post_oracle' => $postOracle,
            'auto_rollback' => $autoRollbackResult,
            'circuit_breaker' => $breaker,
            'rollback_available' => $finalStatus === 'oracle_failed' && $def->reversible && $rollbackPayload !== null,
            'rollback_token' => $finalStatus === 'oracle_failed' ? $rollbackToken : null,
            'trace_id' => $traceId,
            'event_id' => $event['event_id'],
        ];
    }

    /**
     * Zaman Makinesi: geri alınabilir bir çalıştırmayı önceki durumuna atomik olarak döndürür.
     *
     * @return array<string,mixed>
     */
    public function rollback(string $executionId, ActionContext $ctx, ?string $rollbackToken = null, ?string $reason = null): array
    {
        if ($ctx->accessMode === 'read_only') {
            throw new DomainException('km_ai_read_only_mode', 'Salt-okunur kipte geri alma yapılamaz.', 403);
        }

        $row = DB::table('ai_action_executions')->where('execution_id', $executionId)->first();
        if (! $row) {
            throw NotFoundException::for('execution', $executionId, 'Aksiyon çalıştırma kaydı bulunamadı.');
        }
        if (in_array((string) $row->status, ['rolled_back', 'auto_rolled_back'], true)) {
            throw new ConflictException('km_ai_already_rolled_back', 'Bu aksiyon zaten geri alınmış.');
        }
        if (! in_array((string) $row->status, ['executed', 'oracle_failed'], true)) {
            throw new ConflictException('km_ai_cannot_rollback', 'Bu durumdaki bir aksiyon geri alınamaz.');
        }

        $handler = CapabilityRegistry::get((string) $row->capability_id);
        $def = $handler->definition();
        if (! $def->reversible || $row->rollback_payload === null) {
            throw new ConflictException('km_ai_not_reversible', 'Bu aksiyon geri alma verisi taşımıyor.');
        }

        if ($rollbackToken !== null && trim($rollbackToken) !== '' && $row->rollback_token_hash !== null) {
            if (! hash_equals((string) $row->rollback_token_hash, OneTimeCode::hash(trim($rollbackToken)))) {
                throw new DomainException('km_ai_invalid_rollback_token', 'Geçersiz geri alma anahtarı.', 403);
            }
        }

        /** @var array<string,mixed> $payload */
        $payload = json_decode((string) $row->rollback_payload, true) ?: [];
        $restored = $handler->rollback($ctx, $payload);
        $now = Clock::now();

        DB::table('ai_action_executions')->where('execution_id', $executionId)->update([
            'status' => 'rolled_back',
            'rolled_back_at' => $now,
        ]);

        $traceId = $ctx->traceId ?? ($row->trace_id ? (string) $row->trace_id : CausalContext::traceId());
        $event = $this->ledger->record(
            category: 'capability.rollback',
            summary: sprintf('Aksiyon geri alındı: %s (%s)', $def->title, $executionId),
            payload: ['execution_id' => $executionId, 'reason' => $reason, 'rollback' => $restored],
            severity: 'warning',
            meta: self::meta($ctx, $def, $traceId, $row->causal_parent_id ? (string) $row->causal_parent_id : $ctx->causalParentId, status: 'rolled_back', device: true),
        );

        return [
            'execution_id' => $executionId,
            'capability_id' => $def->id,
            'status' => 'rolled_back',
            'restored' => $restored['restored'],
            'summary' => $restored['summary'],
            'details' => (array) ($restored['details'] ?? []),
            'rolled_back_at' => Clock::atom($now),
            'trace_id' => $traceId,
            'event_id' => $event['event_id'],
        ];
    }
}
