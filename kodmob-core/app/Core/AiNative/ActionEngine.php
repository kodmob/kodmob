<?php

namespace App\Core\AiNative;

use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\DomainException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Http\MessageCatalog;
use App\Core\Security\OneTimeCode;
use App\Core\Support\Clock;
use App\Core\Support\Text;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Katman 2: Deterministik Simülasyon ve Zaman Makinesi Yürütme Motoru (ActionEngine).
 *
 * Kapalı devre güvenli yürütme akışı:
 *   dryRun (plan_hash + TOCTOU mühür)
 *     -> AutonomyPolicyEngine (Tier 0–3, kota, Step-Up, Circuit Breaker)
 *     -> Pre-Check Oracle (baseline)
 *     -> Execute + Rollback Snapshot
 *     -> Post-Check Oracle (başarısızsa & auto_rollback_on_fail açıksa otomatik rollback)
 *     -> CausalLedger kaydı
 */
final class ActionEngine
{
    use ActionRollback;

    public function __construct(
        private readonly CausalLedger $ledger,
        private readonly OracleRunner $oracles,
        private readonly AutonomyPolicyEngine $policy,
    ) {}

    /**
     * Gölge çalıştırma (Dry-Run): gerçek veriyi değiştirmeden farkı (diff), uyarıları ve `plan_hash` mührünü üretir.
     *
     * @param  array<string,mixed>  $input
     * @return array<string,mixed>
     */
    public function dryRun(string $capabilityId, array $input, ActionContext $ctx): array
    {
        $handler = CapabilityRegistry::get($capabilityId);
        $def = $handler->definition();
        $cleanInput = $handler->validateInput($input);
        $pre = $handler->checkPreconditions($ctx, $cleanInput);
        $sim = $handler->dryRun($ctx, $cleanInput);

        $diff = $sim['diff'];
        $warnings = array_map('strval', $sim['warnings']);
        $violations = array_map('strval', $pre['violations']);
        $valid = $pre['ok'] && $violations === [];

        $planHash = self::computePlanHash($def->id, $def->version, $cleanInput, $diff);
        $simulationId = 'sim_'.strtolower((string) Str::ulid());
        $ttl = max(60, (int) config('kodmob.ai_native.simulation_ttl_seconds', 600));
        $now = Clock::now();
        $expiresAt = Clock::later("+{$ttl} seconds");
        $traceId = $ctx->traceId ?? CausalContext::traceId();
        $parentId = $ctx->causalParentId ?? CausalContext::parentId();

        $event = $this->ledger->record(
            category: 'capability.dry_run',
            summary: sprintf('Dry-run planı üretildi: %s (%s)', $def->title, $simulationId),
            payload: [
                'simulation_id' => $simulationId,
                'plan_hash' => $planHash,
                'valid' => $valid,
                'affected_count' => $sim['affected_count'],
                'diff' => $diff,
                'warnings' => $warnings,
                'violations' => $violations,
            ],
            severity: $valid ? 'info' : 'warning',
            meta: self::meta($ctx, $def, $traceId, $parentId, status: $valid ? 'planned' : 'invalid', device: true),
        );

        DB::table('ai_action_simulations')->insert([
            'simulation_id' => $simulationId,
            'capability_id' => $def->id,
            'trace_id' => $traceId,
            'causal_parent_id' => $event['event_id'],
            'plan_hash' => $planHash,
            'input_json' => Text::json($cleanInput),
            'diff_json' => Text::json($diff),
            'warnings_json' => Text::json($warnings),
            'impact_summary' => mb_substr($sim['impact_summary'], 0, 500),
            'affected_count' => $sim['affected_count'],
            'risk_level' => $def->blastRadius,
            'trust_tier' => $def->trustTier,
            'reversible' => $def->reversible,
            'actor_type' => $ctx->actorType,
            'actor_id' => $ctx->actorId,
            'status' => $valid ? 'planned' : 'invalid',
            'expires_at' => $expiresAt,
            'created_at' => $now,
        ]);

        return [
            'simulation_id' => $simulationId,
            'plan_hash' => $planHash,
            'capability_id' => $def->id,
            'version' => $def->version,
            'valid' => $valid,
            'risk_level' => $def->blastRadius,
            'trust_tier' => $def->trustTier,
            'impact_summary' => $sim['impact_summary'],
            'affected_count' => $sim['affected_count'],
            'diff' => $diff,
            'warnings' => $warnings,
            'precondition_violations' => $violations,
            'rollback_available' => $def->reversible,
            'rollback_estimate' => $sim['rollback_estimate'] ?? null,
            'requires_step_up' => $def->requiresBiometricStepUp || $def->trustTier >= 3,
            'trace_id' => $traceId,
            'event_id' => $event['event_id'],
            'expires_at' => Clock::atom($expiresAt),
        ];
    }

