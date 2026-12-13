<?php

namespace Tests\Feature;

use App\Core\AiNative\ActionContext;
use App\Core\AiNative\ActionEngine;
use App\Core\AiNative\AutonomyPolicyEngine;
use App\Core\AiNative\CapabilityDefinition;
use App\Core\AiNative\CapabilityHandler;
use App\Core\AiNative\CapabilityRegistry;
use App\Core\AiNative\OracleProbe;
use App\Core\AiNative\OracleRegistry;
use App\Core\Exceptions\DomainException;
use App\Core\Support\Clock;
use App\Core\Support\Options;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * Yapay zekâ motorlarının davranışı (AutonomyPolicyEngine::evaluateExecution, ActionEngine::execute): karar tablosu ve
 * yürütmenin AiNativeRemoteTest'te geçmeyen yolları. Motorlar bölünürken çıktı aynı kalsın diye.
 */
class AiNativeEngineTest extends TestCase
{
    private const ID = 'test.engine.capability';

    /**
     * Durum: [tanım, aktör bağlamı, ayar / ortam, onay] → [karar, kod, Step-Up].
     *
     * @return array<string, array{0: array<string,mixed>, 1: array<string,mixed>, 2: array<string,mixed>, 3: ?string, 4: array{0:string,1:string,2:bool}}>
     */
    public static function decisions(): array
    {
        $ai = ['actorType' => ActionContext::ACTOR_AI_ASSISTED];
        $auto = ['actorType' => ActionContext::ACTOR_AI_AUTONOMOUS];
        $allow = AutonomyPolicyEngine::DECISION_ALLOW;
        $deny = AutonomyPolicyEngine::DECISION_DENY;
        $ask = AutonomyPolicyEngine::DECISION_REQUIRE_APPROVAL;

        return [
            'kapalı' => [['trustTier' => 1], [], ['enabled' => false], null, [$deny, 'km_ai_disabled', false]],
            'kapalı, Step-Up isteyen' => [['trustTier' => 3], [], ['enabled' => false], null, [$deny, 'km_ai_disabled', true]],
            'kapsam eksik' => [['trustTier' => 1, 'requiredScopes' => ['actions:admin']], ['scopes' => ['actions:safe']], [], null, [$deny, 'km_ai_missing_scope', false]],
            'salt okunur yazma' => [['trustTier' => 1], ['accessMode' => 'read_only'], [], null, [$deny, 'km_ai_read_only_mode', false]],
            'tier 0 salt okunurda da serbest' => [['trustTier' => 0, 'requiresBiometricStepUp' => true], ['accessMode' => 'read_only'] + $auto, ['max_tier' => 0], null, [$allow, 'ok', false]],
            'kill switch' => [['trustTier' => 1], $ai, ['max_tier' => 0], null, [$deny, 'km_ai_kill_switch', false]],
            'safe mode' => [['trustTier' => 2, 'requiresBiometricStepUp' => true], $auto, ['safe_mode' => true], null, [$deny, 'km_ai_safe_mode', true]],
            'kill switch insanı durdurmaz' => [['trustTier' => 1], [], ['max_tier' => 0], null, [$allow, 'ok', false]],
            'tier 1 insan' => [['trustTier' => 1, 'blastRadius' => CapabilityDefinition::BLAST_HIGH], [], [], null, [$allow, 'ok', false]],
            'tier 1 otonom uygun' => [['trustTier' => 1], $auto, [], null, [$allow, 'ok', false]],
            'tier 1 canlıda izin listesinde değil' => [['trustTier' => 1], $auto, ['env' => 'production'], null, [$ask, 'km_ai_approval_required', false]],
            'tier 1 canlıda izin listesinde' => [['trustTier' => 1], $auto, ['env' => 'production', 'allowlist' => [self::ID]], null, [$allow, 'ok', false]],
            'tier 1 geri alınamaz, onaysız' => [['trustTier' => 1, 'reversible' => false], $ai, [], null, [$ask, 'km_ai_approval_required', false]],
            'tier 1 geri alınamaz, onaylı' => [['trustTier' => 1, 'reversible' => false], $ai, [], 'approved', [$allow, 'ok', false]],
            'tier 1 etkisi geniş, süresi dolmuş onay' => [['trustTier' => 1, 'blastRadius' => CapabilityDefinition::BLAST_MEDIUM], $ai, [], 'expired', [$ask, 'km_ai_approval_required', false]],
            'tier 2 yapay zekâ onaysız' => [['trustTier' => 2], $ai, [], null, [$ask, 'km_ai_approval_required', false]],
            'tier 2 yapay zekâ başka yeteneğin onayı' => [['trustTier' => 2], $ai, [], 'other', [$ask, 'km_ai_approval_required', false]],
            'tier 2 yapay zekâ onaylı' => [['trustTier' => 2], $ai, [], 'approved', [$allow, 'ok', false]],
            'tier 2 yapay zekâ onaylı, Step-Up yok' => [['trustTier' => 2, 'requiresBiometricStepUp' => true], $ai, [], 'approved', [$deny, 'km_ai_step_up_required', true]],
            'tier 2 yapay zekâ onay Step-Up imzalı' => [['trustTier' => 2, 'requiresBiometricStepUp' => true], $ai, [], 'stepped', [$allow, 'ok', true]],
            'tier 2 insan' => [['trustTier' => 2], [], [], null, [$allow, 'ok', false]],
            'tier 2 insan, Step-Up yok' => [['trustTier' => 2, 'requiresBiometricStepUp' => true], [], [], null, [$deny, 'km_ai_step_up_required', true]],
            'tier 2 insan, Step-Up doğrulanmış' => [['trustTier' => 2, 'requiresBiometricStepUp' => true], ['stepUpVerified' => true], [], null, [$allow, 'ok', true]],
            'tier 3 otonom asla' => [['trustTier' => 3], $auto, [], 'stepped', [$deny, 'km_ai_tier3_forbidden', true]],
            'tier 3 yapay zekâ onaysız' => [['trustTier' => 3], $ai, [], null, [$ask, 'km_ai_approval_required', true]],
            'tier 3 yapay zekâ onaylı, Step-Up yok' => [['trustTier' => 3], $ai, [], 'approved', [$deny, 'km_ai_step_up_required', true]],
            'tier 3 yapay zekâ onay Step-Up imzalı' => [['trustTier' => 3], $ai, [], 'stepped', [$allow, 'ok', true]],
            'tier 3 insan, Step-Up yok' => [['trustTier' => 3], [], [], null, [$deny, 'km_ai_step_up_required', true]],
            'tier 3 insan, Step-Up doğrulanmış' => [['trustTier' => 3], ['stepUpVerified' => true], [], null, [$allow, 'ok', true]],
        ];
    }

