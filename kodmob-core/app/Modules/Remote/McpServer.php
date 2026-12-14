<?php

namespace App\Modules\Remote;

use App\Core\AiNative\ActionContext;
use App\Core\AiNative\ActionEngine;
use App\Core\AiNative\AutonomyPolicyEngine;
use App\Core\AiNative\CapabilityDefinition;
use App\Core\AiNative\CapabilityRegistry;
use App\Core\AiNative\CausalLedger;
use App\Core\AiNative\OracleRegistry;
use App\Core\AiNative\Oracles\DatabaseHealthOracle;
use App\Core\Exceptions\DomainException;
use App\Core\Health\Health;
use App\Core\Http\MessageCatalog;
use App\Core\Jobs\Background;
use App\Core\Support\Clock;
use App\Core\Support\Text;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Standart Model Context Protocol (MCP, JSON-RPC 2.0) sunucusu.
 *
 * Tek kaynaktan (`CapabilityRegistry`, `OracleRegistry`, `CausalLedger`, `AutonomyPolicyEngine`)
 * beslenir; açık olan çekirdek, çatı, paket ve proje modüllerinin tüm AI-Native yeteneklerini
 * harici yapay zekâ ajanlarına (`tools/list`, `tools/call`, `resources/list`, `resources/read`) sunar.
 */
final class McpServer
{
    public const PROTOCOL_VERSION = '2025-03-26';

    public function __construct(
        private readonly ActionEngine $engine,
        private readonly AutonomyPolicyEngine $policy,
        private readonly CausalLedger $ledger,
    ) {}

    /**
     * JSON-RPC 2.0 isteğini işler ve MCP yanıt dizisi döner (bildirimlerde null).
     *
     * @param  array<string,mixed>  $payload
     * @return array<string,mixed>|null
     */
    public function handle(array $payload, ActionContext $ctx): ?array
    {
        $id = $payload['id'] ?? null;
        $hasId = array_key_exists('id', $payload);
        $jsonrpc = (string) ($payload['jsonrpc'] ?? '');
        $method = (string) ($payload['method'] ?? '');
        $params = is_array($payload['params'] ?? null) ? $payload['params'] : [];

        if ($jsonrpc !== '2.0' || $method === '') {
            return $this->error($id, -32600, 'Geçersiz JSON-RPC 2.0 isteği.');
        }

        // JSON-RPC bildirimi (id yok): ör. `notifications/initialized`.
        if (! $hasId && str_starts_with($method, 'notifications/')) {
            return null;
        }

        try {
            $result = match ($method) {
                'initialize' => $this->initialize(),
                'ping' => (object) [],
                'tools/list' => ['tools' => $this->listTools()],
                'tools/call' => $this->callTool($params, $ctx),
                'resources/list' => ['resources' => $this->listResources()],
                'resources/read' => $this->readResource($params),
                default => null,
            };

            if ($result === null) {
                return $this->error($id, -32601, "Desteklenmeyen MCP yöntemi: {$method}");
            }

            return [
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => $result,
            ];
        } catch (DomainException $e) {
            return $this->error($id, -32000, $e->getMessage(), ['code' => $e->errorCode(), 'details' => $e->details()]);
        } catch (Throwable $e) {
            return $this->error($id, -32603, 'MCP çağrısı sırasında beklenmeyen bir hata oluştu.');
        }
    }

    /** @return array<string,mixed> */
    private function initialize(): array
    {
        return [
            'protocolVersion' => self::PROTOCOL_VERSION,
            'capabilities' => [
                'tools' => ['listChanged' => false],
                'resources' => ['listChanged' => false],
            ],
            'serverInfo' => [
                'name' => 'kodmob-core',
                'version' => (string) config('kodmob.version', '4.6.0'),
            ],
            'instructions' => 'Kodmob AI-Native çekirdeği: Tier 2/3 aksiyonlar önce mode="dry_run" ile planlanıp onay kartı gerektirir; her yazma işlemi oracle doğrulamasından geçer ve rollback destekler.',
        ];
    }

