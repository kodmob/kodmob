<?php

namespace App\Core\AiNative;

/**
 * Bir aksiyonun çalıştırılma bağlamı: kim (insan / yapay zekâ), hangi cihaz/bilet,
 * hangi erişim kipi (read_only / write) ve biyometrik Step-Up doğrulama durumu.
 */
final class ActionContext
{
    public const ACTOR_SYSTEM = 'system';

    public const ACTOR_HUMAN = 'human';

    public const ACTOR_AI_ASSISTED = 'ai_assisted';

    public const ACTOR_AI_AUTONOMOUS = 'ai_autonomous';

    /**
     * @param  list<string>  $scopes
     */
    public function __construct(
        public readonly string $actorType = self::ACTOR_HUMAN,
        public readonly ?string $actorId = null,
        public readonly ?string $deviceId = null,
        public readonly ?string $ticketJti = null,
        public readonly ?string $traceId = null,
        public readonly ?string $causalParentId = null,
        public readonly string $accessMode = 'write',
        public readonly array $scopes = [],
        public readonly ?int $userId = null,
        public readonly bool $stepUpVerified = false,
        public readonly ?string $stepUpProof = null,
    ) {}

    public function isAi(): bool
    {
        return in_array($this->actorType, [self::ACTOR_AI_ASSISTED, self::ACTOR_AI_AUTONOMOUS], true);
    }

    public function isHuman(): bool
    {
        return $this->actorType === self::ACTOR_HUMAN;
    }

    public function hasScope(string $scope): bool
    {
        if ($this->scopes === [] || in_array('*', $this->scopes, true)) {
            return true;
        }

        return in_array($scope, $this->scopes, true);
    }
}
