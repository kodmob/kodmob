<?php

namespace App\Core\AiNative;

use App\Core\Support\Clock;
use App\Core\Support\Text;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Katman 3: Nedensellik Günlüğü (Causal Event Ledger).
 *
 * Olayları yalnızca düz satır olarak değil, `trace_id` ve `causal_parent_id` alanlarıyla
 * Yönlü Çevrimsiz Graf (DAG) olarak kaydeder; kök neden (upstream) ve etki (downstream)
 * sorgularını deterministik olarak yanıtlar. Hassas alanlar kayıt öncesinde otomatik redakte edilir.
 */
final class CausalLedger
{
    public const CATEGORIES = [
        'deploy',
        'config.change',
        'runtime.error',
        'metric.anomaly',
        'capability.dry_run',
        'capability.execute',
        'capability.rollback',
        'capability.auto_rolled_back',
        'oracle.check',
        'approval.decision',
        'remote.session',
        'autonomy.circuit_breaker',
    ];

    public const SEVERITIES = ['info', 'warning', 'error', 'critical'];

    private const SECRET_KEY_PATTERN = '/pass|secret|token|api_?key|private|authorization|cookie|otp|credential/i';

    /**
     * @param  array<string,mixed>  $payload
     * @param  array{trace_id?:?string,causal_parent_id?:?string,actor_type?:string,actor_id?:?string,device_id?:?string,ticket_jti?:?string,entity_type?:?string,entity_id?:?string,capability_id?:?string,status?:?string,advance_parent?:bool}  $meta
     * @return array<string,mixed>
     */
    public function record(
        string $category,
        string $summary,
        array $payload = [],
        string $severity = 'info',
        array $meta = [],
    ): array {
        $ctx = CausalContext::current();
        $eventId = 'evt_'.strtolower((string) Str::ulid());
        $traceId = (string) ($meta['trace_id'] ?? $ctx['trace_id']);
        $parentId = array_key_exists('causal_parent_id', $meta)
            ? $meta['causal_parent_id']
            : $ctx['causal_parent_id'];
        $severity = in_array($severity, self::SEVERITIES, true) ? $severity : 'info';
        $occurredAt = Clock::now();
        $redacted = self::redact($payload);

        $row = [
            'event_id' => $eventId,
            'trace_id' => mb_substr($traceId, 0, 64),
            'causal_parent_id' => $parentId !== null ? mb_substr((string) $parentId, 0, 40) : null,
            'occurred_at' => $occurredAt,
            'category' => mb_substr($category, 0, 60),
            'severity' => $severity,
            'actor_type' => mb_substr((string) ($meta['actor_type'] ?? $ctx['actor_type']), 0, 24),
            'actor_id' => isset($meta['actor_id']) ? mb_substr((string) $meta['actor_id'], 0, 80) : $ctx['actor_id'],
            'device_id' => isset($meta['device_id']) ? mb_substr((string) $meta['device_id'], 0, 80) : $ctx['device_id'],
            'ticket_jti' => isset($meta['ticket_jti']) ? mb_substr((string) $meta['ticket_jti'], 0, 80) : $ctx['ticket_jti'],
            'entity_type' => isset($meta['entity_type']) ? mb_substr((string) $meta['entity_type'], 0, 60) : null,
            'entity_id' => isset($meta['entity_id']) ? mb_substr((string) $meta['entity_id'], 0, 80) : null,
            'capability_id' => isset($meta['capability_id']) ? mb_substr((string) $meta['capability_id'], 0, 100) : null,
            'status' => isset($meta['status']) ? mb_substr((string) $meta['status'], 0, 32) : null,
            'summary' => mb_substr($summary, 0, 500),
            'payload' => $redacted === [] ? null : Text::json($redacted),
        ];

        DB::table('ai_causal_events')->insert($row);

        if (($meta['advance_parent'] ?? false) === true) {
            CausalContext::advanceParent($eventId);
        }

        return $this->present((object) $row);
    }

    /** @return array<string,mixed>|null */
    public function find(string $eventId): ?array
    {
        $row = DB::table('ai_causal_events')->where('event_id', $eventId)->first();

        return $row ? $this->present($row) : null;
    }

