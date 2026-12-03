<?php

namespace App\Core\AiNative;

use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\DomainException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Support\Clock;
use App\Core\Support\Options;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Katman 5: Dereceli Otonomi Politika Motoru ve Güvenlik Sigortaları (Graduated Autonomy Protocol).
 *
 * - Trust Tiers 0–3 kurallarını kod seviyesinde zorunlu kılar.
 * - Ortam profili (`development`, `staging`, `production`) ve canlı Tier 1 beyaz listesi uygular.
 * - Saatlik otonom kota, ardışık oracle hatası sigortası (Circuit Breaker -> Safe Mode Tier 0)
 *   ve AI Kill Switch (`AI_AUTONOMY_MAX_TIER=0`) denetler.
 * - Tier 2/3 onay kartlarını (`ai_approval_requests`) yönetir.
 */
final class AutonomyPolicyEngine
{
    public const CIRCUIT_BREAKER_OPTION = 'ai_native_circuit_breaker';

    public const DECISION_ALLOW = 'allow';

    public const DECISION_REQUIRE_APPROVAL = 'require_approval';

    public const DECISION_DENY = 'deny';

    public function __construct(private readonly CausalLedger $ledger) {}

    public function environmentProfile(): string
    {
        $env = strtolower((string) app()->environment());

        return match ($env) {
            'production', 'prod' => 'production',
            'staging', 'stage' => 'staging',
            default => 'development',
        };
    }

    /** @return array{safe_mode:bool,consecutive_failures:int,threshold:int,tripped_at:?string,last_reason:?string} */
    public function circuitBreakerState(): array
    {
        $threshold = max(1, (int) config('kodmob.ai_native.circuit_breaker_threshold', 2));
        $raw = Options::get(self::CIRCUIT_BREAKER_OPTION, []);
        $state = is_array($raw) ? $raw : [];

        return [
            'safe_mode' => (bool) ($state['safe_mode'] ?? false),
            'consecutive_failures' => (int) ($state['consecutive_failures'] ?? 0),
            'threshold' => $threshold,
            'tripped_at' => isset($state['tripped_at']) ? (string) $state['tripped_at'] : null,
            'last_reason' => isset($state['last_reason']) ? (string) $state['last_reason'] : null,
        ];
    }

    /** Etkin en yüksek otonomi seviyesi (0..3). Safe Mode açıksa her zaman 0 döner. */
    public function effectiveMaxTier(): int
    {
        $breaker = $this->circuitBreakerState();
        if ($breaker['safe_mode']) {
            return 0;
        }

        return max(0, min(3, (int) config('kodmob.ai_native.autonomy_max_tier', 2)));
    }

    /** Son 1 saatte çalıştırılan otonom yapay zekâ aksiyon sayısı. */
    public function hourlyAutonomousCount(): int
    {
        $since = Clock::later('-1 hour');

        return (int) DB::table('ai_action_executions')
            ->where('actor_type', ActionContext::ACTOR_AI_AUTONOMOUS)
            ->where('created_at', '>=', $since)
            ->where('status', '<>', 'denied')
            ->count();
    }

    /** @return array<string,mixed> */
    public function status(): array
    {
        $breaker = $this->circuitBreakerState();
        $limit = max(1, (int) config('kodmob.ai_native.hourly_autonomous_limit', 5));

        return [
            'enabled' => (bool) config('kodmob.ai_native.enabled', true),
            'environment' => $this->environmentProfile(),
            'configured_max_tier' => max(0, min(3, (int) config('kodmob.ai_native.autonomy_max_tier', 2))),
            'effective_max_tier' => $this->effectiveMaxTier(),
            'safe_mode' => $breaker['safe_mode'],
            'circuit_breaker' => $breaker,
            'hourly_autonomous_used' => $this->hourlyAutonomousCount(),
            'hourly_autonomous_limit' => $limit,
            'production_tier1_allowlist' => (array) config('kodmob.ai_native.production_tier1_allowlist', []),
        ];
    }

