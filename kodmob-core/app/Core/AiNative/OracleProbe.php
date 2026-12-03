<?php

namespace App\Core\AiNative;

/**
 * Katman 4: Makine-doğrulanabilir gerçeklik sondası (Verification Oracle Probe).
 *
 * Üç tür desteklenir: `health` (sağlık), `contract` (sözleşme) ve `invariant` (iş kuralı).
 */
interface OracleProbe
{
    public const KIND_HEALTH = 'health';

    public const KIND_CONTRACT = 'contract';

    public const KIND_INVARIANT = 'invariant';

    public const STATUS_PASSED = 'passed';

    public const STATUS_DEGRADED = 'degraded';

    public const STATUS_FAILED = 'failed';

    public function id(): string;

    public function kind(): string;

    public function title(): string;

    /**
     * @param  array<string,mixed>  $context
     * @return array{status:string,summary:string,metrics?:array<string,mixed>,violations?:list<string>}
     */
    public function check(array $context = []): array;
}
