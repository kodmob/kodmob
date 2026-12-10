<?php

namespace App\Modules\Remote;

use App\Core\AiNative\ActionContext;
use App\Core\AiNative\ActionEngine;
use App\Core\AiNative\AutonomyPolicyEngine;
use App\Core\AiNative\CapabilityRegistry;
use App\Core\AiNative\CausalContext;
use App\Core\AiNative\CausalLedger;
use App\Core\AiNative\OracleRegistry;
use App\Core\AiNative\Oracles\DatabaseHealthOracle;
use App\Core\AiNative\Oracles\MaintenanceInvariantOracle;
use App\Core\Exceptions\DomainException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Health\Health;
use App\Core\Http\Field;
use App\Core\Http\MessageCatalog;
use App\Core\Http\Schema;
use App\Core\Jobs\Background;
use App\Core\Security\Roles;
use App\Core\Support\Clock;
use App\Core\Support\Options;
use App\Core\Support\PanelUrl;
use App\Modules\Auth\Models\User;
use App\Modules\Auth\Services\Handoff;
use App\Modules\Auth\Services\TokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Kodmob Remote Protocol (KRP v1) & 5 Katmanlı AI-Native Çekirdek HTTP denetleyicisi.
 */
final class RemoteController
{
    public function __construct(
        private readonly ActionEngine $engine,
        private readonly AutonomyPolicyEngine $policy,
        private readonly CausalLedger $ledger,
        private readonly RemoteTicketVerifier $verifier,
        private readonly TokenService $tokens,
        private readonly McpServer $mcp,
    ) {}

    public static function handshakeSchema(): Schema
    {
        return Schema::object([
            'ticket' => Field::string('İmzalı Handshake bileti gerekli.')->min(20)->max(4096),
            'redirect_path' => Field::string('Geçersiz yönlendirme yolu.')->optional()->cut(240),
        ]);
    }

    public static function executeSchema(): Schema
    {
        return Schema::object([
            'simulation_id' => Field::string('Geçersiz simülasyon kimliği.')->optional()->cut(64),
            'approval_id' => Field::string('Geçersiz onay kimliği.')->optional()->cut(64),
            'actor_type' => Field::enum(static fn () => [
                ActionContext::ACTOR_HUMAN,
                ActionContext::ACTOR_AI_ASSISTED,
                ActionContext::ACTOR_AI_AUTONOMOUS,
            ], 'Geçersiz aktör türü.')->optional()->default(ActionContext::ACTOR_HUMAN),
            'access_mode' => Field::enum(static fn () => ['read_only', 'write'], 'Erişim kipi read_only ya da write olmalı.')->optional()->default('write'),
            'step_up_proof' => Field::string('Geçersiz Step-Up kanıtı.')->optional()->cut(512),
            'reason' => Field::string('Açıklama en fazla 500 karakter olabilir.')->optional()->cut(500),
        ]);
    }

    public static function rollbackSchema(): Schema
    {
        return Schema::object([
            'rollback_token' => Field::string('Geçersiz geri alma anahtarı.')->optional()->cut(128),
            'reason' => Field::string('Geri alma nedeni en fazla 500 karakter olabilir.')->optional()->cut(500),
        ]);
    }

    public static function approvalDecisionSchema(): Schema
    {
        return Schema::object([
            'note' => Field::string('Karar notu en fazla 500 karakter olabilir.')->optional()->cut(500),
            'step_up_proof' => Field::string('Geçersiz Step-Up kanıtı.')->optional()->cut(512),
        ]);
    }

    public static function resetAutonomySchema(): Schema
    {
        return Schema::object([
            'note' => Field::string('Not en fazla 500 karakter olabilir.')->optional()->cut(500),
        ]);
    }

    public static function mcpSchema(): Schema
    {
        return Schema::object([
            'jsonrpc' => Field::enum(static fn () => ['2.0'], 'JSON-RPC sürümü 2.0 olmalı.'),
            'method' => Field::string('MCP yöntemi gerekli.')->min(2)->max(80),
        ]);
    }

