<?php

namespace App\Modules\Remote;

use App\Core\AiNative\AutonomyPolicyEngine;
use App\Core\AiNative\Capabilities\CacheClearCapability;
use App\Core\AiNative\Capabilities\MaintenanceToggleCapability;
use App\Core\AiNative\Capabilities\SettingUpdateCapability;
use App\Core\AiNative\CapabilityRegistry;
use App\Core\AiNative\OracleRegistry;
use App\Core\AiNative\Oracles\DatabaseHealthOracle;
use App\Core\AiNative\Oracles\MaintenanceInvariantOracle;
use App\Core\AiNative\Oracles\StorageHealthOracle;
use App\Core\Health\Health;
use App\Core\Hooks\ProvidesAiCapabilities;
use App\Core\Hooks\ProvidesEvents;
use App\Core\Hooks\ProvidesHealth;
use App\Core\Hooks\ProvidesOracles;
use App\Core\Module;
use Illuminate\Support\Facades\DB;

/**
 * AI-Native Çekirdek ve Kodmob Remote (KRP v1) modülü.
 *
 * Çekirdeğin pilot yeteneklerini ve doğrulama orakıllarını açılışta kaydeder;
 * KRP v1 olay başlıklarını ve Sistem Sağlığı özet kartını sağlar.
 */
final class RemoteModule extends Module implements ProvidesAiCapabilities, ProvidesEvents, ProvidesHealth, ProvidesOracles
{
    public function oracles(): array
    {
        return [
            new DatabaseHealthOracle,
            new StorageHealthOracle,
            new MaintenanceInvariantOracle,
        ];
    }

    public function aiCapabilities(): array
    {
        return [
            new CacheClearCapability,
            new MaintenanceToggleCapability,
            new SettingUpdateCapability,
        ];
    }

    public function events(): array
    {
        return [
            'remote.action_executed' => ['AI-Native aksiyon uygulandı', 'primary'],
            'remote.action_rolled_back' => ['AI-Native aksiyon geri alındı', 'warning'],
            'remote.approval_decided' => ['AI-Native onay kartı sonuçlandı', 'neutral'],
            'remote.circuit_breaker_reset' => ['AI-Native güvenlik sigortası sıfırlandı', 'warning'],
        ];
    }

    public function health(): array
    {
        $status = app(AutonomyPolicyEngine::class)->status();
        $pendingApprovals = 0;
        try {
            $pendingApprovals = (int) DB::table('ai_approval_requests')->where('status', 'pending')->count();
        } catch (\Throwable) {
            // İlk kurulum öncesi tablo henüz yoksa kart düşmez.
        }

        $flags = [];
        if ($status['safe_mode']) {
            $flags[] = Health::flag(
                'critical',
                'AI-Native güvenlik sigortası (Safe Mode / Tier 0) devrede: ardışık oracle hataları nedeniyle otonom aksiyonlar durduruldu.',
                'Nedensellik günlüğünü inceleyip POST /v1/remote/autonomy/reset ile sıfırlayın.'
            );
        } elseif ($pendingApprovals > 0) {
            $flags[] = Health::flag('info', "{$pendingApprovals} AI-Native aksiyon onay bekliyor.");
        }

        return [
            Health::section('ai_native', 'AI-Native & Remote', 'sparkles', [
                ['Yetenekler / Orakıllar', count(CapabilityRegistry::all()).' yetenek · '.count(OracleRegistry::all()).' oracle'],
                ['Otonomi tavanı', 'Tier '.$status['effective_max_tier'].($status['safe_mode'] ? ' (Safe Mode)' : '')],
                ['Bekleyen onay', (string) $pendingApprovals],
                ['Kodmob Remote (KRP v1)', config('kodmob.remote.enabled') ? 'Açık' : 'Kapalı (opt-in)'],
            ], $flags, ['order' => 85]),
        ];
    }
}
