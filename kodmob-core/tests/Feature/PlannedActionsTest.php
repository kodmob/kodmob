<?php

namespace Tests\Feature;

use App\Core\Hooks\ProvidesPlannedActions;
use App\Core\Module;
use App\Core\Planning\PlannedAction;
use App\Core\Planning\PlannedActions;
use App\Core\Planning\PlannedResult;
use Tests\TestCase;

/** Planlanabilir işler (1.1): kancadan liste, yetki süzmesi, bir tur çalıştırma, hata ve yalnızca yerel iş. */
class PlannedActionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['project.modules' => [DemoPlannerModule::class]]);
    }

    public function test_actions_come_from_the_hook_and_run_one_turn(): void
    {
        $this->assertSame(['demo.ping', 'demo.slow', 'demo.local', 'demo.broken'], array_keys(PlannedActions::all()));

        $done = PlannedActions::run('demo.ping', ['to' => 'Ayşe']);
        $this->assertSame(['done', 'Merhaba Ayşe'], [$done->status, $done->message]);

        // Uzun iş durumunu verir; planlayıcı sonraki turda aynı durumla çağırır.
        $first = PlannedActions::run('demo.slow', []);
        $this->assertSame(['running', ['step' => 1]], [$first->status, $first->state]);
        $this->assertSame('done', PlannedActions::run('demo.slow', [], $first->state)->status);

        $this->assertSame('failed', PlannedActions::run('demo.broken', [])->status);
        $this->assertSame('failed', PlannedActions::run('demo.missing', [])->status);
    }

    public function test_local_only_action_runs_only_on_a_local_install(): void
    {
        config(['app.url' => 'https://ornek.test']);
        $this->assertSame('failed', PlannedActions::run('demo.local', [])->status);
        $this->assertFalse(collect(PlannedActions::forUser(null))->firstWhere('key', 'demo.local')['available']);

        config(['app.url' => 'http://127.0.0.1:8765']);
        $this->assertSame('done', PlannedActions::run('demo.local', [])->status);
    }

    public function test_for_user_hides_actions_without_the_capability(): void
    {
        $keys = array_column(PlannedActions::forUser(null), 'key');
        $this->assertNotContains('demo.slow', $keys, 'Yetki isteyen iş, kullanıcısız listede yok.');
        $this->assertContains('demo.ping', $keys);
        $ping = collect(PlannedActions::forUser(null))->firstWhere('key', 'demo.ping');
        $this->assertEquals([['key' => 'to', 'label' => 'Kime', 'type' => 'text', 'required' => true]], $ping['fields']);
    }

    public function test_key_must_carry_the_module_prefix(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new PlannedAction('ping', 'Selam', static fn () => PlannedResult::done());
    }
}

class DemoPlannerModule extends Module implements ProvidesPlannedActions
{
    public function plannedActions(): array
    {
        return [
            new PlannedAction('demo.ping', 'Selam ver', static fn (array $p) => PlannedResult::done('Merhaba '.$p['to']),
                fields: [['key' => 'to', 'label' => 'Kime', 'type' => 'text', 'required' => true]]),
            new PlannedAction('demo.slow', 'Uzun iş', static fn (array $p, array $s) => ($s['step'] ?? 0) === 0
                ? PlannedResult::running(['step' => 1], 'yarısı', 50) : PlannedResult::done(), can: 'km_manage_settings'),
            new PlannedAction('demo.local', 'Yerel iş', static fn () => PlannedResult::done(), local: true),
            new PlannedAction('demo.broken', 'Bozuk iş', static fn () => throw new \RuntimeException('olmadı')),
        ];
    }
}