    /**
     * Kök neden izleme (Upstream): verilen olaydan `causal_parent_id` zincirini köke kadar döner.
     *
     * @return list<array<string,mixed>>
     */
    public function upstream(string $eventId, int $maxDepth = 25): array
    {
        $chain = [];
        $visited = [];
        $currentId = $eventId;
        $depth = 0;

        while ($currentId !== null && $currentId !== '' && $depth < $maxDepth) {
            if (isset($visited[$currentId])) {
                break; // döngü koruması
            }
            $visited[$currentId] = true;
            $event = $this->find($currentId);
            if ($event === null) {
                break;
            }
            $chain[] = $event;
            $currentId = $event['causal_parent_id'];
            $depth++;
        }

        return array_reverse($chain);
    }

    /**
     * Etki analizi (Downstream): verilen olaydan doğan tüm alt olayları BFS sırasıyla döner.
     *
     * @return list<array<string,mixed>>
     */
    public function downstream(string $eventId, int $maxDepth = 10, int $maxNodes = 200): array
    {
        $result = [];
        $visited = [$eventId => true];
        $frontier = [$eventId];
        $depth = 0;

        while ($frontier !== [] && $depth < $maxDepth && count($result) < $maxNodes) {
            $children = DB::table('ai_causal_events')
                ->whereIn('causal_parent_id', $frontier)
                ->orderBy('id')
                ->limit($maxNodes - count($result))
                ->get();

            $next = [];
            foreach ($children as $row) {
                $childId = (string) $row->event_id;
                if (isset($visited[$childId])) {
                    continue;
                }
                $visited[$childId] = true;
                $result[] = $this->present($row);
                $next[] = $childId;
            }
            $frontier = $next;
            $depth++;
        }

        return $result;
    }

    /**
     * Aynı `trace_id` altındaki tüm olayları zaman sırasıyla döner.
     *
     * @return list<array<string,mixed>>
     */
    public function trace(string $traceId, int $limit = 200): array
    {
        return DB::table('ai_causal_events')
            ->where('trace_id', $traceId)
            ->orderBy('id')
            ->limit(max(1, min(500, $limit)))
            ->get()
            ->map(fn ($row) => $this->present($row))
            ->all();
    }

    /**
     * Son olayları süzer (en yeniden eskiye).
     *
     * @param  array{category?:?string,severity?:?string,capability_id?:?string,trace_id?:?string,limit?:int}  $filters
     * @return list<array<string,mixed>>
     */
    public function recent(array $filters = []): array
    {
        $query = DB::table('ai_causal_events')->orderByDesc('id');
        if (! empty($filters['category'])) {
            $query->where('category', (string) $filters['category']);
        }
        if (! empty($filters['severity'])) {
            $query->where('severity', (string) $filters['severity']);
        }
        if (! empty($filters['capability_id'])) {
            $query->where('capability_id', (string) $filters['capability_id']);
        }
        if (! empty($filters['trace_id'])) {
            $query->where('trace_id', (string) $filters['trace_id']);
        }
        $limit = max(1, min(200, (int) ($filters['limit'] ?? 50)));

        return $query->limit($limit)->get()->map(fn ($row) => $this->present($row))->all();
    }

    /**
     * Hassas anahtarları yinelemeli olarak maskeler.
     *
     * @param  array<string|int,mixed>  $data
     * @return array<string|int,mixed>
     */
    public static function redact(array $data): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && preg_match(self::SECRET_KEY_PATTERN, $key)) {
                $out[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $out[$key] = self::redact($value);
            } else {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    /** @return array<string,mixed> */
    private function present(object $row): array
    {
        return [
            'event_id' => (string) $row->event_id,
            'trace_id' => (string) $row->trace_id,
            'causal_parent_id' => $row->causal_parent_id !== null ? (string) $row->causal_parent_id : null,
            'occurred_at' => Clock::atom((string) $row->occurred_at),
            'category' => (string) $row->category,
            'severity' => (string) $row->severity,
            'actor_type' => (string) $row->actor_type,
            'actor_id' => $row->actor_id !== null ? (string) $row->actor_id : null,
            'device_id' => $row->device_id !== null ? (string) $row->device_id : null,
            'ticket_jti' => $row->ticket_jti !== null ? (string) $row->ticket_jti : null,
            'entity_type' => $row->entity_type !== null ? (string) $row->entity_type : null,
            'entity_id' => $row->entity_id !== null ? (string) $row->entity_id : null,
            'capability_id' => $row->capability_id !== null ? (string) $row->capability_id : null,
            'status' => $row->status !== null ? (string) $row->status : null,
            'summary' => (string) $row->summary,
            'payload' => $row->payload !== null ? (json_decode((string) $row->payload, true) ?: []) : [],
        ];
    }
}