    /**
     * Bir yeteneğin mevcut bağlam ve onay kaydıyla çalıştırılıp çalıştırılamayacağını belirler.
     *
     * @param  array<string,mixed>|null  $approval
     * @return array{decision:string,code:string,reason:string,requires_step_up:bool}
     */
    public function evaluateExecution(CapabilityDefinition $def, ActionContext $ctx, ?array $approval = null): array
    {
        $requiresStepUp = $def->requiresBiometricStepUp || $def->trustTier >= 3;

        if (! (bool) config('kodmob.ai_native.enabled', true)) {
            return [
                'decision' => self::DECISION_DENY,
                'code' => 'km_ai_disabled',
                'reason' => 'AI-Native yürütme katmanı bu kurulumda kapalı.',
                'requires_step_up' => $requiresStepUp,
            ];
        }

        foreach ($def->requiredScopes as $scope) {
            if (! $ctx->hasScope($scope)) {
                return [
                    'decision' => self::DECISION_DENY,
                    'code' => 'km_ai_missing_scope',
                    'reason' => 'Bu aksiyon için gerekli yetki kapsamı eksik.',
                    'requires_step_up' => $requiresStepUp,
                ];
            }
        }

        if ($def->trustTier > 0 && $ctx->accessMode === 'read_only') {
            return [
                'decision' => self::DECISION_DENY,
                'code' => 'km_ai_read_only_mode',
                'reason' => 'Oturum salt-okunur (Safe Mode) kipinde; yazma aksiyonu için yükseltilmiş yetki gerekir.',
                'requires_step_up' => $requiresStepUp,
            ];
        }

        // Tier 0: Gözlem (salt-okunur) her zaman serbest.
        if ($def->trustTier === 0) {
            return [
                'decision' => self::DECISION_ALLOW,
                'code' => 'ok',
                'reason' => 'Salt-okunur gözlem yeteneği.',
                'requires_step_up' => false,
            ];
        }

        $breaker = $this->circuitBreakerState();
        $effectiveMax = $this->effectiveMaxTier();

        // Güvenlik sigortası / AI Kill Switch kontrolü (yapay zekâ aktörleri için zorunlu kilit).
        if ($ctx->isAi() && $effectiveMax === 0) {
            return [
                'decision' => self::DECISION_DENY,
                'code' => $breaker['safe_mode'] ? 'km_ai_safe_mode' : 'km_ai_kill_switch',
                'reason' => $breaker['safe_mode']
                    ? 'Ardışık doğrulama hataları nedeniyle sistem Safe Mode (Tier 0) kilidinde.'
                    : 'AI Kill Switch etkin (AI_AUTONOMY_MAX_TIER=0); otonom aksiyonlar durduruldu.',
                'requires_step_up' => $requiresStepUp,
            ];
        }

        // Geçerli ve onaylanmış bir onay kartı var mı?
        $hasValidApproval = $approval !== null
            && ($approval['status'] ?? null) === 'approved'
            && ($approval['capability_id'] ?? null) === $def->id
            && ! $this->isExpired((string) ($approval['expires_at'] ?? ''));

        $stepUpSatisfied = $ctx->stepUpVerified
            || ($hasValidApproval && ! empty($approval['step_up_proof_hash']));

        // Tier 1: Otonom Güvenli
        if ($def->trustTier === 1) {
            if ($ctx->isHuman()) {
                return [
                    'decision' => self::DECISION_ALLOW,
                    'code' => 'ok',
                    'reason' => 'İnsan aktörü için Tier 1 yetenek izni.',
                    'requires_step_up' => false,
                ];
            }

            $autonomousEligible = $def->reversible
                && $def->blastRadius === CapabilityDefinition::BLAST_LOW
                && $effectiveMax >= 1;

            if ($autonomousEligible && $this->environmentProfile() === 'production') {
                $allowlist = array_map('strval', (array) config('kodmob.ai_native.production_tier1_allowlist', []));
                if (! in_array($def->id, $allowlist, true)) {
                    $autonomousEligible = false;
                }
            }

            if ($autonomousEligible) {
                $limit = max(1, (int) config('kodmob.ai_native.hourly_autonomous_limit', 5));
                if ($ctx->actorType === ActionContext::ACTOR_AI_AUTONOMOUS && $this->hourlyAutonomousCount() >= $limit) {
                    return [
                        'decision' => self::DECISION_DENY,
                        'code' => 'km_ai_rate_limit',
                        'reason' => 'Saatlik otonom aksiyon kotası doldu.',
                        'requires_step_up' => false,
                    ];
                }

                return [
                    'decision' => self::DECISION_ALLOW,
                    'code' => 'ok',
                    'reason' => 'Politika kuralları dahilinde otonom Tier 1 izni.',
                    'requires_step_up' => false,
                ];
            }

            if ($hasValidApproval) {
                return [
                    'decision' => self::DECISION_ALLOW,
                    'code' => 'ok',
                    'reason' => 'İnsan onayı ile Tier 1 çalıştırma izni.',
                    'requires_step_up' => false,
                ];
            }

            return [
                'decision' => self::DECISION_REQUIRE_APPROVAL,
                'code' => 'km_ai_approval_required',
                'reason' => 'Bu ortam politikası gereği aksiyon insan onayı gerektiriyor.',
                'requires_step_up' => false,
            ];
        }

        // Tier 2: Hazırla ve Onaya Sun
        if ($def->trustTier === 2) {
            if ($ctx->isAi()) {
                if (! $hasValidApproval) {
                    return [
                        'decision' => self::DECISION_REQUIRE_APPROVAL,
                        'code' => 'km_ai_approval_required',
                        'reason' => 'Tier 2 aksiyonlar yapay zekâ tarafından doğrudan uygulanamaz; onay kartı gerekir.',
                        'requires_step_up' => $requiresStepUp,
                    ];
                }
                if ($requiresStepUp && ! $stepUpSatisfied) {
                    return [
                        'decision' => self::DECISION_DENY,
                        'code' => 'km_ai_step_up_required',
                        'reason' => 'Bu aksiyon için biyometrik / Step-Up doğrulama imzası zorunludur.',
                        'requires_step_up' => true,
                    ];
                }

                return [
                    'decision' => self::DECISION_ALLOW,
                    'code' => 'ok',
                    'reason' => 'Onay kartı doğrulanmış Tier 2 aksiyon.',
                    'requires_step_up' => $requiresStepUp,
                ];
            }

            if ($requiresStepUp && ! $stepUpSatisfied) {
                return [
                    'decision' => self::DECISION_DENY,
                    'code' => 'km_ai_step_up_required',
                    'reason' => 'Bu aksiyon için biyometrik / Step-Up doğrulama imzası zorunludur.',
                    'requires_step_up' => true,
                ];
            }

            return [
                'decision' => self::DECISION_ALLOW,
                'code' => 'ok',
                'reason' => 'Yetkili insan aktörü için Tier 2 aksiyon izni.',
                'requires_step_up' => $requiresStepUp,
            ];
        }

        // Tier 3: İnsan Kilidi (AI asla tek başına uygulayamaz; açık insan onayı + Step-Up zorunlu).
        if ($ctx->actorType === ActionContext::ACTOR_AI_AUTONOMOUS) {
            return [
                'decision' => self::DECISION_DENY,
                'code' => 'km_ai_tier3_forbidden',
                'reason' => 'Tier 3 (İnsan Kilidi) aksiyonlar otonom yapay zekâ tarafından asla çalıştırılamaz.',
                'requires_step_up' => true,
            ];
        }

        if ($ctx->isAi() && ! $hasValidApproval) {
            return [
                'decision' => self::DECISION_REQUIRE_APPROVAL,
                'code' => 'km_ai_approval_required',
                'reason' => 'Tier 3 aksiyon için açık insan onayı ve biyometrik Step-Up doğrulaması gerekir.',
                'requires_step_up' => true,
            ];
        }

        if (! $stepUpSatisfied) {
            return [
                'decision' => self::DECISION_DENY,
                'code' => 'km_ai_step_up_required',
                'reason' => 'Tier 3 aksiyon için taze biyometrik Step-Up doğrulaması zorunludur.',
                'requires_step_up' => true,
            ];
        }

        return [
            'decision' => self::DECISION_ALLOW,
            'code' => 'ok',
            'reason' => 'Step-Up doğrulamalı Tier 3 aksiyon izni.',
            'requires_step_up' => true,
        ];
    }