    /**
     * @param  array<string,mixed>  $def
     * @param  array<string,mixed>  $ctx
     * @param  array<string,mixed>  $setup
     * @param  array{0:string,1:string,2:bool}  $expected
     */
    #[DataProvider('decisions')]
    public function test_policy_decision_table(array $def, array $ctx, array $setup, ?string $approval, array $expected): void
    {
        config([
            'kodmob.ai_native.enabled' => $setup['enabled'] ?? true,
            'kodmob.ai_native.autonomy_max_tier' => $setup['max_tier'] ?? 2,
            'kodmob.ai_native.production_tier1_allowlist' => $setup['allowlist'] ?? [],
        ]);
        if ($setup['safe_mode'] ?? false) {
            Options::set(AutonomyPolicyEngine::CIRCUIT_BREAKER_OPTION, ['safe_mode' => true, 'consecutive_failures' => 2]);
        }
        $env = $this->app['env'];
        $this->app['env'] = $setup['env'] ?? 'testing';

        try {
            $card = match ($approval) {
                'approved' => ['status' => 'approved', 'capability_id' => self::ID, 'expires_at' => Clock::later('+1 hour')],
                'stepped' => ['status' => 'approved', 'capability_id' => self::ID, 'expires_at' => Clock::later('+1 hour'), 'step_up_proof_hash' => 'imza'],
                'expired' => ['status' => 'approved', 'capability_id' => self::ID, 'expires_at' => Clock::later('-1 minute')],
                'other' => ['status' => 'approved', 'capability_id' => 'test.other.capability', 'expires_at' => Clock::later('+1 hour')],
                default => null,
            };
            $result = app(AutonomyPolicyEngine::class)->evaluateExecution(self::definition($def), new ActionContext(...$ctx), $card);
        } finally {
            $this->app['env'] = $env;
        }

        $this->assertSame($expected, [$result['decision'], $result['code'], $result['requires_step_up']]);
        $this->assertNotSame('', $result['reason']);
    }

