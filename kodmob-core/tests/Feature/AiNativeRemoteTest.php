<?php

namespace Tests\Feature;

use App\Core\AiNative\ActionContext;
use App\Core\AiNative\CapabilityDefinition;
use App\Core\AiNative\CapabilityHandler;
use App\Core\AiNative\CapabilityRegistry;
use App\Core\AiNative\CausalLedger;
use App\Core\AiNative\OracleProbe;
use App\Core\AiNative\OracleRegistry;
use App\Core\AiNative\Oracles\MaintenanceInvariantOracle;
use App\Core\Contracts\Contracts;
use App\Core\Settings\SettingsService;
use App\Core\Support\Options;
use App\Modules\Auth\Models\User;
use App\Modules\Jarvis\Skills\SkillRegistry;
use App\Modules\Remote\McpServer;
use App\Modules\Remote\RemoteTicketVerifier;
use Tests\TestCase;

/**
 * 5 Katmanlı AI-Native Çekirdek ve Kodmob Remote Protocol (KRP v1) uçtan uca testleri:
 * - Katman 1: Capability Registry & Manifest
 * - Katman 2: Dry-Run, TOCTOU plan_hash kilidi, Execute, Rollback
 * - Katman 3: Causal Event Ledger (DAG upstream/downstream/trace + redaksiyon)
 * - Katman 4: Verification Oracle (Pre/Post doğrulama + Auto-Rollback)
 * - Katman 5: Graduated Autonomy (Tier 0–3, Onay Kartı, Step-Up, Rate Limit, Circuit Breaker, Kill Switch)
 * - KRP v1: Ed25519 JWKS Handshake + jti replay koruması + opt-in kapanma
 */
class AiNativeRemoteTest extends TestCase
{
    public function test_manifest_and_pulse_require_developer_and_propagate_trace_id(): void
    {
        $this->getJson('/v1/remote/manifest')->assertUnauthorized();
        $this->getJson('/v1/remote/manifest', $this->customerAdmin())->assertForbidden();
        $this->getJson('/v1/remote/pulse', $this->customerAdmin())->assertForbidden();

        $dev = $this->admin();
        $manifest = $this->getJson('/v1/remote/manifest', $dev + ['X-Kodmob-Trace-Id' => 'trc_test_manifest_01'])
            ->assertOk()
            ->assertHeader('X-Kodmob-Trace-Id', 'trc_test_manifest_01')
            ->json();

        $this->assertSame('1.0', $manifest['protocol_version']);
        $capIds = array_column($manifest['capabilities'], 'id');
        $this->assertContains('system.cache.clear', $capIds);
        $this->assertContains('system.maintenance.toggle', $capIds);
        $this->assertContains('system.setting.update', $capIds);

        $oracleIds = array_column($manifest['oracles'], 'id');
        $this->assertContains('health.database', $oracleIds);
        $this->assertContains('health.storage', $oracleIds);
        $this->assertContains('invariant.maintenance', $oracleIds);

        $pulse = $this->getJson('/v1/remote/pulse', $dev)->assertOk()->json();
        $this->assertSame('ok', $pulse['status']);
        $this->assertSame('ok', $pulse['health']['db']);
        $this->assertFalse($pulse['autonomy']['safe_mode']);
    }