    /**
     * Oracle sonucuna göre Circuit Breaker sayacını günceller; eşik aşılırsa Safe Mode (Tier 0) açar.
     *
     * @return array{safe_mode:bool,consecutive_failures:int,threshold:int,tripped_at:?string,last_reason:?string,just_tripped:bool}
     */
    public function recordOracleOutcome(
        bool $passed,
        string $reason = '',
        ?string $capabilityId = null,
        ?string $traceId = null,
        ?string $parentId = null,
    ): array {
        $state = $this->circuitBreakerState();
        $justTripped = false;

        if ($passed) {
            if ($state['consecutive_failures'] > 0) {
                $state['consecutive_failures'] = 0;
                Options::set(self::CIRCUIT_BREAKER_OPTION, [
                    'safe_mode' => $state['safe_mode'],
                    'consecutive_failures' => 0,
                    'tripped_at' => $state['tripped_at'],
                    'last_reason' => $state['last_reason'],
                ]);
            }

            return $state + ['just_tripped' => false];
        }

        $state['consecutive_failures']++;
        $state['last_reason'] = mb_substr($reason !== '' ? $reason : 'Oracle doğrulaması başarısız.', 0, 300);

        if (! $state['safe_mode'] && $state['consecutive_failures'] >= $state['threshold']) {
            $state['safe_mode'] = true;
            $state['tripped_at'] = Clock::atom(Clock::now());
            $justTripped = true;
        }

        Options::set(self::CIRCUIT_BREAKER_OPTION, [
            'safe_mode' => $state['safe_mode'],
            'consecutive_failures' => $state['consecutive_failures'],
            'tripped_at' => $state['tripped_at'],
            'last_reason' => $state['last_reason'],
        ]);

        if ($justTripped) {
            $this->ledger->record(
                category: 'autonomy.circuit_breaker',
                summary: sprintf('Ardışık %d oracle hatası: sistem Safe Mode (Tier 0) kilidine alındı.', $state['consecutive_failures']),
                payload: ['consecutive_failures' => $state['consecutive_failures'], 'threshold' => $state['threshold'], 'reason' => $state['last_reason']],
                severity: 'critical',
                meta: [
                    'trace_id' => $traceId,
                    'causal_parent_id' => $parentId,
                    'capability_id' => $capabilityId,
                    'actor_type' => 'system',
                    'status' => 'tripped',
                ],
            );
        }

        return $state + ['just_tripped' => $justTripped];
    }