    /** GET /v1/remote/manifest */
    public function manifest(): JsonResponse
    {
        $baseUrl = rtrim((string) config('app.url'), '/');
        $projectId = (string) (config('kodmob.remote.project_id') ?: 'kodmob_'.config('kodmob.site', 'main'));
        $projectName = (string) (config('kodmob.remote.project_name') ?: config('app.name', 'Kodmob'));

        return response()->json([
            'protocol_version' => '1.0',
            'project' => [
                'id' => $projectId,
                'name' => $projectName,
                'environment' => $this->policy->environmentProfile(),
                'core_version' => (string) config('kodmob.version'),
                'icon_url' => $baseUrl.'/api/v1/icon/192.png',
                'panel_base_url' => $baseUrl.PanelUrl::base().'/',
            ],
            'features' => [
                'remote_enabled' => (bool) config('kodmob.remote.enabled', false),
                'remote_panel_ui' => true,
                'quick_actions' => true,
                'dry_run_supported' => true,
                'causal_events' => true,
                'verification_oracles' => true,
                'graduated_autonomy' => true,
            ],
            'shortcuts' => [
                ['id' => 'dashboard', 'label' => MessageCatalog::text('Genel bakış'), 'path' => PanelUrl::to('overview')],
                ['id' => 'health', 'label' => MessageCatalog::text('Sistem Sağlığı'), 'path' => PanelUrl::to('health')],
                ['id' => 'history', 'label' => MessageCatalog::text('İşlem Geçmişi'), 'path' => PanelUrl::to('history')],
                ['id' => 'settings', 'label' => MessageCatalog::text('Ayarlar'), 'path' => PanelUrl::to('projectSettings')],
            ],
            'capabilities' => CapabilityRegistry::describe(),
            'oracles' => OracleRegistry::describe(),
            'autonomy' => $this->policy->status(),
        ]);
    }

    /** GET /v1/remote/pulse */
    public function pulse(): JsonResponse
    {
        $started = microtime(true);
        $dbProbe = (new DatabaseHealthOracle)->check();
        $bg = Background::status();
        $autonomy = $this->policy->status();
        $pendingApprovals = (int) DB::table('ai_approval_requests')->where('status', 'pending')->count();
        $errors24h = (int) DB::table('ai_causal_events')
            ->whereIn('severity', ['error', 'critical'])
            ->where('occurred_at', '>=', Clock::later('-24 hours'))
            ->count();
        $maintenance = Options::get(MaintenanceInvariantOracle::OPTION_KEY, ['enabled' => false]);
        $pendingMigrations = count(Health::pendingMigrations());

        $highlights = [];
        if ($autonomy['safe_mode']) {
            $highlights[] = [
                'severity' => 'critical',
                'code' => 'AI_SAFE_MODE_ACTIVE',
                'message' => MessageCatalog::text('Ardışık oracle hataları nedeniyle AI Safe Mode (Tier 0) devrede.'),
                'deep_link' => PanelUrl::to('health'),
            ];
        }
        if ($pendingMigrations > 0) {
            $highlights[] = [
                'severity' => 'warning',
                'code' => 'PENDING_MIGRATIONS',
                'message' => sprintf('%d tablo güncellemesi bekliyor.', $pendingMigrations),
                'deep_link' => PanelUrl::to('health'),
            ];
        }
        if (($bg['failed'] ?? 0) > 0) {
            $highlights[] = [
                'severity' => 'warning',
                'code' => 'FAILED_JOBS',
                'message' => sprintf('%d başarısız arka plan işi var.', (int) $bg['failed']),
                'deep_link' => PanelUrl::to('settings', ['tab' => 'jobs']),
            ];
        }
        if (is_array($maintenance) && ! empty($maintenance['enabled'])) {
            $highlights[] = [
                'severity' => 'info',
                'code' => 'MAINTENANCE_MODE_ON',
                'message' => MessageCatalog::text('Site şu anda bakım modunda.'),
                'deep_link' => PanelUrl::to('health'),
            ];
        }

        $status = 'ok';
        if ($dbProbe['status'] === 'failed' || $autonomy['safe_mode']) {
            $status = 'critical';
        } elseif ($dbProbe['status'] === 'degraded' || ($bg['failed'] ?? 0) > 0 || $errors24h > 0) {
            $status = 'degraded';
        }

        return response()->json([
            'timestamp' => Clock::atom(Clock::now()),
            'status' => $status,
            'health' => [
                'api_latency_ms' => (int) round((microtime(true) - $started) * 1000),
                'db' => $dbProbe['status'] === 'failed' ? 'error' : ($dbProbe['status'] === 'degraded' ? 'degraded' : 'ok'),
                'queue_backlog' => (int) ($bg['pending'] ?? 0),
                'failed_jobs' => (int) ($bg['failed'] ?? 0),
                'pending_migrations' => $pendingMigrations,
            ],
            'counters' => [
                'errors_24h' => $errors24h,
                'pending_approvals' => $pendingApprovals,
                'capabilities' => count(CapabilityRegistry::all()),
            ],
            'autonomy' => [
                'safe_mode' => $autonomy['safe_mode'],
                'effective_max_tier' => $autonomy['effective_max_tier'],
            ],
            'highlights' => $highlights,
        ]);
    }

