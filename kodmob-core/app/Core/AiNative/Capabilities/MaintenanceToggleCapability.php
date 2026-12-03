<?php

namespace App\Core\AiNative\Capabilities;

use App\Core\AiNative\ActionContext;
use App\Core\AiNative\CapabilityDefinition;
use App\Core\AiNative\CapabilityHandler;
use App\Core\AiNative\Oracles\MaintenanceInvariantOracle;
use App\Core\Content\PageCache;
use App\Core\Exceptions\ValidationException;
use App\Core\Http\Field;
use App\Core\Http\Schema;
use App\Core\Support\Clock;
use App\Core\Support\Options;

/**
 * Pilot Yetenek 2 (Tier 2 — Hazırla & Onaya Sun + Biyometrik Step-Up): Bakım modunu değiştirir.
 */
final class MaintenanceToggleCapability implements CapabilityHandler
{
    public function definition(): CapabilityDefinition
    {
        return new CapabilityDefinition(
            id: 'system.maintenance.toggle',
            domain: 'system',
            version: '1.0.0',
            title: 'Bakım Modunu Değiştir',
            description: 'Siteyi kontrollü biçimde bakım moduna alır veya bakım modundan çıkarır.',
            trustTier: 2,
            blastRadius: CapabilityDefinition::BLAST_HIGH,
            reversible: true,
            supportsDryRun: true,
            idempotent: true,
            requiresBiometricStepUp: true,
            autoRollbackOnFail: true,
            inputSchema: self::schema()->json(),
            outputSchema: [
                'type' => 'object',
                'properties' => [
                    'enabled' => ['type' => 'boolean'],
                    'message' => ['type' => 'string'],
                ],
            ],
            preconditions: ['Veritabanı seçenek tablosu yazılabilir olmalı.'],
            invariants: ['Bakım modu bayrağı hedef durumla tutarlı olmalı.'],
            sideEffects: ['options:site_maintenance', 'cache:pages'],
            oracleIds: ['invariant.maintenance', 'health.database'],
            requiredScopes: ['actions:write'],
        );
    }

    public static function schema(): Schema
    {
        return Schema::object([
            'enabled' => Field::boolean()->describe('Bakım modu açık mı?'),
            'message' => Field::string('Bakım mesajı en fazla 240 karakter olabilir.')->optional()->cut(240)->default(''),
        ]);
    }

    public function validateInput(array $input): array
    {
        if (! array_key_exists('enabled', $input)) {
            throw ValidationException::field('enabled', 'Bakım modu durumu (enabled) gerekli.');
        }

        return self::schema()->validate($input);
    }

    public function checkPreconditions(ActionContext $ctx, array $input): array
    {
        return ['ok' => true, 'violations' => []];
    }

    public function dryRun(ActionContext $ctx, array $input): array
    {
        $current = $this->current();
        $nextEnabled = (bool) $input['enabled'];
        $nextMessage = (string) ($input['message'] ?? '');

        $diff = [
            ['resource' => 'config.maintenance_mode', 'before' => $current['enabled'], 'after' => $nextEnabled],
        ];
        if ($current['message'] !== $nextMessage) {
            $diff[] = ['resource' => 'config.maintenance_message', 'before' => $current['message'], 'after' => $nextMessage];
        }

        $warnings = [];
        if ($nextEnabled && ! $current['enabled']) {
            $warnings[] = 'Bakım modu açıldığında ziyaretçiler bakım mesajını görecektir.';
        }

        return [
            'diff' => $diff,
            'impact_summary' => $nextEnabled
                ? 'Site bakım moduna alınacak ve sayfa önbelleği yenilenecek.'
                : 'Site bakım modundan çıkarılacak ve normal yayına dönecek.',
            'affected_count' => count($diff),
            'warnings' => $warnings,
            'rollback_estimate' => 'Önceki bakım modu durumu tek adımda geri yüklenebilir.',
        ];
    }

    public function execute(ActionContext $ctx, array $input, array $plan): array
    {
        $previous = Options::get(MaintenanceInvariantOracle::OPTION_KEY);
        $next = [
            'enabled' => (bool) $input['enabled'],
            'message' => (string) ($input['message'] ?? ''),
            'updated_at' => Clock::atom(Clock::now()),
        ];

        Options::set(MaintenanceInvariantOracle::OPTION_KEY, $next);
        PageCache::flush();

        return [
            'result' => $next,
            'rollback_payload' => [
                'existed' => $previous !== null,
                'previous' => is_array($previous) ? $previous : null,
            ],
        ];
    }

    public function rollback(ActionContext $ctx, array $rollbackPayload): array
    {
        if (! empty($rollbackPayload['existed']) && is_array($rollbackPayload['previous'] ?? null)) {
            Options::set(MaintenanceInvariantOracle::OPTION_KEY, $rollbackPayload['previous']);
        } else {
            Options::forget(MaintenanceInvariantOracle::OPTION_KEY);
        }
        PageCache::flush();

        return [
            'restored' => true,
            'summary' => 'Bakım modu önceki durumuna geri döndürüldü.',
            'details' => ['current' => $this->current()],
        ];
    }

    /** @return array{enabled:bool,message:string} */
    private function current(): array
    {
        $raw = Options::get(MaintenanceInvariantOracle::OPTION_KEY, []);
        $data = is_array($raw) ? $raw : [];

        return [
            'enabled' => (bool) ($data['enabled'] ?? false),
            'message' => (string) ($data['message'] ?? ''),
        ];
    }
}
