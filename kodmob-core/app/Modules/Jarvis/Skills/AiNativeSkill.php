<?php

namespace App\Modules\Jarvis\Skills;

use App\Core\AiNative\ActionContext;
use App\Core\AiNative\ActionEngine;
use App\Core\AiNative\CapabilityHandler;
use App\Core\AiNative\CausalContext;
use App\Core\Security\Capability;
use Illuminate\Support\Facades\Auth;

/**
 * Bir AI-Native yeteneğini (`CapabilityHandler`) Jarvis sohbet aracına sarar.
 *
 * Her modülün `Module::aiCapabilities()` ile bildirdiği yetenek otomatik olarak
 * `ai_cap_<alan>_<islem>` adıyla Jarvis'e açılır; çalıştırma her zaman 5 katmanlı
 * `ActionEngine` (dry-run, policy, oracle, rollback, causal ledger) üzerinden geçer.
 */
final class AiNativeSkill implements Skill
{
    public function __construct(private readonly CapabilityHandler $handler) {}

    public function name(): string
    {
        return 'ai_cap_'.str_replace('.', '_', $this->handler->definition()->id);
    }

    public function title(): string
    {
        return $this->handler->definition()->title;
    }

    public function capability(): string
    {
        return Capability::MANAGE_SYSTEM;
    }

    public function description(): string
    {
        $def = $this->handler->definition();
        $tierNote = match ($def->trustTier) {
            0 => 'Tier 0 (salt-okunur gözlem).',
            1 => 'Tier 1 (otonom güvenli, geri alınabilir).',
            2 => 'Tier 2 (hazırla ve onaya sun: dry-run ile plan/onay kartı açar, onay sonrası uygulanır).',
            default => 'Tier 3 (insan kilidi: açık insan onayı ve biyometrik Step-Up olmadan uygulanamaz).',
        };

        return "{$def->description} [{$def->id} · {$tierNote}]";
    }

    public function inputSchema(): array
    {
        $schema = $this->handler->definition()->inputSchema;
        $properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
        $properties['mode'] = [
            'type' => 'string',
            'enum' => ['dry_run', 'execute'],
            'description' => 'dry_run yalnızca etkiyi ve farkı (diff) hesaplar; execute politika ve oracle denetimiyle uygular.',
        ];
        $properties['simulation_id'] = [
            'type' => 'string',
            'description' => 'Önceki dry_run çıktısından alınan plan kimliği (Tier 2+ için önerilir).',
        ];
        $properties['approval_id'] = [
            'type' => 'string',
            'description' => 'İnsan tarafından onaylanmış onay kartı kimliği (Tier 2/3 çalıştırma için).',
        ];
        $properties['reason'] = [
            'type' => 'string',
            'description' => 'İşlemin kısa gerekçesi (onay kartı ve nedensellik günlüğüne yazılır).',
        ];

        return [
            'type' => 'object',
            'properties' => (object) $properties,
            'required' => [],
        ];
    }

    public function run(array $input): array
    {
        $def = $this->handler->definition();
        $engine = app(ActionEngine::class);
        $mode = (string) ($input['mode'] ?? 'execute');
        $simulationId = isset($input['simulation_id']) && is_string($input['simulation_id']) && trim($input['simulation_id']) !== ''
            ? trim($input['simulation_id'])
            : null;
        $approvalId = isset($input['approval_id']) && is_string($input['approval_id']) && trim($input['approval_id']) !== ''
            ? trim($input['approval_id'])
            : null;
        $reason = isset($input['reason']) && is_string($input['reason']) && trim($input['reason']) !== ''
            ? trim($input['reason'])
            : null;

        $payload = array_diff_key($input, array_flip(['mode', 'simulation_id', 'approval_id', 'reason']));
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

        if ($mode === 'dry_run') {
            return $engine->dryRun($def->id, $payload, $ctx);
        }

        // Tier 2/3 için simulation_id henüz verilmediyse önce dry-run planını üret, ardından politika motoruna sok.
        $plan = null;
        if ($simulationId === null && $def->trustTier >= 2) {
            $plan = $engine->dryRun($def->id, $payload, $ctx);
            if (! $plan['valid']) {
                return $plan;
            }
            $simulationId = (string) $plan['simulation_id'];
        }

        $result = $engine->execute($def->id, [
            'simulation_id' => $simulationId,
            'approval_id' => $approvalId,
            'reason' => $reason,
            'input' => $payload,
        ], $ctx);

        if ($plan !== null && ($result['status'] ?? null) === 'approval_required') {
            $result['diff'] = $plan['diff'];
            $result['impact_summary'] = $plan['impact_summary'];
            $result['warnings'] = $plan['warnings'];
        }

        return $result;
    }
}