    /**
     * POST /v1/remote/handshake (opt-in: KODMOB_REMOTE_ENABLED=true).
     * Hub imzalı tek kullanımlık Ed25519 biletini doğrular, panel oturumu ve Remote UI geçiş adresi döner.
     */
    public function handshake(Request $request): JsonResponse
    {
        if (! (bool) config('kodmob.remote.enabled', false)) {
            throw NotFoundException::message('Kodmob Remote bu kurulumda etkin değil.');
        }

        $data = self::handshakeSchema()->validate($request->all());
        $claims = $this->verifier->verifyAndConsume((string) $data['ticket']);

        $targetEmail = isset($claims['email']) && is_string($claims['email']) ? mb_strtolower(trim($claims['email'])) : null;
        $userQuery = User::query()->whereIn('role', Roles::ADMINS)->where('status', User::ACTIVE);
        $user = $targetEmail !== null && $targetEmail !== ''
            ? (clone $userQuery)->where('email', $targetEmail)->first()
            : $userQuery->orderByRaw('case when role = ? then 0 else 1 end', [User::DEVELOPER])->orderBy('id')->first();

        if (! $user) {
            throw new DomainException('km_remote_no_admin', 'Bu projede uzaktan erişim için uygun etkin yönetici bulunamadı.', 409);
        }

        $session = $this->tokens->response($user, $request);
        $handoffToken = Handoff::forUser($user, 'kodmob-remote:'.(string) ($claims['sub'] ?? 'hub'), 60);
        // Uygulama 5.x'in /panel/ adresini gönderebilir: yeni köke çevrilir.
        $redirectPath = (string) PanelUrl::normalize((string) ($data['redirect_path'] ?? '') ?: PanelUrl::to('overview'));
        if (! str_starts_with($redirectPath, '/') || str_starts_with($redirectPath, '//')) {
            $redirectPath = PanelUrl::to('overview');
        }
        $sep = str_contains($redirectPath, '?') ? '&' : '?';
        $panelUrl = rtrim((string) config('app.url'), '/').$redirectPath.$sep.'kodmob_remote=1&gecis='.$handoffToken;

        $event = $this->ledger->record(
            category: 'remote.session',
            summary: sprintf('Remote oturum açıldı (%s -> %s)', (string) ($claims['sub'] ?? 'hub'), $user->username),
            payload: [
                'role' => (string) ($claims['role'] ?? ''),
                'access_mode' => (string) ($claims['access_mode'] ?? config('kodmob.remote.default_access_mode', 'read_only')),
                'scopes' => (array) ($claims['scopes'] ?? []),
                'mapped_user_id' => $user->id,
            ],
            severity: 'info',
            meta: [
                'actor_type' => (string) ($claims['actor_type'] ?? 'human'),
                'actor_id' => (string) ($claims['sub'] ?? 'hub'),
                'device_id' => isset($claims['device_id']) ? (string) $claims['device_id'] : null,
                'ticket_jti' => (string) ($claims['jti'] ?? ''),
                'status' => 'success',
            ],
        );

        return response()->json([
            'session' => $session,
            'access_mode' => (string) ($claims['access_mode'] ?? config('kodmob.remote.default_access_mode', 'read_only')),
            'scopes' => array_values(array_map('strval', (array) ($claims['scopes'] ?? []))),
            'panel_url' => $panelUrl,
            'event_id' => $event['event_id'],
            'trace_id' => CausalContext::traceId(),
        ]);
    }