    /** Safe Mode kilidini yetkili insan kararıyla sıfırlar. */
    public function resetCircuitBreaker(ActionContext $ctx, string $note = ''): array
    {
        if (! $ctx->isHuman()) {
            throw new DomainException('km_ai_human_required', 'Güvenlik sigortası yalnızca yetkili insan tarafından sıfırlanabilir.', 403);
        }

        Options::set(self::CIRCUIT_BREAKER_OPTION, [
            'safe_mode' => false,
            'consecutive_failures' => 0,
            'tripped_at' => null,
            'last_reason' => null,
        ]);

        $this->ledger->record(
            category: 'autonomy.circuit_breaker',
            summary: 'Safe Mode güvenlik sigortası sıfırlandı.',
            payload: ['note' => $note],
            severity: 'warning',
            meta: [
                'trace_id' => $ctx->traceId,
                'causal_parent_id' => $ctx->causalParentId,
                'actor_type' => $ctx->actorType,
                'actor_id' => $ctx->actorId,
                'device_id' => $ctx->deviceId,
                'status' => 'reset',
            ],
        );

        return $this->circuitBreakerState();
    }

    /**
     * Tier 2/3 onay kartı oluşturur (aynı simülasyon için bekleyen varsa onu döner).
     *
     * @param  array<string,mixed>  $simulation
     * @return array<string,mixed>
     */
    public function createApprovalRequest(CapabilityDefinition $def, array $simulation, ActionContext $ctx, ?string $reason = null): array
    {
        $existing = DB::table('ai_approval_requests')
            ->where('simulation_id', $simulation['simulation_id'])
            ->where('status', 'pending')
            ->where('expires_at', '>', Clock::now())
            ->first();

        if ($existing) {
            return $this->presentApproval($existing);
        }

        $ttl = max(60, (int) config('kodmob.ai_native.approval_ttl_seconds', 1800));
        $approvalId = 'apr_'.strtolower((string) Str::ulid());
        $now = Clock::now();
        $expiresAt = Clock::later("+{$ttl} seconds");
        $requiresStepUp = $def->requiresBiometricStepUp || $def->trustTier >= 3;

        $row = [
            'approval_id' => $approvalId,
            'simulation_id' => (string) $simulation['simulation_id'],
            'capability_id' => $def->id,
            'trace_id' => $ctx->traceId ?? ($simulation['trace_id'] ?? CausalContext::traceId()),
            'causal_parent_id' => $ctx->causalParentId ?? ($simulation['causal_parent_id'] ?? null),
            'trust_tier' => $def->trustTier,
            'requires_step_up' => $requiresStepUp,
            'requested_by_type' => $ctx->actorType,
            'requested_by_id' => $ctx->actorId,
            'reason' => $reason !== null ? mb_substr($reason, 0, 500) : null,
            'status' => 'pending',
            'decided_by' => null,
            'decision_note' => null,
            'step_up_proof_hash' => null,
            'decided_at' => null,
            'expires_at' => $expiresAt,
            'created_at' => $now,
        ];

        DB::table('ai_approval_requests')->insert($row);

        $this->ledger->record(
            category: 'approval.decision',
            summary: sprintf('Onay kartı oluşturuldu: %s (%s)', $def->title, $approvalId),
            payload: ['approval_id' => $approvalId, 'simulation_id' => $simulation['simulation_id'], 'trust_tier' => $def->trustTier, 'requires_step_up' => $requiresStepUp],
            severity: 'info',
            meta: [
                'trace_id' => $row['trace_id'],
                'causal_parent_id' => $row['causal_parent_id'],
                'capability_id' => $def->id,
                'actor_type' => $ctx->actorType,
                'actor_id' => $ctx->actorId,
                'status' => 'pending',
            ],
        );

        return $this->presentApproval((object) $row);
    }

