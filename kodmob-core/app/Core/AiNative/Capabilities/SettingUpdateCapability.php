<?php

namespace App\Core\AiNative\Capabilities;

use App\Core\AiNative\ActionContext;
use App\Core\AiNative\CapabilityDefinition;
use App\Core\AiNative\CapabilityHandler;
use App\Core\Content\PageCache;
use App\Core\Exceptions\ValidationException;
use App\Core\Http\Field;
use App\Core\Http\Schema;
use App\Core\Settings\SettingsRegistry;
use App\Core\Settings\SettingsService;
use Illuminate\Support\Facades\DB;

/**
 * Pilot Yetenek 3 (Tier 2 — Hazırla & Onaya Sun): Gizli olmayan tanımlı bir site/sistem ayarını
 * deterministik diff ve tam geri alma (rollback) desteğiyle günceller.
 */
final class SettingUpdateCapability implements CapabilityHandler
{
    public function definition(): CapabilityDefinition
    {
        return new CapabilityDefinition(
            id: 'system.setting.update',
            domain: 'system',
            version: '1.0.0',
            title: 'Sistem Ayarını Güncelle',
            description: 'Tanımlı (gizli olmayan) bir Kodmob ayarını önceki değerini yedekleyerek günceller.',
            trustTier: 2,
            blastRadius: CapabilityDefinition::BLAST_MEDIUM,
            reversible: true,
            supportsDryRun: true,
            idempotent: true,
            requiresBiometricStepUp: false,
            autoRollbackOnFail: true,
            inputSchema: [
                'type' => 'object',
                'required' => ['key', 'value'],
                'properties' => [
                    'key' => ['type' => 'string', 'description' => 'Ayar anahtarı (ör. site.name)'],
                    'value' => ['description' => 'Yeni ayar değeri (tanımlı türe uygun)'],
                ],
            ],
            outputSchema: [
                'type' => 'object',
                'properties' => [
                    'key' => ['type' => 'string'],
                    'before' => [],
                    'after' => [],
                ],
            ],
            preconditions: ['Ayar SettingsRegistry içinde tanımlı olmalı ve secret biçiminde olmamalı.'],
            invariants: ['Ayar tablosu erişilebilir ve değer şemaya uygun olmalı.'],
            sideEffects: ['db:settings', 'cache:pages'],
            oracleIds: ['health.database'],
            requiredScopes: ['actions:write'],
        );
    }

    public function validateInput(array $input): array
    {
        $schema = Schema::object([
            'key' => Field::string('Geçerli bir ayar anahtarı yazın.')->pattern('/^[a-z0-9_]+(\.[a-z0-9_]+)+$/'),
        ]);
        $clean = $schema->validate($input);
        if (! array_key_exists('value', $input)) {
            throw ValidationException::field('value', 'Yeni ayar değeri gerekli.');
        }

        return [
            'key' => (string) $clean['key'],
            'value' => $input['value'],
        ];
    }

    public function checkPreconditions(ActionContext $ctx, array $input): array
    {
        $key = (string) $input['key'];
        $def = SettingsRegistry::get($key);
        if ($def === null) {
            return ['ok' => false, 'violations' => ["Tanımsız ayar anahtarı: {$key}"]];
        }
        if ($def->format === 'secret') {
            return ['ok' => false, 'violations' => ['Gizli (secret) ayarlar AI-Native ayar güncelleme yeteneğiyle değiştirilemez.']];
        }

        try {
            $def->cast($input['value']);
        } catch (\Throwable $e) {
            return ['ok' => false, 'violations' => [$e->getMessage()]];
        }

        return ['ok' => true, 'violations' => []];
    }

    public function dryRun(ActionContext $ctx, array $input): array
    {
        $key = (string) $input['key'];
        $def = SettingsRegistry::get($key);
        if ($def === null) {
            return [
                'diff' => [],
                'impact_summary' => 'Tanımsız ayar anahtarı.',
                'affected_count' => 0,
                'warnings' => ['Ayar bulunamadığı için değişiklik hesaplanamadı.'],
                'rollback_estimate' => null,
            ];
        }

        $before = SettingsService::instance()->get($key);
        $after = $def->cast($input['value']);
        $changed = $before !== $after;

        return [
            'diff' => [
                ['resource' => 'settings.'.$key, 'before' => $before, 'after' => $after],
            ],
            'impact_summary' => $changed
                ? sprintf('"%s" (%s) ayarı güncellenecek ve sayfa önbelleği temizlenecek.', $def->label, $key)
                : sprintf('"%s" (%s) ayarı zaten aynı değerde.', $def->label, $key),
            'affected_count' => $changed ? 1 : 0,
            'warnings' => $def->scope === 'system' ? ['Bu ayar sistem kapsamındadır ve sitenin genel davranışını etkiler.'] : [],
            'rollback_estimate' => 'Önceki ayar değeri (veya varsayılan durum) tek adımda geri yüklenebilir.',
        ];
    }

    public function execute(ActionContext $ctx, array $input, array $plan): array
    {
        $key = (string) $input['key'];
        $service = SettingsService::instance();
        $before = $service->get($key);
        $hadRow = DB::table('settings')
            ->where('setting_key', $key)
            ->where('scope', SettingsService::GLOBAL_SCOPE)
            ->exists();

        $after = $service->set($key, $input['value']);
        PageCache::flush();

        return [
            'result' => ['key' => $key, 'before' => $before, 'after' => $after],
            'rollback_payload' => [
                'key' => $key,
                'had_row' => $hadRow,
                'previous_value' => $before,
            ],
        ];
    }

    public function rollback(ActionContext $ctx, array $rollbackPayload): array
    {
        $key = (string) ($rollbackPayload['key'] ?? '');
        $service = SettingsService::instance();
        if (! empty($rollbackPayload['had_row'])) {
            $service->set($key, $rollbackPayload['previous_value'] ?? '');
        } else {
            $service->reset($key);
        }
        PageCache::flush();

        return [
            'restored' => true,
            'summary' => sprintf('"%s" ayarı önceki değerine geri döndürüldü.', $key),
            'details' => ['key' => $key, 'current' => $service->get($key)],
        ];
    }
}