    public function test_handler_error_marks_the_execution_failed(): void
    {
        $this->register(['trustTier' => 1], fail: true);

        try {
            app(ActionEngine::class)->execute(self::ID, ['input' => []], new ActionContext);
            $this->fail('Hata beklenirdi.');
        } catch (DomainException $e) {
            $this->assertSame('km_ai_execution_failed', $e->errorCode());
            $this->assertSame(500, $e->status());
        }

        $row = DB::table('ai_action_executions')->where('capability_id', self::ID)->first();
        $this->assertSame('failed', $row->status);
        $this->assertStringContainsString('işleyici bozuk', (string) $row->error_message);
        $this->assertSame('planned', DB::table('ai_action_simulations')->where('simulation_id', $row->simulation_id)->value('status'));
    }

    public function test_failed_oracle_without_auto_rollback_leaves_a_manual_rollback(): void
    {
        $this->register(['trustTier' => 1, 'autoRollbackOnFail' => false, 'oracleIds' => ['test.engine.fail_post']]);
        OracleRegistry::register(self::failingOracle());
        Options::set('test_engine', 'clean');

        $out = app(ActionEngine::class)->execute(self::ID, ['input' => ['flag' => 'changed']], new ActionContext);

        $this->assertSame('oracle_failed', $out['status']);
        $this->assertSame('changed', Options::get('test_engine'));
        $this->assertNull($out['auto_rollback']);
        $this->assertTrue($out['rollback_available']);
        $this->assertIsString($out['rollback_token']);
        $this->assertSame(1, $out['circuit_breaker']['consecutive_failures']);
        $this->assertSame('oracle_failed', DB::table('ai_action_executions')->where('execution_id', $out['execution_id'])->value('status'));
        $this->assertSame('critical', DB::table('ai_causal_events')->where('category', 'capability.execute')->orderByDesc('id')->value('severity'));

        $back = app(ActionEngine::class)->rollback($out['execution_id'], new ActionContext, $out['rollback_token']);
        $this->assertSame('clean', Options::get('test_engine'));
        $this->assertNotEmpty($back);
    }

    public function test_successful_run_returns_the_rollback_token_and_seals_the_simulation(): void
    {
        $this->register(['trustTier' => 1]);
        Options::set('test_engine', 'clean');
        $engine = app(ActionEngine::class);

        $plan = $engine->dryRun(self::ID, ['flag' => 'on'], new ActionContext);
        $out = $engine->execute(self::ID, ['simulation_id' => $plan['simulation_id']], new ActionContext);

        $this->assertSame('executed', $out['status']);
        $this->assertSame(['flag' => 'on'], $out['result']);
        $this->assertTrue($out['rollback_available']);
        $this->assertIsString($out['rollback_token']);
        $this->assertNull($out['approval_id']);
        $this->assertSame('executed', DB::table('ai_action_simulations')->where('simulation_id', $plan['simulation_id'])->value('status'));

        $this->assertDomainError('km_ai_simulation_used', fn () => $engine->execute(self::ID, ['simulation_id' => $plan['simulation_id']], new ActionContext));
    }