    public function test_tier1_autonomous_cache_clear_and_hourly_rate_limit(): void
    {
        $dev = $this->admin();
        config(['kodmob.ai_native.hourly_autonomous_limit' => 2]);

        $dry = $this->postJson('/v1/remote/actions/system.cache.clear/dry-run', ['target' => 'pages'], $dev)
            ->assertOk()
            ->json();
        $this->assertTrue($dry['valid']);
        $this->assertSame(1, $dry['trust_tier']);
        $this->assertNotEmpty($dry['plan_hash']);

        $exec1 = $this->postJson('/v1/remote/actions/system.cache.clear/execute', [
            'simulation_id' => $dry['simulation_id'],
            'actor_type' => ActionContext::ACTOR_AI_AUTONOMOUS,
        ], $dev)->assertOk()->json();
        $this->assertSame('executed', $exec1['status']);
        $this->assertSame('passed', $exec1['post_oracle']['status']);
        $this->assertNotEmpty($exec1['rollback_token']);

        // İkinci otonom çalışma (kota 2) başarılı.
        $this->postJson('/v1/remote/actions/system.cache.clear/execute', [
            'actor_type' => ActionContext::ACTOR_AI_AUTONOMOUS,
            'input' => ['target' => 'application'],
        ], $dev)->assertOk()->assertJsonPath('status', 'executed');

        // Üçüncü otonom çalışma saatlik hız sınırına takılır.
        $this->postJson('/v1/remote/actions/system.cache.clear/execute', [
            'actor_type' => ActionContext::ACTOR_AI_AUTONOMOUS,
            'input' => ['target' => 'all'],
        ], $dev)->assertForbidden()->assertJsonPath('code', 'km_ai_rate_limit');
    }

    public function test_tier2_maintenance_toggle_approval_step_up_execute_and_rollback(): void
    {
        $dev = $this->admin();

        // 1) Dry-run
        $dry = $this->postJson('/v1/remote/actions/system.maintenance.toggle/dry-run', [
            'enabled' => true,
            'message' => 'Planlı bakım yapılıyor.',
        ], $dev)->assertOk()->json();
        $this->assertTrue($dry['valid']);
        $this->assertTrue($dry['requires_step_up']);
        $this->assertSame(false, $dry['diff'][0]['before']);
        $this->assertSame(true, $dry['diff'][0]['after']);

        // 2) AI aktörü onaysız çalıştırmak istediğinde 202 approval_required ve onay kartı döner.
        $pending = $this->postJson('/v1/remote/actions/system.maintenance.toggle/execute', [
            'simulation_id' => $dry['simulation_id'],
            'actor_type' => ActionContext::ACTOR_AI_ASSISTED,
            'reason' => 'Ödeme bakımı için geçici duraklatma.',
        ], $dev)->assertStatus(202)->json();
        $this->assertSame('approval_required', $pending['status']);
        $approvalId = $pending['approval']['approval_id'];
        $this->assertTrue($pending['approval']['requires_step_up']);

        // Onay listesinde görünür.
        $list = $this->getJson('/v1/remote/approvals?status=pending', $dev)->assertOk()->json('items');
        $this->assertSame($approvalId, $list[0]['approval_id']);

        // 3) Step-Up kanıtı olmadan onay reddedilir.
        $this->postJson("/v1/remote/approvals/{$approvalId}/approve", ['note' => 'Onay'], $dev)
            ->assertForbidden()
            ->assertJsonPath('code', 'km_ai_step_up_required');

        // 4) Step-Up kanıtıyla insan onayı verilir.
        $this->postJson("/v1/remote/approvals/{$approvalId}/approve", [
            'note' => 'Biyometrik onay verildi.',
            'step_up_proof' => 'bio_signed_proof_9941',
        ], $dev)->assertOk()->assertJsonPath('status', 'approved')->assertJsonPath('step_up_verified', true);

        // 5) Onay kartıyla çalıştırılır -> bakım modu açılır ve oracle geçer.
        $exec = $this->postJson('/v1/remote/actions/system.maintenance.toggle/execute', [
            'simulation_id' => $dry['simulation_id'],
            'approval_id' => $approvalId,
            'actor_type' => ActionContext::ACTOR_AI_ASSISTED,
        ], $dev)->assertOk()->json();
        $this->assertSame('executed', $exec['status']);
        $this->assertSame('passed', $exec['post_oracle']['status']);
        $this->assertTrue((bool) Options::get(MaintenanceInvariantOracle::OPTION_KEY)['enabled']);

        // 6) Zaman Makinesi: rollback ile önceki duruma (kapalı) atomik geri dönüş.
        $rollback = $this->postJson("/v1/remote/actions/executions/{$exec['execution_id']}/rollback", [
            'rollback_token' => $exec['rollback_token'],
            'reason' => 'Bakım tamamlandı.',
        ], $dev)->assertOk()->json();
        $this->assertSame('rolled_back', $rollback['status']);
        $this->assertTrue($rollback['restored']);
        $this->assertNull(Options::get(MaintenanceInvariantOracle::OPTION_KEY));
    }