    /**
     * Onaylanmış veya politikaca izinli bir yeteneği kapalı devre doğrulamayla yürütür.
     *
     * @param  array{simulation_id?:?string,input?:array<string,mixed>,approval_id?:?string,reason?:?string}  $params
     * @return array<string,mixed>
     */
    public function execute(string $capabilityId, array $params, ActionContext $ctx): array
    {
        $handler = CapabilityRegistry::get($capabilityId);
        $def = $handler->definition();

        $simulationId = $this->simulationFor($capabilityId, $def, $params, $ctx);
        $simRow = $this->plannedSimulation($simulationId, $def);

        /** @var array<string,mixed> $storedInput */
        $storedInput = json_decode((string) $simRow->input_json, true) ?: [];
        /** @var list<array<string,mixed>> $storedDiff */
        $storedDiff = json_decode((string) $simRow->diff_json, true) ?: [];

        self::assertPlanUnchanged($handler, $def, $ctx, $simRow, $storedInput);

        $traceId = $ctx->traceId ?? ($simRow->trace_id ? (string) $simRow->trace_id : CausalContext::traceId());
        $parentId = $simRow->causal_parent_id ? (string) $simRow->causal_parent_id : $ctx->causalParentId;

        $approval = $this->approvalFor($params, $simulationId);
        $reason = isset($params['reason']) ? (string) $params['reason'] : null;
        $waiting = $this->gate($def, $ctx, $approval, $simulationId, (string) $simRow->plan_hash, $traceId, $parentId, $reason);
        if ($waiting !== null) {
            return $waiting;
        }

        // Pre-Check Oracle (baseline ölçümü)
        $preOracle = $this->oracles->run(
            oracleIds: $def->oracleIds,
            phase: 'pre',
            context: ['capability_id' => $def->id, 'input' => $storedInput, 'phase' => 'pre'],
            meta: self::meta($ctx, $def, $traceId, $parentId),
        );

        [$executionId, $rollbackToken] = $this->startExecution($def, $ctx, $simulationId, $approval, $traceId, $parentId, $storedInput, $storedDiff, $preOracle);

        $execOut = $this->runHandler($handler, $def, $ctx, $storedInput, [
            'simulation_id' => $simulationId,
            'plan_hash' => (string) $simRow->plan_hash,
            'diff' => $storedDiff,
        ], $executionId, $traceId, $parentId);

        $result = $execOut['result'];
        $rollbackPayload = $execOut['rollback_payload'];
        $finalDiff = $execOut['diff'] ?? $storedDiff;

        DB::table('ai_action_simulations')->where('simulation_id', $simulationId)->update(['status' => 'executed']);

        // Post-Check Oracle (gerçeklik doğrulaması)
        $postOracle = $this->oracles->run(
            oracleIds: $def->oracleIds,
            phase: 'post',
            context: [
                'capability_id' => $def->id,
                'input' => $storedInput,
                'result' => $result,
                'baseline' => $preOracle,
                'phase' => 'post',
            ],
            meta: self::meta($ctx, $def, $traceId, $preOracle['event_id'] ?? $parentId),
        );

        $run = [
            'execution_id' => $executionId,
            'simulation_id' => $simulationId,
            'capability_id' => $def->id,
        ];

        if ($postOracle['status'] === OracleProbe::STATUS_FAILED) {
            return $this->afterFailedOracle($handler, $def, $ctx, $run, $result, $finalDiff, $rollbackPayload, $rollbackToken, $preOracle, $postOracle, $traceId, $parentId);
        }

        return $this->finishExecution($def, $ctx, $run, $approval, $result, $finalDiff, $rollbackPayload, $rollbackToken, $preOracle, $postOracle, $traceId, $parentId);
    }

