<?php

namespace App\Core\AiNative\Capabilities;

use App\Core\AiNative\ActionContext;
use App\Core\AiNative\CapabilityDefinition;
use App\Core\AiNative\CapabilityHandler;
use App\Core\Content\PageCache;
use App\Core\Http\Field;
use App\Core\Http\Schema;
use Illuminate\Support\Facades\Cache;

/**
 * Pilot Yetenek 1 (Tier 1 — Otonom Güvenli): Sayfa ve uygulama önbelleğini temizler.
 */
final class CacheClearCapability implements CapabilityHandler
{
    public function definition(): CapabilityDefinition
    {
        return new CapabilityDefinition(
            id: 'system.cache.clear',
            domain: 'system',
            version: '1.0.0',
            title: 'Önbelleği Temizle',
            description: 'Ziyaretçi sayfa önbelleğini ve/veya uygulama önbelleğini güvenli biçimde temizler.',
            trustTier: 1,
            blastRadius: CapabilityDefinition::BLAST_LOW,
            reversible: true,
            supportsDryRun: true,
            idempotent: true,
            requiresBiometricStepUp: false,
            autoRollbackOnFail: true,
            inputSchema: self::schema()->json(),
            outputSchema: [
                'type' => 'object',
                'properties' => [
                    'target' => ['type' => 'string'],
                    'cleared_pages' => ['type' => 'integer'],
                    'application_cache_cleared' => ['type' => 'boolean'],
                ],
            ],
            preconditions: ['Depolama klasörü erişilebilir olmalı.'],
            invariants: ['Depolama alanı yazılabilir kalmalı.'],
            sideEffects: ['cache:pages', 'cache:application'],
            oracleIds: ['health.storage'],
            requiredScopes: ['actions:safe'],
        );
    }

    public static function schema(): Schema
    {
        return Schema::object([
            'target' => Field::enum(static fn () => ['all', 'pages', 'application'], 'Hedef all, pages ya da application olmalı.')
                ->optional()
                ->default('all')
                ->describe('Temizlenecek önbellek kapsamı.'),
        ]);
    }

    public function validateInput(array $input): array
    {
        return self::schema()->validate($input);
    }

    public function checkPreconditions(ActionContext $ctx, array $input): array
    {
        $dir = PageCache::dir();
        if ($dir !== '' && is_dir($dir) && ! is_writable($dir)) {
            return ['ok' => false, 'violations' => ['Sayfa önbelleği klasörü yazılabilir değil.']];
        }

        return ['ok' => true, 'violations' => []];
    }

    public function dryRun(ActionContext $ctx, array $input): array
    {
        $target = (string) ($input['target'] ?? 'all');
        $pageCount = PageCache::count();
        $diff = [];

        if (in_array($target, ['all', 'pages'], true)) {
            $diff[] = ['resource' => 'cache.pages', 'before' => $pageCount, 'after' => 0];
        }
        if (in_array($target, ['all', 'application'], true)) {
            $diff[] = ['resource' => 'cache.application', 'before' => 'warm', 'after' => 'empty'];
        }

        return [
            'diff' => $diff,
            'impact_summary' => sprintf('"%s" önbelleği temizlenecek (%d hazır sayfa dosyası).', $target, $pageCount),
            'affected_count' => $pageCount + (in_array($target, ['all', 'application'], true) ? 1 : 0),
            'warnings' => $pageCount > 500 ? ['İlk ziyaretçi isteklerinde kısa süreli ısınma gecikmesi olabilir.'] : [],
            'rollback_estimate' => 'Önbellek sonraki ziyaretçi isteklerinde kendiliğinden yeniden oluşur (telafi kaydı destekli).',
        ];
    }

    public function execute(ActionContext $ctx, array $input, array $plan): array
    {
        $target = (string) ($input['target'] ?? 'all');
        $beforePages = PageCache::count();
        $appCleared = false;

        if (in_array($target, ['all', 'pages'], true)) {
            PageCache::flush();
        }
        if (in_array($target, ['all', 'application'], true)) {
            Cache::flush();
            $appCleared = true;
        }

        return [
            'result' => [
                'target' => $target,
                'cleared_pages' => in_array($target, ['all', 'pages'], true) ? $beforePages : 0,
                'application_cache_cleared' => $appCleared,
            ],
            'rollback_payload' => [
                'target' => $target,
                'previous_page_count' => $beforePages,
            ],
        ];
    }

    public function rollback(ActionContext $ctx, array $rollbackPayload): array
    {
        $target = (string) ($rollbackPayload['target'] ?? 'all');

        return [
            'restored' => true,
            'summary' => sprintf('"%s" önbellek temizliği için telafi kaydı işlendi; sayfalar sonraki istekte yeniden önbelleklenecek.', $target),
            'details' => $rollbackPayload,
        ];
    }
}
