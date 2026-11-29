<?php

namespace Tests\Feature;

use App\Core\Content\ContentStats;
use App\Core\Content\Types;
use App\Core\Support\Clock;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Görüntülenme sayaçları (V8, Core\Content\ContentStats): render.php'nin dosyası gün başına toplanır; bilinmeyen adres
 * ve bozuk satır atlanır; panel kaydında son 30 gün.
 */
class ContentStatsTest extends TestCase
{
    public function test_log_is_collected_per_record_and_day(): void
    {
        $projects = Types::get('projects');
        $a = $projects->save(null, ['status' => 'publish', 'i18n' => ['tr' => ['title' => 'Harman']]]);
        $b = $projects->save(null, ['status' => 'publish', 'i18n' => ['tr' => ['title' => 'Tarla']]]);
        $slug = fn (int $id) => (string) $projects->adminItem($id)['i18n']['tr']['slug'];
        $now = time();
        $yesterday = $now - 86400;

        @mkdir(ContentStats::dir(), 0755, true);
        file_put_contents(ContentStats::dir().'/'.ContentStats::LOG, implode("\n", [
            "project\ttr\t{$slug($a)}\t{$now}",
            "project\ttr\t{$slug($a)}\t{$now}",
            "project\ttr\t{$slug($a)}\t{$yesterday}",
            "project\ttr\t{$slug($b)}\t{$now}",
            "project\ttr\tolmayan-kayit\t{$now}",
            "yok\ttr\t{$slug($a)}\t{$now}",
            'bozuk satır',
        ])."\n");
        // Yarıda kalmış eski iş dosyası da işlenir.
        file_put_contents(ContentStats::dir().'/'.ContentStats::LOG.'.1.eski.work', "project\ttr\t{$slug($b)}\t{$now}\n");

        $this->assertSame(5, ContentStats::collect());
        $this->assertSame([], glob(ContentStats::dir().'/*'), 'dosyalar işlendi');
        $this->assertSame(2, (int) DB::table('content_stats')->where('content_id', $a)->where('day', Clock::today())->value('views'));
        $this->assertSame([$a => 3, $b => 2], ContentStats::views([$a, $b]));
        $this->assertSame([$a, $b], ContentStats::popular('km_project'));
        $daily = ContentStats::daily($a);
        $this->assertCount(30, $daily);
        $this->assertSame([1, 2], array_slice(array_values($daily), -2));

        // İkinci toplama üstüne ekler; panel kaydında son 30 gün.
        ContentStats::add($a, 4);
        $this->assertSame(6, (int) DB::table('content_stats')->where('content_id', $a)->where('day', Clock::today())->value('views'));
        $this->assertSame(7, $projects->adminItem($a)['views']['total']);
        $this->assertSame(0, ContentStats::collect());

        // Kalıcı silinen kaydın sayaçları gider; olmayan kayda eklenmez.
        DB::table('contents')->where('id', $b)->delete();
        $this->assertSame(0, DB::table('content_stats')->where('content_id', $b)->count());
        ContentStats::add($b);
        $this->assertSame(0, DB::table('content_stats')->where('content_id', $b)->count());
    }
}