    /**
     * İsteğin onay kartı (verilmediyse null); başka simülasyon planının kartı reddedilir.
     *
     * @param  array<string,mixed>  $params
     * @return array<string,mixed>|null
     */
    private function approvalFor(array $params, string $simulationId): ?array
    {
        $approvalId = isset($params['approval_id']) && trim((string) $params['approval_id']) !== ''
            ? trim((string) $params['approval_id'])
            : null;
        $approval = $approvalId !== null ? $this->policy->getApproval($approvalId) : null;
        if ($approval !== null && (string) ($approval['simulation_id'] ?? '') !== $simulationId) {
            throw new ConflictException('km_ai_approval_mismatch', 'Onay kartı bu simülasyon planına ait değil.');
        }

        return $approval;
    }

    /**
     * Özerklik politikasının kararı: onay gerekiyorsa onay kartı açılır ve yanıtı döner; reddedilirse deftere yazılır
     * ve kodlu hata fırlatılır; izinliyse null (yürütme sürer).
     *
     * @param  array<string,mixed>|null  $approval
     * @return array<string,mixed>|null
     */
    private function gate(CapabilityDefinition $def, ActionContext $ctx, ?array $approval, string $simulationId, string $planHash, string $traceId, ?string $parentId, ?string $reason): ?array
    {
        $decision = $this->policy->evaluateExecution($def, $ctx, $approval);

        if ($decision['decision'] === AutonomyPolicyEngine::DECISION_REQUIRE_APPROVAL) {
            $card = $this->policy->createApprovalRequest($def, [
                'simulation_id' => $simulationId,
                'trace_id' => $traceId,
                'causal_parent_id' => $parentId,
            ], $ctx, $reason);

            return [
                'status' => 'approval_required',
                'capability_id' => $def->id,
                'simulation_id' => $simulationId,
                'plan_hash' => $planHash,
                'reason' => $decision['reason'],
                'approval' => $card,
                'trace_id' => $traceId,
            ];
        }

        if ($decision['decision'] === AutonomyPolicyEngine::DECISION_DENY) {
            $this->ledger->record(
                category: 'capability.execute',
                summary: sprintf('Aksiyon reddedildi (%s): %s', $decision['code'], $def->title),
                payload: ['simulation_id' => $simulationId, 'code' => $decision['code'], 'reason' => $decision['reason']],
                severity: 'warning',
                meta: self::meta($ctx, $def, $traceId, $parentId, status: 'denied', device: true),
            );

            throw new DomainException($decision['code'], $decision['reason'], 403);
        }

        return null;
    }