    public function test_toctou_plan_hash_blocks_drifted_setting_update_and_supports_rollback(): void
    {
        $dev = $this->admin();
        SettingsService::instance()->set('site.name', 'İlk Site');

        // Dry-run alınır.
        $dry = $this->postJson('/v1/remote/actions/system.setting.update/dry-run', [
            'key' => 'site.name',
            'value' => 'Yeni Site',
        ], $dev)->assertOk()->json();
        $this->assertTrue($dry['valid']);

        // Arada ayar dışarıdan değiştirilir -> TOCTOU plan_hash uyuşmazlığı 409 döner.
        SettingsService::instance()->set('site.name', 'Araya Giren Ad');
        $this->postJson('/v1/remote/actions/system.setting.update/execute', [
            'simulation_id' => $dry['simulation_id'],
            'actor_type' => ActionContext::ACTOR_HUMAN,
        ], $dev)->assertStatus(409)->assertJsonPath('code', 'km_ai_plan_hash_mismatch');

        // Yeni dry-run -> execute -> rollback
        $dry2 = $this->postJson('/v1/remote/actions/system.setting.update/dry-run', [
            'key' => 'site.name',
            'value' => 'Yeni Site',
        ], $dev)->assertOk()->json();
        $exec = $this->postJson('/v1/remote/actions/system.setting.update/execute', [
            'simulation_id' => $dry2['simulation_id'],
            'actor_type' => ActionContext::ACTOR_HUMAN,
        ], $dev)->assertOk()->json();
        $this->assertSame('Yeni Site', SettingsService::instance()->string('site.name'));

        $this->postJson("/v1/remote/actions/executions/{$exec['execution_id']}/rollback", [
            'rollback_token' => $exec['rollback_token'],
        ], $dev)->assertOk()->assertJsonPath('status', 'rolled_back');
        $this->assertSame('Araya Giren Ad', SettingsService::instance()->string('site.name'));
    }

