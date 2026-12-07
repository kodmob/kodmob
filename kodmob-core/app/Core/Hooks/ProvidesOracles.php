<?php

namespace App\Core\Hooks;

use App\Core\AiNative\OracleProbe;

/**
 * Makine-doğrulanabilir orakıllar (Core\AiNative\OracleRegistry): ön ve son doğrulama, otomatik geri alma döngüsüne
 * katılır.
 */
interface ProvidesOracles
{
    /**
     * @return list<OracleProbe>
     */
    public function oracles(): array;
}