    /**
     * Yürütmenin kaydı (`running`); geri alınabilir yetenekte tek kullanımlık geri alma anahtarı (özeti saklanır).
     *
     * @param  array<string,mixed>|null  $approval
     * @param  array<string,mixed>  $input
     * @param  list<array<string,mixed>>  $diff
     * @param  array<string,mixed>  $preOracle
     * @return array{0:string,1:?string} yürütme kimliği, geri alma anahtarı
     */
    private function startExecution(CapabilityDefinition $def, ActionContext $ctx, string $simulationId, ?array $approval, string $traceId, ?string $parentId, array $input, array $diff, array $preOracle): array
    {
        $executionId = 'exe_'.strtolower((string) Str::ulid());
        $rollbackToken = $def->reversible ? OneTimeCode::hex() : null;

        DB::table('ai_action_executions')->insert([
            'execution_id' => $executionId,
            'simulation_id' => $simulationId,
            'approval_id' => $approval['approval_id'] ?? null,
            'capability_id' => $def->id,
            'trace_id' => $traceId,
            'causal_parent_id' => $preOracle['event_id'] ?? $parentId,
            'actor_type' => $ctx->actorType,
            'actor_id' => $ctx->actorId,
            'device_id' => $ctx->deviceId,
            'ticket_jti' => $ctx->ticketJti,
            'trust_tier' => $def->trustTier,
            'status' => 'running',
            'input_json' => Text::json($input),
            'diff_json' => Text::json($diff),
            'pre_oracle_json' => Text::json($preOracle),
            'rollback_token_hash' => $rollbackToken !== null ? OneTimeCode::hash($rollbackToken) : null,
            'created_at' => Clock::now(),
        ]);

        return [$executionId, $rollbackToken];
    }

    /**
     * Post-check geçti: ardışık hata sayacı sıfırlanır, yürütme `executed` işaretlenir, deftere yazılır.
     *
     * @param  array{execution_id:string,simulation_id:string,capability_id:string}  $run
     * @param  array<string,mixed>|null  $approval
     * @param  array<string,mixed>  $preOracle
     * @param  array<string,mixed>  $postOracle
     * @return array<string,mixed>
     */
    private function finishExecution(
        CapabilityDefinition $def,
        ActionContext $ctx,
        array $run,
        ?array $approval,
        mixed $result,
        mixed $finalDiff,
        mixed $rollbackPayload,
        ?string $rollbackToken,
        array $preOracle,
        array $postOracle,
        string $traceId,
        ?string $parentId,
    ): array {
        ['execution_id' => $executionId, 'simulation_id' => $simulationId] = $run;
        $this->policy->recordOracleOutcome(passed: true, capabilityId: $def->id, traceId: $traceId);

        DB::table('ai_action_executions')->where('execution_id', $executionId)->update([
            'status' => 'executed',
            'result_json' => Text::json($result),
            'diff_json' => Text::json($finalDiff),
            'rollback_payload' => $rollbackPayload !== null ? Text::json($rollbackPayload) : null,
            'post_oracle_json' => Text::json($postOracle),
            'completed_at' => Clock::now(),
        ]);

        $event = $this->ledger->record(
            category: 'capability.execute',
            summary: sprintf('Aksiyon başarıyla uygulandı: %s (%s)', $def->title, $executionId),
            payload: [
                'execution_id' => $executionId,
                'simulation_id' => $simulationId,
                'approval_id' => $approval['approval_id'] ?? null,
                'diff' => $finalDiff,
                'post_oracle' => $postOracle['status'],
            ],
            severity: 'info',
            meta: self::meta($ctx, $def, $traceId, $postOracle['event_id'] ?? $preOracle['event_id'] ?? $parentId, status: 'success', device: true),
        );

        return [
            'execution_id' => $executionId,
            'simulation_id' => $simulationId,
            'approval_id' => $approval['approval_id'] ?? null,
            'capability_id' => $def->id,
            'status' => 'executed',
            'result' => $result,
            'diff' => $finalDiff,
            'pre_oracle' => $preOracle,
            'post_oracle' => $postOracle,
            'rollback_available' => $def->reversible && $rollbackPayload !== null,
            'rollback_token' => $rollbackPayload !== null ? $rollbackToken : null,
            'trace_id' => $traceId,
            'event_id' => $event['event_id'],
        ];
    }

