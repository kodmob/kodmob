<?php

namespace Tests\Feature;

use App\Core\Activity\EventGroups;
use App\Core\Exceptions\ValidationException;
use App\Modules\Auth\Models\User;
use App\Modules\Jarvis\Skills\PeriodReportSkill;
use App\Modules\Jarvis\Skills\SkillRegistry;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Jarvis dönem raporu (Modules\Jarvis\Skills\PeriodReportSkill): dönem hesabı, önceki dönemle karşılaştırma, içerik
 * ve görüntülenme sayıları; kişisel veri (olay ayrıntısı, kaydın adı) gitmez; işlemler kişinin göreceğiyle sınırlı.
 */
class JarvisPeriodReportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-17 10:00:00', config('app.timezone')));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function event(string $type, string $at, ?int $userId, string $label = '', array $payload = []): void
    {
        DB::table('events')->insert([
            'event_type' => $type, 'group_key' => EventGroups::of($type), 'subject_type' => 'test', 'subject_id' => 1,
            'subject_label' => $label, 'payload' => json_encode((object) $payload), 'user_id' => $userId, 'created_at' => $at,
        ]);
    }

    private static function dates(array $input): array
    {
        return array_map(static fn (Carbon $d) => $d->toDateString(), PeriodReportSkill::range($input));
    }

    public function test_periods_and_previous_ranges(): void
    {
        $this->assertSame(['2026-10-01', '2026-10-31', '2026-09-01', '2026-09-30'], self::dates(['period' => 'last_month']));
        $this->assertSame(['2026-11-01', '2026-11-17', '2026-10-01', '2026-10-17'], self::dates(['period' => 'this_month']));
        $this->assertSame(['2026-11-11', '2026-11-17', '2026-11-04', '2026-11-10'], self::dates(['period' => 'last_7_days']));
        $this->assertSame(['2025-01-01', '2025-12-31', '2024-01-01', '2024-12-31'], self::dates(['period' => 'last_year']));
        $this->assertSame(['2026-11-10', '2026-11-12', '2026-11-07', '2026-11-09'], self::dates(['from' => '2026-11-10', 'to' => '2026-11-12']));
        $this->assertSame(['2026-10-19', '2026-11-17'], array_slice(self::dates([]), 0, 2));

        foreach ([['period' => 'yesterday'], ['from' => '2026-11-10', 'to' => '2026-11-01'], ['from' => '2026-02-30'], ['from' => '2024-01-01', 'to' => '2026-01-01']] as $bad) {
            try {
                PeriodReportSkill::range($bad);
                $this->fail('Geçersiz girdi kabul edildi: '.json_encode($bad));
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_report_counts_compares_and_keeps_personal_data_out(): void
    {
        $h = $this->admin();
        $admin = $this->userId('yonetici');
        $this->event('brief.received', '2026-10-05 09:00:00', null, 'Ayşe Deneme', ['name' => 'Ayşe Deneme', 'email' => 'ayse@example.com']);
        $this->event('content.published', '2026-10-31 23:30:00', $admin, 'Harman projesi');
        $this->event('content.published', '2026-10-12 12:00:00', $admin);
        $this->event('content.published', '2026-09-20 12:00:00', $admin);
        $this->event('content.published', '2026-11-01 00:00:00', $admin);

        $id = DB::table('contents')->insertGetId(['type' => 'km_project', 'status' => 'publish', 'title' => 'Harman', 'data' => '{}', 'created_at' => '2026-10-10 10:00:00', 'updated_at' => '2026-10-10 10:00:00']);
        DB::table('contents')->insert(['type' => 'km_project', 'status' => 'draft', 'title' => 'Eski', 'data' => '{}', 'created_at' => '2026-08-01 10:00:00', 'updated_at' => '2026-10-20 10:00:00']);
        DB::table('content_stats')->insert([
            ['content_id' => $id, 'day' => '2026-10-11', 'views' => 40],
            ['content_id' => $id, 'day' => '2026-10-31', 'views' => 2],
            ['content_id' => $id, 'day' => '2026-11-01', 'views' => 500],
        ]);

        $res = $this->postJson('/v1/jarvis/skills/period_report', ['period' => 'last_month'], $h)->assertOk()->json();
        $out = $res['result'] ?? $res;

        $this->assertSame(['from' => '2026-10-01', 'to' => '2026-10-31', 'days' => 31], $out['range']);
        $this->assertSame(3, $out['activity']['total']);
        $this->assertSame(1, $out['activity']['previous_total']);
        $this->assertSame(1, $out['activity']['active_users']);
        $this->assertSame('all', $out['activity']['scope']);
        $byType = array_column($out['activity']['by_type'], 'count', 'type');
        $this->assertSame(2, $byType['content.published']);
        $this->assertSame(1, $byType['brief.received']);

        $projects = collect($out['content']['types'])->firstWhere('type', 'projects');
        $this->assertSame(['created' => 1, 'previous_created' => 0, 'updated' => 1, 'published_total' => 1], array_intersect_key($projects, array_flip(['created', 'previous_created', 'updated', 'published_total'])));
        $this->assertSame([['title' => 'Harman', 'type' => $out['most_viewed'][0]['type'], 'views' => 42]], $out['most_viewed']);

        $json = json_encode($out, JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('Ayşe', $json);
        $this->assertStringNotContainsString('ayse@example.com', $json);
        $this->assertStringNotContainsString('Harman projesi', $json);
    }

    public function test_activity_is_limited_to_what_the_user_may_see(): void
    {
        $this->admin();
        $this->as('author', 'yazar');
        $author = $this->userId('yazar');
        $this->event('content.published', '2026-11-12 12:00:00', $this->userId('yonetici'));
        $this->event('settings.updated', '2026-11-12 12:00:00', $this->userId('yonetici'));
        $this->event('content.published', '2026-11-11 12:00:00', $author);

        Auth::setUser(User::query()->findOrFail($author));
        $limited = SkillRegistry::get('period_report')->run(['period' => 'last_7_days'])['activity'];
        $this->assertSame('limited', $limited['scope']);
        $this->assertLessThan(3, $limited['total']);
        $this->assertGreaterThanOrEqual(1, $limited['total']);

        // Zamanlanmış işte kullanıcı yok: bütün işlemler.
        Auth::forgetUser();
        $this->assertSame(3, SkillRegistry::get('period_report')->run(['period' => 'last_7_days'])['activity']['total']);
    }
}