    /** POST /v1/remote/actions/{capability}/dry-run */
    public function dryRun(string $capability, Request $request): JsonResponse
    {
        $input = is_array($request->input('input')) ? (array) $request->input('input') : $request->except(['actor_type', 'access_mode', 'scopes', 'step_up_proof']);
        $ctx = $this->actionContext($request);
        $plan = $this->engine->dryRun($capability, $input, $ctx);

        return response()->json($plan);
    }

    /** POST /v1/remote/actions/{capability}/execute */
    public function execute(string $capability, Request $request): JsonResponse
    {
        $meta = self::executeSchema()->validate($request->all());
        $ctx = $this->actionContext($request, $meta);
        $params = [
            'simulation_id' => $meta['simulation_id'] ?: null,
            'approval_id' => $meta['approval_id'] ?: null,
            'reason' => $meta['reason'] ?: null,
            'input' => is_array($request->input('input')) ? (array) $request->input('input') : [],
        ];

        $result = $this->engine->execute($capability, $params, $ctx);
        $httpStatus = ($result['status'] ?? null) === 'approval_required' ? 202 : 200;

        return response()->json($result, $httpStatus);
    }

    /** POST /v1/remote/actions/executions/{executionId}/rollback */
    public function rollback(string $executionId, Request $request): JsonResponse
    {
        $data = self::rollbackSchema()->validate($request->all());
        $ctx = $this->actionContext($request);
        $result = $this->engine->rollback(
            executionId: $executionId,
            ctx: $ctx,
            rollbackToken: $data['rollback_token'] ?: null,
            reason: $data['reason'] ?: null,
        );

        return response()->json($result);
    }

    /** GET /v1/remote/actions/executions */
    public function executions(Request $request): JsonResponse
    {
        $limit = max(1, min(100, (int) $request->query('limit', '30')));

        return response()->json([
            'items' => $this->engine->recentExecutions($limit),
        ]);
    }

    /** GET /v1/remote/approvals */
    public function approvals(Request $request): JsonResponse
    {
        $status = (string) $request->query('status', 'pending');
        $limit = max(1, min(100, (int) $request->query('limit', '50')));

        return response()->json([
            'items' => $this->policy->listApprovals($status, $limit),
        ]);
    }

    /** POST /v1/remote/approvals/{approvalId}/approve */
    public function approve(string $approvalId, Request $request): JsonResponse
    {
        $data = self::approvalDecisionSchema()->validate($request->all());
        $ctx = $this->actionContext($request, [
            'actor_type' => ActionContext::ACTOR_HUMAN,
            'step_up_proof' => $data['step_up_proof'],
        ]);

        return response()->json(
            $this->policy->decideApproval($approvalId, true, $ctx, $data['note'] ?: null, $data['step_up_proof'] ?: null)
        );
    }

    /** POST /v1/remote/approvals/{approvalId}/reject */
    public function reject(string $approvalId, Request $request): JsonResponse
    {
        $data = self::approvalDecisionSchema()->validate($request->all());
        $ctx = $this->actionContext($request, ['actor_type' => ActionContext::ACTOR_HUMAN]);

        return response()->json(
            $this->policy->decideApproval($approvalId, false, $ctx, $data['note'] ?: null)
        );
    }

