<?php

namespace App\Core\AiNative;

/**
 * Katman 1: Makine-okunabilir yetenek sözleşmesi (Semantic Capability Definition).
 *
 * Tek kaynaktan Kodmob Remote manifest'ini, REST API'yi ve ileride MCP araç tanımlarını besler.
 */
final class CapabilityDefinition
{
    public const BLAST_LOW = 'low';

    public const BLAST_MEDIUM = 'medium';

    public const BLAST_HIGH = 'high';

    public const BLAST_CRITICAL = 'critical';

    /**
     * @param  array<string,mixed>  $inputSchema
     * @param  array<string,mixed>  $outputSchema
     * @param  list<string>  $preconditions
     * @param  list<string>  $invariants
     * @param  list<string>  $sideEffects
     * @param  list<string>  $oracleIds
     * @param  list<string>  $requiredScopes
     */
    public function __construct(
        public readonly string $id,
        public readonly string $domain,
        public readonly string $version,
        public readonly string $title,
        public readonly string $description,
        public readonly int $trustTier,
        public readonly string $blastRadius = self::BLAST_LOW,
        public readonly bool $reversible = true,
        public readonly bool $supportsDryRun = true,
        public readonly bool $idempotent = false,
        public readonly bool $requiresBiometricStepUp = false,
        public readonly bool $autoRollbackOnFail = true,
        public readonly array $inputSchema = ['type' => 'object', 'properties' => []],
        public readonly array $outputSchema = ['type' => 'object', 'properties' => []],
        public readonly array $preconditions = [],
        public readonly array $invariants = [],
        public readonly array $sideEffects = [],
        public readonly array $oracleIds = [],
        public readonly array $requiredScopes = ['actions:safe'],
    ) {
        if (! preg_match('/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$/', $id)) {
            throw new \InvalidArgumentException("Geçersiz yetenek kimliği: {$id}");
        }
        if ($trustTier < 0 || $trustTier > 3) {
            throw new \InvalidArgumentException("Güven seviyesi (trust_tier) 0 ile 3 arasında olmalı: {$trustTier}");
        }
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'domain' => $this->domain,
            'version' => $this->version,
            'title' => $this->title,
            'description' => $this->description,
            'trust_tier' => $this->trustTier,
            'blast_radius' => $this->blastRadius,
            'reversible' => $this->reversible,
            'supports_dry_run' => $this->supportsDryRun,
            'idempotent' => $this->idempotent,
            'requires_biometric_step_up' => $this->requiresBiometricStepUp,
            'auto_rollback_on_fail' => $this->autoRollbackOnFail,
            'input_schema' => $this->inputSchema,
            'output_schema' => $this->outputSchema,
            'preconditions' => $this->preconditions,
            'invariants' => $this->invariants,
            'side_effects' => $this->sideEffects,
            'oracle_ids' => $this->oracleIds,
            'required_scopes' => $this->requiredScopes,
        ];
    }
}