    public function test_oracle_failure_triggers_auto_rollback_and_circuit_breaker_safe_mode(): void
    {
        $dev = $this->admin();
        config(['kodmob.ai_native.circuit_breaker_threshold' => 2]);

        // Test orakılı (post-check'te kasıtlı başarısız olur) + test yeteneği kaydedilir.
        OracleRegistry::register(new class implements OracleProbe
        {
            public function id(): string
            {
                return 'test.always_fail_post';
            }

            public function kind(): string
            {
                return self::KIND_INVARIANT;
            }

            public function title(): string
            {
                return 'Test başarısız post orakılı';
            }

            public function check(array $context = []): array
            {
                if (($context['phase'] ?? 'post') === 'pre') {
                    return ['status' => self::STATUS_PASSED, 'summary' => 'Baseline iyi'];
                }

                return ['status' => self::STATUS_FAILED, 'summary' => 'Hedef kural bozuldu', 'violations' => ['Invariant ihlali']];
            }
        });

        CapabilityRegistry::register(new class implements CapabilityHandler
        {
            public function definition(): CapabilityDefinition
            {
                return new CapabilityDefinition(
                    id: 'test.faulty.mutation',
                    domain: 'test',
                    version: '1.0.0',
                    title: 'Test Mutasyonu',
                    description: 'Oracle başarısızlığında otomatik geri alınır.',
                    trustTier: 1,
                    blastRadius: CapabilityDefinition::BLAST_LOW,
                    reversible: true,
                    supportsDryRun: true,
                    autoRollbackOnFail: true,
                    oracleIds: ['test.always_fail_post'],
                );
            }

            public function validateInput(array $input): array
            {
                return ['flag' => (string) ($input['flag'] ?? 'on')];
            }

            public function checkPreconditions(ActionContext $ctx, array $input): array
            {
                return ['ok' => true, 'violations' => []];
            }

            public function dryRun(ActionContext $ctx, array $input): array
            {
                return [
                    'diff' => [['resource' => 'option.test_faulty', 'before' => Options::get('test_faulty', 'clean'), 'after' => $input['flag']]],
                    'impact_summary' => 'Test seçeneği değişecek.',
                    'affected_count' => 1,
                    'warnings' => [],
                    'rollback_estimate' => 'Anında geri alınır.',
                ];
            }

            public function execute(ActionContext $ctx, array $input, array $plan): array
            {
                $prev = Options::get('test_faulty', 'clean');
                Options::set('test_faulty', $input['flag']);

                return ['result' => ['flag' => $input['flag']], 'rollback_payload' => ['previous' => $prev]];
            }

            public function rollback(ActionContext $ctx, array $rollbackPayload): array
            {
                Options::set('test_faulty', $rollbackPayload['previous'] ?? 'clean');

                return ['restored' => true, 'summary' => 'Test seçeneği geri yüklendi.'];
            }
        });

        Options::set('test_faulty', 'clean');

        // 1. başarısız post-check -> otomatik geri alım (state 'clean' kalır).
        $first = $this->postJson('/v1/remote/actions/test.faulty.mutation/execute', [
            'actor_type' => ActionContext::ACTOR_AI_AUTONOMOUS,
            'input' => ['flag' => 'corrupted'],
        ], $dev)->assertOk()->json();
        $this->assertSame('auto_rolled_back', $first['status']);
        $this->assertSame('clean', Options::get('test_faulty'));
        $this->assertFalse($first['circuit_breaker']['safe_mode']);
        $this->assertSame(1, $first['circuit_breaker']['consecutive_failures']);

        // 2. ardışık başarısızlık -> otomatik geri alım + Circuit Breaker Safe Mode (Tier 0) tetiklenir!
        $second = $this->postJson('/v1/remote/actions/test.faulty.mutation/execute', [
            'actor_type' => ActionContext::ACTOR_AI_AUTONOMOUS,
            'input' => ['flag' => 'corrupted2'],
        ], $dev)->assertOk()->json();
        $this->assertSame('auto_rolled_back', $second['status']);
        $this->assertSame('clean', Options::get('test_faulty'));
        $this->assertTrue($second['circuit_breaker']['safe_mode']);
        $this->assertTrue($second['circuit_breaker']['just_tripped']);

        // Safe Mode devredeyken AI Tier 1 aksiyonu engellenir.
        $this->postJson('/v1/remote/actions/system.cache.clear/execute', [
            'actor_type' => ActionContext::ACTOR_AI_AUTONOMOUS,
        ], $dev)->assertForbidden()->assertJsonPath('code', 'km_ai_safe_mode');

        // Pulse durumu critical ve Safe Mode uyarısı gösterir.
        $pulse = $this->getJson('/v1/remote/pulse', $dev)->assertOk()->json();
        $this->assertSame('critical', $pulse['status']);
        $this->assertTrue($pulse['autonomy']['safe_mode']);
        $this->assertContains('AI_SAFE_MODE_ACTIVE', array_column($pulse['highlights'], 'code'));

        // İnsan Safe Mode sigortasını sıfırlar.
        $this->postJson('/v1/remote/autonomy/reset', ['note' => 'Kök neden giderildi.'], $dev)
            ->assertOk()
            ->assertJsonPath('safe_mode', false);

        // AI Kill Switch testi (`AI_AUTONOMY_MAX_TIER=0`).
        config(['kodmob.ai_native.autonomy_max_tier' => 0]);
        $this->postJson('/v1/remote/actions/system.cache.clear/execute', [
            'actor_type' => ActionContext::ACTOR_AI_AUTONOMOUS,
        ], $dev)->assertForbidden()->assertJsonPath('code', 'km_ai_kill_switch');
    }

