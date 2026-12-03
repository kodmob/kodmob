<?php

namespace App\Core\AiNative;

use Illuminate\Support\Str;

/**
 * İstek ve kuyruk işleri boyunca aktif nedensellik bağlamı (Katman 3: Context Propagation).
 *
 * Her istek/iş başında `reset()` veya `begin()` ile başlatılır; alt servisler ve ActionEngine
 * aktif `trace_id`, `causal_parent_id` ve aktör kimliğini buradan okuyup alt olaylara bağlar.
 */
final class CausalContext
{
    /** @var array{trace_id:string,causal_parent_id:?string,actor_type:string,actor_id:?string,device_id:?string,ticket_jti:?string,access_mode:string,scopes:list<string>,user_id:?int,step_up_verified:bool}|null */
    private static ?array $current = null;

    /**
     * @param  list<string>  $scopes
     */
    public static function begin(
        ?string $traceId = null,
        ?string $causalParentId = null,
        string $actorType = 'system',
        ?string $actorId = null,
        ?string $deviceId = null,
        ?string $ticketJti = null,
        string $accessMode = 'read_only',
        array $scopes = [],
        ?int $userId = null,
        bool $stepUpVerified = false,
    ): void {
        self::$current = [
            'trace_id' => self::cleanId($traceId) ?? 'trc_'.strtolower((string) Str::ulid()),
            'causal_parent_id' => self::cleanId($causalParentId),
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'device_id' => $deviceId,
            'ticket_jti' => $ticketJti,
            'access_mode' => $accessMode,
            'scopes' => $scopes,
            'user_id' => $userId,
            'step_up_verified' => $stepUpVerified,
        ];
    }

    public static function traceId(): string
    {
        if (self::$current === null) {
            self::begin();
        }

        return self::$current['trace_id'];
    }

    public static function parentId(): ?string
    {
        return self::$current['causal_parent_id'] ?? null;
    }

    /** Zincirdeki son yazılan olayı sonraki alt olayların ebeveyni yapar. */
    public static function advanceParent(string $eventId): void
    {
        if (self::$current === null) {
            self::begin();
        }
        self::$current['causal_parent_id'] = $eventId;
    }

    /**
     * @return array{trace_id:string,causal_parent_id:?string,actor_type:string,actor_id:?string,device_id:?string,ticket_jti:?string,access_mode:string,scopes:list<string>,user_id:?int,step_up_verified:bool}
     */
    public static function current(): array
    {
        if (self::$current === null) {
            self::begin();
        }

        return self::$current;
    }

    public static function toActionContext(): ActionContext
    {
        $c = self::current();

        return new ActionContext(
            actorType: $c['actor_type'],
            actorId: $c['actor_id'],
            deviceId: $c['device_id'],
            ticketJti: $c['ticket_jti'],
            traceId: $c['trace_id'],
            causalParentId: $c['causal_parent_id'],
            accessMode: $c['access_mode'],
            scopes: $c['scopes'],
            userId: $c['user_id'],
            stepUpVerified: $c['step_up_verified'],
        );
    }

    public static function reset(): void
    {
        self::$current = null;
    }

    private static function cleanId(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim($value);
        if ($trimmed === '' || ! preg_match('/^[a-zA-Z0-9._-]{3,64}$/', $trimmed)) {
            return null;
        }

        return $trimmed;
    }
}
