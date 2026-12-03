<?php

namespace App\Modules\Jarvis\Skills;

use App\Core\AiNative\ActionContext;
use App\Core\AiNative\ActionEngine;
use App\Core\AiNative\AutonomyPolicyEngine;
use App\Core\AiNative\CapabilityRegistry;
use App\Core\AiNative\CausalContext;
use App\Core\AiNative\CausalLedger;
use App\Core\AiNative\OracleRegistry;
use App\Core\Exceptions\ValidationException;
use App\Core\Security\Capability;
use Illuminate\Support\Facades\Auth;

/**
 * 5 Katmanlı AI-Native Çekirdek <-> Jarvis köprüsü.
 *
 * Çekirdek, resmî modüller, araç paketleri ve proje modüllerinin `aiCapabilities()` ile
 * bildirdiği tüm yetenekleri + durum/nedensellik grafiği ve geri alma araçlarını Jarvis'e açar.
 */
final class AiNativeTools
{
    /** @return list<Skill> */
    public static function all(): array
    {
        $tools = [
            self::statusSkill(),
            self::rollbackSkill(),
        ];

        foreach (CapabilityRegistry::all() as $handler) {
            $tools[] = new AiNativeSkill($handler);
        }

        return $tools;
    }

    private static function statusSkill(): Skill
    {
        return new class implements Skill
        {
            public function name(): string
            {
                return 'ai_native_status';
            }

            public function title(): string
            {
                return 'AI-Native sistem durumu ve nedensellik grafiği';
            }

            public function capability(): string
            {
                return Capability::MANAGE_SYSTEM;
            }

            public function description(): string
            {
                return 'Kayıtlı AI-Native yetenekleri, orakılları, otonomi/Safe Mode durumunu, bekleyen onay kartlarını, son aksiyonları ve istenirse bir olayın kök neden / etki grafiğini (event_id) okur.';
            }

            public function inputSchema(): array
            {
                return [
                    'type' => 'object',
                    'properties' => (object) [
                        'event_id' => ['type' => 'string', 'description' => 'Kök neden (upstream) ve etki (downstream) grafiği incelenecek olay kimliği (evt_...).'],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'description' => 'Son olay ve çalıştırma sınırı (varsayılan 15).'],
                    ],
                    'required' => [],
                ];
            }

            public function run(array $input): array
            {
                $ledger = app(CausalLedger::class);
                $eventId = isset($input['event_id']) && is_string($input['event_id']) ? trim($input['event_id']) : '';
                if ($eventId !== '') {
                    $event = $ledger->find($eventId);

                    return [
                        'event' => $event,
                        'upstream' => $event ? $ledger->upstream($eventId) : [],
                        'downstream' => $event ? $ledger->downstream($eventId) : [],
                    ];
                }

                $limit = max(1, min(50, (int) ($input['limit'] ?? 15)));
                $policy = app(AutonomyPolicyEngine::class);
                $engine = app(ActionEngine::class);

                return [
                    'autonomy' => $policy->status(),
                    'capabilities' => CapabilityRegistry::describe(),
                    'oracles' => OracleRegistry::describe(),
                    'pending_approvals' => $policy->listApprovals('pending', $limit),
                    'recent_executions' => $engine->recentExecutions($limit),
                    'recent_events' => $ledger->recent(['limit' => $limit]),
                ];
            }
        };
    }

    private static function rollbackSkill(): Skill
    {
        return new class implements Skill
        {
            public function name(): string
            {
                return 'ai_native_rollback';
            }

            public function title(): string
            {
                return 'AI-Native aksiyonu geri al (Zaman Makinesi)';
            }

            public function capability(): string
            {
                return Capability::MANAGE_SYSTEM;
            }

            public function description(): string
            {
                return 'Geri alınabilir bir AI-Native aksiyonu (execution_id) önceki durumuna atomik olarak döndürür.';
            }

            public function inputSchema(): array
            {
                return [
                    'type' => 'object',
                    'properties' => (object) [
                        'execution_id' => ['type' => 'string', 'description' => 'Geri alınacak çalıştırma kimliği (exe_...).'],
                        'rollback_token' => ['type' => 'string', 'description' => 'Çalıştırma yanıtında dönen geri alma anahtarı (varsa).'],
                        'reason' => ['type' => 'string', 'description' => 'Geri alma gerekçesi.'],
                    ],
                    'required' => ['execution_id'],
                ];
            }

            public function run(array $input): array
            {
                $executionId = trim((string) ($input['execution_id'] ?? ''));
                if ($executionId === '') {
                    throw ValidationException::field('execution_id', 'Geri alınacak çalıştırma kimliği (execution_id) gerekli.');
                }

                $user = Auth::user();
                $ctx = new ActionContext(
                    actorType: ActionContext::ACTOR_AI_ASSISTED,
                    actorId: $user ? 'usr_'.$user->getAuthIdentifier() : 'jarvis',
                    traceId: CausalContext::traceId(),
                    causalParentId: CausalContext::parentId(),
                    accessMode: 'write',
                    scopes: ['*'],
                    userId: $user ? (int) $user->getAuthIdentifier() : null,
                );

                return app(ActionEngine::class)->rollback(
                    executionId: $executionId,
                    ctx: $ctx,
                    rollbackToken: isset($input['rollback_token']) && is_string($input['rollback_token']) && trim($input['rollback_token']) !== '' ? trim($input['rollback_token']) : null,
                    reason: isset($input['reason']) && is_string($input['reason']) && trim($input['reason']) !== '' ? trim($input['reason']) : null,
                );
            }
        };
    }
}