    public function test_simulation_guards(): void
    {
        $this->register(['trustTier' => 2]);
        $engine = app(ActionEngine::class);

        $this->assertDomainError('km_ai_simulation_required', fn () => $engine->execute(self::ID, ['input' => []], new ActionContext));
        $this->assertDomainError('km_not_found', fn () => $engine->execute(self::ID, ['simulation_id' => 'sim_yok'], new ActionContext));

        $plan = $engine->dryRun(self::ID, [], new ActionContext);
        DB::table('ai_action_simulations')->where('simulation_id', $plan['simulation_id'])->update(['expires_at' => Clock::later('-1 minute')]);
        $this->assertDomainError('km_ai_simulation_expired', fn () => $engine->execute(self::ID, ['simulation_id' => $plan['simulation_id']], new ActionContext));
        $this->assertSame('expired', DB::table('ai_action_simulations')->where('simulation_id', $plan['simulation_id'])->value('status'));

        $plan = $engine->dryRun(self::ID, [], new ActionContext);
        $card = app(AutonomyPolicyEngine::class)->createApprovalRequest(self::definition(['trustTier' => 2]), ['simulation_id' => 'sim_baska'], new ActionContext(ActionContext::ACTOR_AI_ASSISTED));
        $this->assertDomainError('km_ai_approval_mismatch', fn () => $engine->execute(self::ID, ['simulation_id' => $plan['simulation_id'], 'approval_id' => $card['approval_id']], new ActionContext(ActionContext::ACTOR_AI_ASSISTED)));
    }

    public function test_denied_run_is_recorded_and_thrown(): void
    {
        $this->register(['trustTier' => 2, 'requiresBiometricStepUp' => true]);
        $engine = app(ActionEngine::class);
        $plan = $engine->dryRun(self::ID, [], new ActionContext);

        $this->assertDomainError('km_ai_step_up_required', fn () => $engine->execute(self::ID, ['simulation_id' => $plan['simulation_id']], new ActionContext));
        $this->assertSame('denied', DB::table('ai_causal_events')->where('category', 'capability.execute')->orderByDesc('id')->value('status'));
        $this->assertSame(0, DB::table('ai_action_executions')->count());
    }

    private function assertDomainError(string $code, callable $run): void
    {
        try {
            $run();
            $this->fail("{$code} beklenirdi.");
        } catch (DomainException $e) {
            $this->assertSame($code, $e->errorCode());
        }
    }

    /** @param  array<string,mixed>  $overrides */
    private static function definition(array $overrides): CapabilityDefinition
    {
        return new CapabilityDefinition(...$overrides + [
            'id' => self::ID,
            'domain' => 'test',
            'version' => '1.0.0',
            'title' => 'Deneme yeteneği',
            'description' => 'Motor testi.',
            'trustTier' => 1,
        ]);
    }

    /** @param  array<string,mixed>  $def */
    private function register(array $def, bool $fail = false): void
    {
        CapabilityRegistry::register(new class(self::definition($def), $fail) implements CapabilityHandler
        {
            public function __construct(private CapabilityDefinition $def, private bool $fail) {}

            public function definition(): CapabilityDefinition
            {
                return $this->def;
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
                    'diff' => [['resource' => 'option.test_engine', 'before' => Options::get('test_engine', 'clean'), 'after' => $input['flag']]],
                    'impact_summary' => 'Deneme seçeneği değişir.',
                    'affected_count' => 1,
                    'warnings' => [],
                    'rollback_estimate' => null,
                ];
            }

            public function execute(ActionContext $ctx, array $input, array $plan): array
            {
                if ($this->fail) {
                    throw new RuntimeException('işleyici bozuk');
                }
                $prev = Options::get('test_engine', 'clean');
                Options::set('test_engine', $input['flag']);

                return ['result' => ['flag' => $input['flag']], 'rollback_payload' => ['previous' => $prev]];
            }

            public function rollback(ActionContext $ctx, array $rollbackPayload): array
            {
                Options::set('test_engine', $rollbackPayload['previous'] ?? 'clean');

                return ['restored' => true, 'summary' => 'Geri yüklendi.'];
            }
        });
    }

    private static function failingOracle(): OracleProbe
    {
        return new class implements OracleProbe
        {
            public function id(): string
            {
                return 'test.engine.fail_post';
            }

            public function kind(): string
            {
                return self::KIND_INVARIANT;
            }

            public function title(): string
            {
                return 'Sonrası bozuk';
            }

            public function check(array $context = []): array
            {
                return ($context['phase'] ?? 'post') === 'pre'
                    ? ['status' => self::STATUS_PASSED, 'summary' => 'İyi']
                    : ['status' => self::STATUS_FAILED, 'summary' => 'Bozuldu', 'violations' => ['ihlal']];
            }
        };
    }
}
