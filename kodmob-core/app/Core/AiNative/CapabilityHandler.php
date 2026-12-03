<?php

namespace App\Core\AiNative;

/**
 * Katman 1: Her yeteneğin uyguladığı standart işleyici arayüzü (Handler Pattern).
 *
 * `checkPreconditions` -> `dryRun` -> `execute` -> `rollback` döngüsünü deterministik olarak uygular.
 */
interface CapabilityHandler
{
    public function definition(): CapabilityDefinition;

    /**
     * Girdiyi temizler ve doğrular; geçersizse ValidationException fırlatır.
     *
     * @param  array<string,mixed>  $input
     * @return array<string,mixed>
     */
    public function validateInput(array $input): array;

    /**
     * Çalışma öncesi iş kurallarını denetler.
     *
     * @param  array<string,mixed>  $input
     * @return array{ok:bool,violations:list<string>}
     */
    public function checkPreconditions(ActionContext $ctx, array $input): array;

    /**
     * Gerçek veriyi değiştirmeden işlemin etkisini ve farkını (diff) hesaplar.
     *
     * @param  array<string,mixed>  $input
     * @return array{diff:list<array<string,mixed>>,impact_summary:string,affected_count:int,warnings:list<string>,rollback_estimate:?string}
     */
    public function dryRun(ActionContext $ctx, array $input): array;

    /**
     * İşlemi uygular ve geri alma verisini (`rollback_payload`) döner.
     *
     * @param  array<string,mixed>  $input
     * @param  array<string,mixed>  $plan
     * @return array{result:array<string,mixed>,rollback_payload:?array<string,mixed>,diff?:list<array<string,mixed>>}
     */
    public function execute(ActionContext $ctx, array $input, array $plan): array;

    /**
     * Kaydedilen `rollback_payload` ile önceki duruma geri döner.
     *
     * @param  array<string,mixed>  $rollbackPayload
     * @return array{restored:bool,summary:string,details?:array<string,mixed>}
     */
    public function rollback(ActionContext $ctx, array $rollbackPayload): array;
}