    public function test_causal_event_ledger_graph_and_secret_redaction(): void
    {
        $dev = $this->admin();
        $ledger = app(CausalLedger::class);

        $root = $ledger->record('deploy', 'Sürüm 4.6.0 yayınlandı', ['release' => '4.6.0', 'api_secret' => 'super-gizli'], 'info', ['trace_id' => 'trc_chain_42']);
        $mid = $ledger->record('config.change', 'Cache TTL değişti', ['ttl' => 120], 'info', ['trace_id' => 'trc_chain_42', 'causal_parent_id' => $root['event_id']]);
        $leaf = $ledger->record('runtime.error', 'Ödeme zaman aşımı', ['password' => 'gizli123'], 'error', ['trace_id' => 'trc_chain_42', 'causal_parent_id' => $mid['event_id']]);

        // Hassas alanlar otomatik maskelenir.
        $this->assertSame('[REDACTED]', $root['payload']['api_secret']);
        $this->assertSame('[REDACTED]', $leaf['payload']['password']);

        // Upstream (kök neden) ve downstream (etki analizi) graf sorgusu.
        $graph = $this->getJson("/v1/remote/events/{$leaf['event_id']}/graph", $dev)->assertOk()->json();
        $this->assertSame([$root['event_id'], $mid['event_id'], $leaf['event_id']], array_column($graph['upstream'], 'event_id'));
        $this->assertSame([], $graph['downstream']);

        $rootGraph = $this->getJson("/v1/remote/events/{$root['event_id']}/graph", $dev)->assertOk()->json();
        $this->assertSame([$mid['event_id'], $leaf['event_id']], array_column($rootGraph['downstream'], 'event_id'));
    }

    public function test_krp_v1_asymmetric_handshake_replay_protection_and_opt_in(): void
    {
        $this->admin('gelistirici');
        $key = openssl_pkey_get_private((string) file_get_contents(base_path('tests/fixtures/keys/p256-test.p8')));
        $this->assertInstanceOf(\OpenSSLAsymmetricKey::class, $key);

        $jwks = json_encode([
            'keys' => [RemoteTicketVerifier::ecPublicKeyToJwk($key, 'hub-key-1')],
        ], JSON_THROW_ON_ERROR);

        $claims = [
            'iss' => 'https://hub.kodmob.remote',
            'sub' => 'usr_master_01',
            'aud' => 'prj_test_site',
            'jti' => 'tkt_unique_handshake_001',
            'iat' => time(),
            'exp' => time() + 45,
            'role' => 'master_admin',
            'access_mode' => 'read_only',
            'actor_type' => 'human',
            'device_id' => 'dev_android_01',
            'revocation_epoch' => 2,
            'scopes' => ['panel:access', 'pulse:read'],
        ];
        $ticket = RemoteTicketVerifier::signEs256($claims, $key, 'hub-key-1');

        // Varsayılan kapalı (opt-in): 404.
        $this->postJson('/v1/remote/handshake', ['ticket' => $ticket])->assertNotFound();

        config([
            'kodmob.remote.enabled' => true,
            'kodmob.remote.project_id' => 'prj_test_site',
            'kodmob.remote.hub_issuer' => 'https://hub.kodmob.remote',
            'kodmob.remote.hub_public_keys' => $jwks,
            'kodmob.remote.revocation_epoch' => 2,
        ]);

        // İlk kullanım: geçerli JWT oturumu + Remote UI geçiş adresi + CausalLedger kaydı.
        $res = $this->postJson('/v1/remote/handshake', [
            'ticket' => $ticket,
            'redirect_path' => '/panel/sistem-sagligi', // 5.x adresi: yeni köke çevrilir
        ])->assertOk()->json();
        $this->assertNotEmpty($res['session']['token']);
        $this->assertSame('read_only', $res['access_mode']);
        $this->assertStringContainsString('/yonetim/sistem-sagligi?kodmob_remote=1&gecis=', $res['panel_url']);

        // Aynı bilet ikinci kez kullanılamaz (jti replay koruması).
        $this->postJson('/v1/remote/handshake', ['ticket' => $ticket])
            ->assertUnauthorized()
            ->assertJsonPath('code', 'km_remote_ticket_replayed');

        // Eski revocation_epoch (Kill Switch) reddedilir.
        $revokedTicket = RemoteTicketVerifier::signEs256(['jti' => 'tkt_revoked_002', 'revocation_epoch' => 1] + $claims, $key, 'hub-key-1');
        $this->postJson('/v1/remote/handshake', ['ticket' => $revokedTicket])
            ->assertUnauthorized()
            ->assertJsonPath('code', 'km_remote_ticket_revoked');

        // Başka projeye ait aud reddedilir.
        $wrongAudTicket = RemoteTicketVerifier::signEs256(['jti' => 'tkt_wrong_aud_003', 'aud' => 'prj_other'] + $claims, $key, 'hub-key-1');
        $this->postJson('/v1/remote/handshake', ['ticket' => $wrongAudTicket])
            ->assertUnauthorized()
            ->assertJsonPath('code', 'km_remote_ticket_invalid');
    }