    /** @return array<string,mixed>|null */
    public function getApproval(string $approvalId): ?array
    {
        $row = DB::table('ai_approval_requests')->where('approval_id', $approvalId)->first();

        return $row ? $this->presentApproval($row) : null;
    }

    /** @return list<array<string,mixed>> */
    public function listApprovals(?string $status = 'pending', int $limit = 50): array
    {
        $query = DB::table('ai_approval_requests')->orderByDesc('id');
        if ($status !== null && $status !== '' && $status !== 'all') {
            $query->where('status', $status);
        }

        return $query->limit(max(1, min(200, $limit)))
            ->get()
            ->map(fn ($row) => $this->presentApproval($row))
            ->all();
    }

    /**
     * Bekleyen bir onay kartını onaylar veya reddeder (yalnızca insan aktörü).
     *
     * @return array<string,mixed>
     */
    public function decideApproval(
        string $approvalId,
        bool $approved,
        ActionContext $ctx,
        ?string $note = null,
        ?string $stepUpProof = null,
    ): array {
        if (! $ctx->isHuman()) {
            throw new DomainException('km_ai_human_required', 'Onay kartları yalnızca yetkili insan tarafından karara bağlanabilir.', 403);
        }

        $row = DB::table('ai_approval_requests')->where('approval_id', $approvalId)->first();
        if (! $row) {
            throw NotFoundException::for('approval', $approvalId, 'Onay kartı bulunamadı.');
        }
        if ((string) $row->status !== 'pending') {
            throw new ConflictException('km_ai_approval_decided', 'Bu onay kartı zaten sonuçlandırılmış.');
        }
        if ($this->isExpired((string) $row->expires_at)) {
            DB::table('ai_approval_requests')->where('approval_id', $approvalId)->update(['status' => 'expired']);
            throw new ConflictException('km_ai_approval_expired', 'Onay kartının süresi dolmuş; yeni dry-run planı oluşturun.');
        }

        $proof = $stepUpProof ?? $ctx->stepUpProof;
        $proofHash = null;
        if ($approved && (bool) $row->requires_step_up) {
            if (! $ctx->stepUpVerified && ($proof === null || trim($proof) === '')) {
                throw new DomainException('km_ai_step_up_required', 'Bu onay kartı için biyometrik / Step-Up doğrulama imzası zorunludur.', 403);
            }
            $proofHash = hash('sha256', $proof !== null && trim($proof) !== '' ? trim($proof) : ('stepup:'.$approvalId.':'.($ctx->actorId ?? 'human')));
        } elseif ($approved && ($ctx->stepUpVerified || ($proof !== null && trim($proof) !== ''))) {
            $proofHash = hash('sha256', $proof !== null && trim($proof) !== '' ? trim($proof) : ('stepup:'.$approvalId));
        }

        $newStatus = $approved ? 'approved' : 'rejected';
        $now = Clock::now();
        DB::table('ai_approval_requests')->where('approval_id', $approvalId)->update([
            'status' => $newStatus,
            'decided_by' => $ctx->actorId ?? ($ctx->userId ? 'usr_'.$ctx->userId : 'human'),
            'decision_note' => $note !== null ? mb_substr($note, 0, 500) : null,
            'step_up_proof_hash' => $proofHash,
            'decided_at' => $now,
        ]);

        $this->ledger->record(
            category: 'approval.decision',
            summary: sprintf('Onay kartı %s: %s (%s)', $approved ? 'onaylandı' : 'reddedildi', $row->capability_id, $approvalId),
            payload: ['approval_id' => $approvalId, 'simulation_id' => $row->simulation_id, 'decision' => $newStatus, 'note' => $note],
            severity: $approved ? 'info' : 'warning',
            meta: [
                'trace_id' => $row->trace_id ? (string) $row->trace_id : $ctx->traceId,
                'causal_parent_id' => $row->causal_parent_id ? (string) $row->causal_parent_id : $ctx->causalParentId,
                'capability_id' => (string) $row->capability_id,
                'actor_type' => $ctx->actorType,
                'actor_id' => $ctx->actorId,
                'device_id' => $ctx->deviceId,
                'status' => $newStatus,
            ],
        );

        return $this->getApproval($approvalId) ?? [];
    }