    /** @return list<array<string,mixed>> */
    private function listTools(): array
    {
        $tools = [
            [
                'name' => 'kodmob.pulse',
                'description' => 'Projenin canlı sağlık durumu, veritabanı, kuyruk, bekleyen migration, otonomi tavanı ve Safe Mode özetini döner (Tier 0, salt-okunur).',
                'inputSchema' => ['type' => 'object', 'properties' => (object) []],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'kodmob.causal.graph',
                'description' => 'Nedensellik Günlüğü (DAG): event_id verilirse kök neden (upstream) ve etki (downstream) zincirini; verilmezse son olayları döner (Tier 0).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'event_id' => ['type' => 'string', 'description' => 'İncelenecek olay kimliği (evt_...).'],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                    ],
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'kodmob.approvals.list',
                'description' => 'Bekleyen veya sonuçlanan Tier 2/3 onay kartlarını listeler (Tier 0).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['pending', 'approved', 'rejected', 'expired', 'all']],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                    ],
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'kodmob.action.rollback',
                'description' => 'Zaman Makinesi: geri alınabilir bir çalıştırmayı (execution_id) önceki durumuna atomik olarak döndürür.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['execution_id'],
                    'properties' => [
                        'execution_id' => ['type' => 'string'],
                        'rollback_token' => ['type' => 'string'],
                        'reason' => ['type' => 'string'],
                    ],
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            ],
        ];

        foreach (CapabilityRegistry::all() as $handler) {
            $def = $handler->definition();
            $schema = $def->inputSchema;
            $properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
            $properties['mode'] = [
                'type' => 'string',
                'enum' => ['dry_run', 'execute'],
                'default' => $def->trustTier >= 2 ? 'dry_run' : 'execute',
                'description' => 'dry_run etkiyi ve plan_hash mührünü hesaplar; execute politika + oracle denetimiyle uygular.',
            ];
            $properties['simulation_id'] = ['type' => 'string', 'description' => 'Önceki dry_run çıktısındaki plan kimliği.'];
            $properties['approval_id'] = ['type' => 'string', 'description' => 'Onaylanmış Tier 2/3 onay kartı kimliği.'];
            $properties['reason'] = ['type' => 'string', 'description' => 'İşlem gerekçesi.'];

            $tools[] = [
                'name' => $def->id,
                'description' => sprintf('%s [Tier %d · etki: %s · geri alınabilir: %s]', $def->description, $def->trustTier, $def->blastRadius, $def->reversible ? 'evet' : 'hayır'),
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) $properties,
                ],
                'annotations' => [
                    'readOnlyHint' => $def->trustTier === 0,
                    'destructiveHint' => ! $def->reversible || in_array($def->blastRadius, [CapabilityDefinition::BLAST_HIGH, CapabilityDefinition::BLAST_CRITICAL], true),
                    'idempotentHint' => $def->idempotent,
                    'openWorldHint' => false,
                ],
            ];
        }

        return $tools;
    }

    /**
     * @param  array<string,mixed>  $params
     * @return array{content:list<array{type:string,text:string}>,isError:bool}
     */
    private function callTool(array $params, ActionContext $ctx): array
    {
        $name = trim((string) ($params['name'] ?? ''));
        $args = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];

        if ($name === '') {
            return $this->toolResult(['error' => 'Araç adı (name) gerekli.'], true);
        }

        try {
            return $this->builtinTool($name, $args, $ctx) ?? $this->capabilityTool($name, $args, $ctx);
        } catch (DomainException $e) {
            return $this->toolResult([
                'code' => $e->errorCode(),
                'message' => $e->getMessage(),
                'details' => $e->details(),
            ], true);
        }
    }

    /**
     * Çatının kendi araçları: anlık durum, nedensellik grafiği, onay kartları, geri alma. Başka adda null.
     *
     * @param  array<string,mixed>  $args
     * @return array{content:list<array{type:string,text:string}>,isError:bool}|null
     */
    private function builtinTool(string $name, array $args, ActionContext $ctx): ?array
    {
        if ($name === 'kodmob.pulse') {
            return $this->toolResult($this->pulseSnapshot(), false);
        }
        if ($name === 'kodmob.causal.graph') {
            $eventId = trim((string) ($args['event_id'] ?? ''));
            if ($eventId !== '') {
                $event = $this->ledger->find($eventId);

                return $this->toolResult([
                    'event' => $event,
                    'upstream' => $event ? $this->ledger->upstream($eventId) : [],
                    'downstream' => $event ? $this->ledger->downstream($eventId) : [],
                ], $event === null);
            }

            return $this->toolResult(['items' => $this->ledger->recent(['limit' => (int) ($args['limit'] ?? 30)])], false);
        }
        if ($name === 'kodmob.approvals.list') {
            $status = isset($args['status']) ? (string) $args['status'] : 'pending';
            $limit = max(1, min(100, (int) ($args['limit'] ?? 30)));

            return $this->toolResult(['items' => $this->policy->listApprovals($status, $limit)], false);
        }
        if ($name === 'kodmob.action.rollback') {
            $executionId = trim((string) ($args['execution_id'] ?? ''));
            $res = $this->engine->rollback(
                executionId: $executionId,
                ctx: $ctx,
                rollbackToken: isset($args['rollback_token']) ? (string) $args['rollback_token'] : null,
                reason: isset($args['reason']) ? (string) $args['reason'] : null,
            );

            return $this->toolResult($res, false);
        }

        return null;
    }

    /**
     * Yetenek aracı (CapabilityRegistry): Tier 2 ve üstünde simülasyon verilmediyse önce dry-run; onay gerekirse
     * planın farkı, etkisi ve uyarıları yanıtta.
     *
     * @param  array<string,mixed>  $args
     * @return array{content:list<array{type:string,text:string}>,isError:bool}
     */
    private function capabilityTool(string $name, array $args, ActionContext $ctx): array
    {
        if (! CapabilityRegistry::has($name)) {
            return $this->toolResult(['error' => "Bilinmeyen MCP aracı: {$name}"], true);
        }

        $def = CapabilityRegistry::get($name)->definition();
        $mode = (string) ($args['mode'] ?? ($def->trustTier >= 2 ? 'dry_run' : 'execute'));
        $input = array_diff_key($args, array_flip(['mode', 'simulation_id', 'approval_id', 'reason']));

        if ($mode === 'dry_run') {
            return $this->toolResult($this->engine->dryRun($name, $input, $ctx), false);
        }

        $simulationId = isset($args['simulation_id']) && is_string($args['simulation_id']) && trim($args['simulation_id']) !== ''
            ? trim($args['simulation_id'])
            : null;
        $plan = null;
        if ($simulationId === null && $def->trustTier >= 2) {
            $plan = $this->engine->dryRun($name, $input, $ctx);
            if (! $plan['valid']) {
                return $this->toolResult($plan, true);
            }
            $simulationId = (string) $plan['simulation_id'];
        }

        $res = $this->engine->execute($name, [
            'simulation_id' => $simulationId,
            'approval_id' => isset($args['approval_id']) ? (string) $args['approval_id'] : null,
            'reason' => isset($args['reason']) ? (string) $args['reason'] : null,
            'input' => $input,
        ], $ctx);

        if ($plan !== null && ($res['status'] ?? null) === 'approval_required') {
            $res['diff'] = $plan['diff'];
            $res['impact_summary'] = $plan['impact_summary'];
            $res['warnings'] = $plan['warnings'];
        }

        return $this->toolResult($res, false);
    }

    /** @return list<array{uri:string,name:string,description:string,mimeType:string}> */
    private function listResources(): array
    {
        return [
            ['uri' => 'kodmob://manifest', 'name' => 'Manifest', 'description' => 'Kayıtlı yetenekler, orakıllar ve otonomi politikası', 'mimeType' => 'application/json'],
            ['uri' => 'kodmob://pulse', 'name' => 'Pulse', 'description' => 'Canlı sistem sağlığı ve KPI özeti', 'mimeType' => 'application/json'],
            ['uri' => 'kodmob://autonomy', 'name' => 'Autonomy', 'description' => 'Dereceli otonomi tavanı, kota ve Circuit Breaker durumu', 'mimeType' => 'application/json'],
            ['uri' => 'kodmob://events/recent', 'name' => 'Recent Causal Events', 'description' => 'Son 30 nedensellik günlüğü olayı', 'mimeType' => 'application/json'],
        ];
    }

    /**
     * @param  array<string,mixed>  $params
     * @return array{contents:list<array{uri:string,mimeType:string,text:string}>}
     */
    private function readResource(array $params): array
    {
        $uri = trim((string) ($params['uri'] ?? ''));
        $data = match ($uri) {
            'kodmob://manifest' => [
                'protocol_version' => '1.0',
                'core_version' => (string) config('kodmob.version'),
                'capabilities' => CapabilityRegistry::describe(),
                'oracles' => OracleRegistry::describe(),
                'autonomy' => $this->policy->status(),
            ],
            'kodmob://pulse' => $this->pulseSnapshot(),
            'kodmob://autonomy' => $this->policy->status(),
            'kodmob://events/recent' => ['items' => $this->ledger->recent(['limit' => 30])],
            default => throw new DomainException('km_mcp_resource_not_found', MessageCatalog::format('Kaynak bulunamadı: {uri}', ['uri' => $uri]), 404),
        };

        return [
            'contents' => [[
                'uri' => $uri,
                'mimeType' => 'application/json',
                'text' => Text::json($data),
            ]],
        ];
    }

    /** @return array<string,mixed> */
    private function pulseSnapshot(): array
    {
        $db = (new DatabaseHealthOracle)->check();
        $bg = Background::status();
        $autonomy = $this->policy->status();

        return [
            'timestamp' => Clock::atom(Clock::now()),
            'db' => $db,
            'queue' => ['pending' => (int) ($bg['pending'] ?? 0), 'failed' => (int) ($bg['failed'] ?? 0)],
            'pending_migrations' => count(Health::pendingMigrations()),
            'pending_approvals' => (int) DB::table('ai_approval_requests')->where('status', 'pending')->count(),
            'autonomy' => $autonomy,
        ];
    }

    /**
     * @param  array<string,mixed>  $data
     * @return array{content:list<array{type:string,text:string}>,isError:bool}
     */
    private function toolResult(array $data, bool $isError): array
    {
        return [
            'content' => [[
                'type' => 'text',
                'text' => Text::json($data),
            ]],
            'isError' => $isError,
        ];
    }

    /**
     * @param  array<string,mixed>|null  $data
     * @return array<string,mixed>
     */
    private function error(mixed $id, int $code, string $message, ?array $data = null): array
    {
        $err = ['code' => $code, 'message' => $message];
        if ($data !== null) {
            $err['data'] = $data;
        }

        return [
            'jsonrpc' => '2.0',
            'id' => $id,
            'error' => $err,
        ];
    }
}