    public function test_jarvis_bridge_exposes_ai_native_capabilities_with_tier_safety_and_rollback(): void
    {
        $dev = $this->admin('dev_jarvis');
        $customer = $this->customerAdmin('cust_jarvis');

        $devUser = User::query()->where('username', 'dev_jarvis')->firstOrFail();
        $custUser = User::query()->where('username', 'cust_jarvis')->firstOrFail();

        $devTools = array_column(SkillRegistry::tools($devUser), 'name');
        $custTools = array_column(SkillRegistry::tools($custUser), 'name');

        $this->assertContains('ai_native_status', $devTools);
        $this->assertContains('ai_native_rollback', $devTools);
        $this->assertContains('ai_cap_system_cache_clear', $devTools);
        $this->assertContains('ai_cap_system_maintenance_toggle', $devTools);
        $this->assertContains('ai_cap_system_setting_update', $devTools);
        // Müşteri yöneticisi çekirdek AI-Native araçlarını görmez ve çağıramaz.
        $this->assertNotContains('ai_cap_system_cache_clear', $custTools);
        $this->postJson('/v1/jarvis/skills/ai_cap_system_cache_clear', ['target' => 'pages'], $customer)->assertForbidden();

        // Tier 1: Jarvis üzerinden doğrudan güvenle çalışır ve oracle doğrular.
        $this->postJson('/v1/jarvis/skills/ai_cap_system_cache_clear', ['target' => 'pages'], $dev)
            ->assertOk()
            ->assertJsonPath('status', 'executed')
            ->assertJsonPath('post_oracle.status', 'passed');

        // Tier 2: Jarvis doğrudan uygulayamaz; otomatik dry-run + onay kartı döner.
        $proposed = $this->postJson('/v1/jarvis/skills/ai_cap_system_maintenance_toggle', [
            'enabled' => true,
            'message' => 'Jarvis planlı bakım önerisi.',
            'reason' => 'Kullanıcı sohbetten bakım modu istedi.',
        ], $dev)->assertOk()->json();

        $this->assertSame('approval_required', $proposed['status']);
        $this->assertNotEmpty($proposed['diff']);
        $approvalId = $proposed['approval']['approval_id'];
        $simulationId = $proposed['simulation_id'];

        // İnsan Step-Up ile onaylar -> Jarvis onaylı kartla çalıştırır.
        $this->postJson("/v1/remote/approvals/{$approvalId}/approve", [
            'step_up_proof' => 'jarvis_bio_ok_77',
            'note' => 'Onaylandı',
        ], $dev)->assertOk();

        $executed = $this->postJson('/v1/jarvis/skills/ai_cap_system_maintenance_toggle', [
            'simulation_id' => $simulationId,
            'approval_id' => $approvalId,
        ], $dev)->assertOk()->json();

        $this->assertSame('executed', $executed['status']);
        $this->assertTrue((bool) Options::get(MaintenanceInvariantOracle::OPTION_KEY)['enabled']);

        // Jarvis Zaman Makinesi aracıyla atomik rollback.
        $this->postJson('/v1/jarvis/skills/ai_native_rollback', [
            'execution_id' => $executed['execution_id'],
            'rollback_token' => $executed['rollback_token'],
            'reason' => 'Bakım bitti.',
        ], $dev)->assertOk()->assertJsonPath('status', 'rolled_back');

        $this->assertNull(Options::get(MaintenanceInvariantOracle::OPTION_KEY));

        // Durum ve nedensellik aracı çalışır.
        $status = $this->postJson('/v1/jarvis/skills/ai_native_status', ['limit' => 5], $dev)->assertOk()->json();
        $this->assertNotEmpty($status['capabilities']);
        $this->assertNotEmpty($status['recent_executions']);
    }