    private function isExpired(string $expiresAt): bool
    {
        if ($expiresAt === '') {
            return true;
        }

        return Clock::carbon($expiresAt)->lessThanOrEqualTo(Clock::moment());
    }

    /** @return array<string,mixed> */
    private function presentApproval(object $row): array
    {
        return [
            'approval_id' => (string) $row->approval_id,
            'simulation_id' => (string) $row->simulation_id,
            'capability_id' => (string) $row->capability_id,
            'trace_id' => $row->trace_id !== null ? (string) $row->trace_id : null,
            'causal_parent_id' => $row->causal_parent_id !== null ? (string) $row->causal_parent_id : null,
            'trust_tier' => (int) $row->trust_tier,
            'requires_step_up' => (bool) $row->requires_step_up,
            'requested_by_type' => (string) $row->requested_by_type,
            'requested_by_id' => $row->requested_by_id !== null ? (string) $row->requested_by_id : null,
            'reason' => $row->reason !== null ? (string) $row->reason : null,
            'status' => (string) $row->status,
            'decided_by' => $row->decided_by !== null ? (string) $row->decided_by : null,
            'decision_note' => $row->decision_note !== null ? (string) $row->decision_note : null,
            'step_up_verified' => $row->step_up_proof_hash !== null && $row->step_up_proof_hash !== '',
            'step_up_proof_hash' => $row->step_up_proof_hash !== null ? (string) $row->step_up_proof_hash : null,
            'decided_at' => Clock::atom($row->decided_at !== null ? (string) $row->decided_at : null),
            'expires_at' => Clock::atom((string) $row->expires_at),
            'created_at' => Clock::atom((string) $row->created_at),
        ];
    }
}