    /**
     * Çalıştırılacak planın kimliği: verilmemişse Tier 0–1'de burada dry-run alınır, Tier 2+ önce planlanmalı.
     *
     * @param  array{simulation_id?:?string,input?:array<string,mixed>}  $params
     */
    private function simulationFor(string $capabilityId, CapabilityDefinition $def, array $params, ActionContext $ctx): string
    {
        $simulationId = isset($params['simulation_id']) && trim((string) $params['simulation_id']) !== ''
            ? trim((string) $params['simulation_id'])
            : null;
        if ($simulationId !== null) {
            return $simulationId;
        }

        if ($def->trustTier >= 2) {
            throw new DomainException('km_ai_simulation_required', 'Tier 2 ve üzeri aksiyonlar önce dry-run (simulation_id) ile planlanmalıdır.', 422);
        }
        $plan = $this->dryRun($capabilityId, (array) ($params['input'] ?? []), $ctx);
        if (! $plan['valid']) {
            throw new ConflictException('km_ai_precondition_failed', MessageCatalog::format('Aksiyon ön koşulları sağlanmadı: {reasons}', ['reasons' => implode('; ', $plan['precondition_violations'])]));
        }

        return (string) $plan['simulation_id'];
    }

    /** Bu yeteneğin çalıştırılmamış, süresi dolmamış planı; süresi dolanı `expired` işaretler. */
    private function plannedSimulation(string $simulationId, CapabilityDefinition $def): object
    {
        $simRow = DB::table('ai_action_simulations')->where('simulation_id', $simulationId)->first();
        if (! $simRow || (string) $simRow->capability_id !== $def->id) {
            throw NotFoundException::for('simulation', $simulationId, 'Simülasyon planı bulunamadı.');
        }
        if ((string) $simRow->status === 'executed') {
            throw new ConflictException('km_ai_simulation_used', 'Bu simülasyon planı zaten çalıştırılmış.');
        }
        if ((string) $simRow->status !== 'planned') {
            throw new ConflictException('km_ai_simulation_invalid', 'Geçersiz simülasyon planı çalıştırılamaz.');
        }
        if (Clock::carbon((string) $simRow->expires_at)->lessThanOrEqualTo(Clock::moment())) {
            DB::table('ai_action_simulations')->where('simulation_id', $simulationId)->update(['status' => 'expired']);
            throw new ConflictException('km_ai_simulation_expired', 'Simülasyon planının süresi dolmuş; yeni dry-run alın.');
        }

        return $simRow;
    }

    /**
     * TOCTOU bütünlük kilidi: çalışma anında ön koşul veya diff değişmişse işlemi reddet.
     *
     * @param  array<string,mixed>  $storedInput
     */
    private static function assertPlanUnchanged(CapabilityHandler $handler, CapabilityDefinition $def, ActionContext $ctx, object $simRow, array $storedInput): void
    {
        $freshPre = $handler->checkPreconditions($ctx, $storedInput);
        if (! $freshPre['ok'] || ! empty($freshPre['violations'])) {
            throw new ConflictException('km_ai_plan_drifted', 'Çalışma anında ön koşullar değişti; yeniden dry-run yapın.');
        }
        $freshDry = $handler->dryRun($ctx, $storedInput);
        $freshHash = self::computePlanHash($def->id, $def->version, $storedInput, $freshDry['diff']);
        if (! hash_equals((string) $simRow->plan_hash, $freshHash)) {
            throw new ConflictException('km_ai_plan_hash_mismatch', 'Hedef durum dry-run anından sonra değişmiş (TOCTOU); yeniden dry-run yapın.');
        }
    }