    public function test_mcp_server_json_rpc_initialize_tools_resources_and_approval_flow(): void
    {
        $dev = $this->admin();
        $this->postJson('/v1/remote/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize'], $this->customerAdmin())->assertForbidden();

        // Initialize + Ping + Notification
        $this->postJson('/v1/remote/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize'], $dev)
            ->assertOk()
            ->assertJsonPath('result.protocolVersion', McpServer::PROTOCOL_VERSION)
            ->assertJsonPath('result.serverInfo.name', 'kodmob-core');

        $this->postJson('/v1/remote/mcp', ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'ping'], $dev)->assertOk();
        $this->postJson('/v1/remote/mcp', ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'], $dev)->assertStatus(202);

        // tools/list: çekirdek gözlem araçları + kayıtlı tüm yetenekler.
        $tools = $this->postJson('/v1/remote/mcp', ['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/list'], $dev)
            ->assertOk()
            ->json('result.tools');
        $names = array_column($tools, 'name');
        $this->assertContains('kodmob.pulse', $names);
        $this->assertContains('kodmob.causal.graph', $names);
        $this->assertContains('kodmob.action.rollback', $names);
        $this->assertContains('system.cache.clear', $names);
        $this->assertContains('system.maintenance.toggle', $names);

        // tools/call: Tier 1 otonom çalışma
        $call1 = $this->postJson('/v1/remote/mcp', [
            'jsonrpc' => '2.0',
            'id' => 4,
            'method' => 'tools/call',
            'params' => ['name' => 'system.cache.clear', 'arguments' => ['target' => 'pages', 'mode' => 'execute']],
        ], $dev)->assertOk()->json('result');
        $this->assertFalse($call1['isError']);
        $payload1 = json_decode((string) $call1['content'][0]['text'], true);
        $this->assertSame('executed', $payload1['status']);

        // tools/call: Tier 2 onay kartı üretir
        $call2 = $this->postJson('/v1/remote/mcp', [
            'jsonrpc' => '2.0',
            'id' => 5,
            'method' => 'tools/call',
            'params' => ['name' => 'system.maintenance.toggle', 'arguments' => ['enabled' => true, 'mode' => 'execute']],
        ], $dev)->assertOk()->json('result');
        $this->assertFalse($call2['isError']);
        $payload2 = json_decode((string) $call2['content'][0]['text'], true);
        $this->assertSame('approval_required', $payload2['status']);

        // resources/list & resources/read
        $resources = $this->postJson('/v1/remote/mcp', ['jsonrpc' => '2.0', 'id' => 6, 'method' => 'resources/list'], $dev)
            ->assertOk()
            ->json('result.resources');
        $this->assertContains('kodmob://manifest', array_column($resources, 'uri'));

        $read = $this->postJson('/v1/remote/mcp', [
            'jsonrpc' => '2.0',
            'id' => 7,
            'method' => 'resources/read',
            'params' => ['uri' => 'kodmob://manifest'],
        ], $dev)->assertOk()->json('result.contents.0.text');
        $this->assertStringContainsString('system.cache.clear', (string) $read);
    }

    public function test_module_ai_hooks_are_exported_in_framework_contracts(): void
    {
        $contract = Contracts::build();
        $remote = $contract['modules']['remote'] ?? [];

        $this->assertSame(
            ['system.cache.clear', 'system.maintenance.toggle', 'system.setting.update'],
            array_column($remote['ai_capabilities'] ?? [], 'id')
        );
        $this->assertSame(
            ['health.database', 'health.storage', 'invariant.maintenance'],
            array_column($remote['oracles'] ?? [], 'id')
        );
    }
}