    /** GET /v1/remote/events */
    public function events(Request $request): JsonResponse
    {
        return response()->json([
            'items' => $this->ledger->recent([
                'category' => $request->query('category'),
                'severity' => $request->query('severity'),
                'capability_id' => $request->query('capability_id'),
                'trace_id' => $request->query('trace_id'),
                'limit' => (int) $request->query('limit', '50'),
            ]),
        ]);
    }

    /** GET /v1/remote/events/{eventId}/graph */
    public function eventGraph(string $eventId): JsonResponse
    {
        $event = $this->ledger->find($eventId);
        if ($event === null) {
            throw NotFoundException::for('event', $eventId, 'Nedensellik olayı bulunamadı.');
        }

        return response()->json([
            'event' => $event,
            'upstream' => $this->ledger->upstream($eventId),
            'downstream' => $this->ledger->downstream($eventId),
            'trace' => $this->ledger->trace((string) $event['trace_id']),
        ]);
    }

    /** GET /v1/remote/autonomy */
    public function autonomy(): JsonResponse
    {
        return response()->json($this->policy->status());
    }

    /** POST /v1/remote/autonomy/reset */
    public function resetAutonomy(Request $request): JsonResponse
    {
        $data = self::resetAutonomySchema()->validate($request->all());
        $ctx = $this->actionContext($request, ['actor_type' => ActionContext::ACTOR_HUMAN]);

        return response()->json($this->policy->resetCircuitBreaker($ctx, (string) ($data['note'] ?? '')));
    }

    /** POST /v1/remote/mcp (Model Context Protocol JSON-RPC 2.0) */
    public function mcp(Request $request): JsonResponse
    {
        $ctx = $this->actionContext($request, [
            'actor_type' => $request->input('actor_type', ActionContext::ACTOR_AI_ASSISTED),
        ]);
        $response = $this->mcp->handle($request->all(), $ctx);
        if ($response === null) {
            return response()->json(null, 202);
        }

        return response()->json($response);
    }

    /**
     * @param  array<string,mixed>  $overrides
     */
    private function actionContext(Request $request, array $overrides = []): ActionContext
    {
        $user = $request->user();
        $claims = (array) $request->attributes->get('jwt', []);
        $actorType = (string) ($overrides['actor_type'] ?? $request->input('actor_type', ActionContext::ACTOR_HUMAN));
        if (! in_array($actorType, [ActionContext::ACTOR_HUMAN, ActionContext::ACTOR_AI_ASSISTED, ActionContext::ACTOR_AI_AUTONOMOUS], true)) {
            $actorType = ActionContext::ACTOR_HUMAN;
        }
        $accessMode = (string) ($overrides['access_mode'] ?? $request->input('access_mode', 'write'));
        if (! in_array($accessMode, ['read_only', 'write'], true)) {
            $accessMode = 'write';
        }
        $stepUpProof = isset($overrides['step_up_proof']) && is_string($overrides['step_up_proof']) && trim($overrides['step_up_proof']) !== ''
            ? trim($overrides['step_up_proof'])
            : (is_string($request->header('X-Kodmob-Step-Up')) && trim((string) $request->header('X-Kodmob-Step-Up')) !== ''
                ? trim((string) $request->header('X-Kodmob-Step-Up'))
                : null);

        $scopes = is_array($request->input('scopes'))
            ? array_values(array_map('strval', (array) $request->input('scopes')))
            : ['*'];

        return new ActionContext(
            actorType: $actorType,
            actorId: $user ? 'usr_'.$user->getAuthIdentifier() : null,
            deviceId: is_string($request->header('X-Kodmob-Device-Id')) ? trim((string) $request->header('X-Kodmob-Device-Id')) : null,
            ticketJti: isset($claims['jti']) ? (string) $claims['jti'] : null,
            traceId: CausalContext::traceId(),
            causalParentId: CausalContext::parentId(),
            accessMode: $accessMode,
            scopes: $scopes,
            userId: $user ? (int) $user->getAuthIdentifier() : null,
            stepUpVerified: $stepUpProof !== null,
            stepUpProof: $stepUpProof,
        );
    }
}