    /**
     * Yeteneği çalıştırır; hata olursa çalıştırma `failed` işaretlenir, deftere yazılır ve kodlu hata fırlatılır.
     *
     * @param  array<string,mixed>  $input
     * @param  array<string,mixed>  $plan
     * @return array{result:mixed,rollback_payload:mixed,diff?:mixed}
     */
    private function runHandler(CapabilityHandler $handler, CapabilityDefinition $def, ActionContext $ctx, array $input, array $plan, string $executionId, string $traceId, ?string $parentId): array
    {
        try {
            return $handler->execute($ctx, $input, $plan);
        } catch (Throwable $e) {
            DB::table('ai_action_executions')->where('execution_id', $executionId)->update([
                'status' => 'failed',
                'error_message' => mb_substr($e->getMessage(), 0, 500),
                'completed_at' => Clock::now(),
            ]);
            $this->ledger->record(
                category: 'capability.execute',
                summary: sprintf('Aksiyon çalışma hatası: %s', $def->title),
                payload: ['execution_id' => $executionId, 'simulation_id' => $plan['simulation_id'], 'error' => mb_substr($e->getMessage(), 0, 300)],
                severity: 'error',
                meta: self::meta($ctx, $def, $traceId, $parentId, status: 'failed'),
            );

            throw new DomainException('km_ai_execution_failed', MessageCatalog::format('Aksiyon uygulanırken hata oluştu: {error}', ['error' => mb_substr($e->getMessage(), 0, 200)]), 500);
        }
    }

    /**
     * Defter kaydının ortak üst bilgisi; `$device` aygıt ve bilet kimliğini de ekler.
     *
     * @return array<string,mixed>
     */
    private static function meta(ActionContext $ctx, CapabilityDefinition $def, string $traceId, ?string $parentId, ?string $status = null, bool $device = false): array
    {
        $meta = [
            'trace_id' => $traceId,
            'causal_parent_id' => $parentId,
            'capability_id' => $def->id,
            'actor_type' => $ctx->actorType,
            'actor_id' => $ctx->actorId,
        ];
        if ($device) {
            $meta['device_id'] = $ctx->deviceId;
            $meta['ticket_jti'] = $ctx->ticketJti;
        }
        if ($status !== null) {
            $meta['status'] = $status;
        }

        return $meta;
    }

    /** @return list<array<string,mixed>> */
    public function recentExecutions(int $limit = 30): array
    {
        return DB::table('ai_action_executions')
            ->orderByDesc('id')
            ->limit(max(1, min(200, $limit)))
            ->get()
            ->map(static fn ($row) => [
                'execution_id' => (string) $row->execution_id,
                'simulation_id' => $row->simulation_id !== null ? (string) $row->simulation_id : null,
                'approval_id' => $row->approval_id !== null ? (string) $row->approval_id : null,
                'capability_id' => (string) $row->capability_id,
                'trace_id' => $row->trace_id !== null ? (string) $row->trace_id : null,
                'actor_type' => (string) $row->actor_type,
                'actor_id' => $row->actor_id !== null ? (string) $row->actor_id : null,
                'trust_tier' => (int) $row->trust_tier,
                'status' => (string) $row->status,
                'diff' => $row->diff_json !== null ? (json_decode((string) $row->diff_json, true) ?: []) : [],
                'result' => $row->result_json !== null ? (json_decode((string) $row->result_json, true) ?: []) : null,
                'error_message' => $row->error_message !== null ? (string) $row->error_message : null,
                'rolled_back_at' => Clock::atom($row->rolled_back_at !== null ? (string) $row->rolled_back_at : null),
                'created_at' => Clock::atom((string) $row->created_at),
                'completed_at' => Clock::atom($row->completed_at !== null ? (string) $row->completed_at : null),
            ])
            ->all();
    }

    /**
     * Deterministik plan bütünlük özeti (TOCTOU koruması).
     *
     * @param  array<string,mixed>  $input
     * @param  list<array<string,mixed>>  $diff
     */
    public static function computePlanHash(string $capabilityId, string $version, array $input, array $diff): string
    {
        $canonical = self::sortRecursive([
            'capability_id' => $capabilityId,
            'version' => $version,
            'input' => $input,
            'diff' => $diff,
        ]);

        return hash('sha256', Text::json($canonical));
    }

    /** @param array<string|int,mixed> $value */
    private static function sortRecursive(array $value): array
    {
        if (! array_is_list($value)) {
            ksort($value);
        }
        foreach ($value as $k => $v) {
            if (is_array($v)) {
                $value[$k] = self::sortRecursive($v);
            }
        }

        return $value;
    }
}
