<?php

namespace App\Core\Content;

use App\Core\Support\Clock;
use Illuminate\Support\Facades\DB;

/**
 * Görüntülenme sayaçları (`content_stats`: kayıt × gün → görüntülenme). Ziyarette veritabanına yazılmaz (kilit,
 * önbellek silme): render.php kendi sayfası olan kaydın görüntülenmesini `storage/framework/stats/views.log`'a bir
 * satır ekler (önbellekten sunulan sayfada da; bot, önceden yükleme, önizleme ve HEAD sayılmaz). Zamanlanmış görev
 * (`content:stats`, 5 dakikada bir) dosyayı alır, adresi kayda çevirir ve gün başına toplar.
 *
 * Satır: `<kayıt adı>\t<dil>\t<adres>\t<unix zamanı>` (ör. `project\ttr\tharman\t1761600000`). Blog yazıları ayrı
 * tabloda; sayılmaz.
 */
final class ContentStats
{
    public const LOG = 'views.log';

    /** Dosya bu boyutu aşınca yeni satır yazılmaz (görev çalışmıyorsa disk dolmasın). */
    public const LOG_MAX = 20_000_000;

    public static function dir(): string
    {
        return storage_path('framework/stats');
    }

    /** Dosyadaki görüntülenmeleri sayaçlara ekler. @return int sayılan görüntülenme */
    public static function collect(): int
    {
        $counts = [];
        foreach (self::drain() as $line) {
            $parts = explode("\t", $line);
            if (count($parts) !== 4 || ! ctype_digit($parts[3])) {
                continue;
            }
            [$kind, $locale, $slug, $time] = $parts;
            $day = Clock::moment()->setTimestamp((int) $time)->toDateString();
            $counts[$kind."\t".$locale."\t".$slug][$day] = ($counts[$kind."\t".$locale."\t".$slug][$day] ?? 0) + 1;
        }
        $total = 0;
        $byRecord = [];
        foreach ($counts as $key => $days) {
            [$kind, $locale, $slug] = explode("\t", $key);
            $type = Types::page($kind);
            $id = $type ? ContentIndex::idBySlug($type->postType(), $locale, $slug, false) : null;
            foreach ($id !== null ? $days : [] as $day => $views) {
                $byRecord[$id][$day] = ($byRecord[$id][$day] ?? 0) + $views;
            }
        }
        foreach ($byRecord as $id => $days) {
            foreach ($days as $day => $views) {
                self::add($id, $views, $day);
                $total += $views;
            }
        }

        return $total;
    }

    /** Sayaca ekler (gün verilmezse bugün). */
    public static function add(int $id, int $views = 1, ?string $day = null): void
    {
        $day ??= Clock::today();
        DB::transaction(static function () use ($id, $views, $day) {
            $done = DB::table('content_stats')->where('content_id', $id)->where('day', $day)->increment('views', $views);
            if ($done === 0 && DB::table('contents')->where('id', $id)->exists()) {
                DB::table('content_stats')->insert(['content_id' => $id, 'day' => $day, 'views' => $views]);
            }
        });
    }

    /**
     * Kayıtların son `$days` gündeki (0: bütün) görüntülenmesi.
     *
     * @param  list<int>  $ids
     * @return array<int,int> kimlik → görüntülenme (hiç görüntülenmeyen yok)
     */
    public static function views(array $ids, int $days = 30): array
    {
        if ($ids === []) {
            return [];
        }
        $query = DB::table('content_stats')->whereIn('content_id', $ids);
        if ($days > 0) {
            $query->where('day', '>', Clock::moment()->subDays($days)->toDateString());
        }

        return $query->groupBy('content_id')->selectRaw('content_id, sum(views) as total')->pluck('total', 'content_id')
            ->mapWithKeys(static fn ($total, $id) => [(int) $id => (int) $total])->all();
    }

    /**
     * Bir türde son `$days` günde en çok görüntülenen kayıtlar (çöptekiler yok; görünürlüğü çağıran süzer).
     *
     * @return list<int>
     */
    public static function popular(string $postType, int $days = 30, int $limit = 10): array
    {
        return array_map('intval', DB::table('content_stats')->join('contents', 'contents.id', '=', 'content_stats.content_id')
            ->where('contents.type', $postType)->whereNull('contents.deleted_at')
            ->where('content_stats.day', '>', Clock::moment()->subDays($days)->toDateString())
            ->groupBy('content_stats.content_id')->orderByRaw('sum(content_stats.views) desc')->orderBy('content_stats.content_id')
            ->limit($limit)->pluck('content_stats.content_id')->all());
    }

    /**
     * Bir kaydın gün gün görüntülenmesi (son `$days` gün; görüntülenmeyen gün 0).
     *
     * @return array<string,int> gün → görüntülenme
     */
    public static function daily(int $id, int $days = 30): array
    {
        $rows = DB::table('content_stats')->where('content_id', $id)->where('day', '>', Clock::moment()->subDays($days)->toDateString())
            ->pluck('views', 'day')->mapWithKeys(static fn ($views, $day) => [substr((string) $day, 0, 10) => (int) $views])->all();
        $out = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $day = Clock::moment()->subDays($i)->toDateString();
            $out[$day] = $rows[$day] ?? 0;
        }

        return $out;
    }

    /**
     * Dosyayı işlemek için alır (yeni satırlar yeni dosyaya yazılır); yarıda kalan eski iş dosyaları da.
     *
     * @return list<string>
     */
    private static function drain(): array
    {
        $dir = self::dir();
        $file = $dir.'/'.self::LOG;
        if (is_file($file) && filesize($file) > 0) {
            @rename($file, $file.'.'.getmypid().'.'.uniqid().'.work');
        }
        $lines = [];
        foreach (glob($dir.'/'.self::LOG.'.*.work') ?: [] as $work) {
            array_push($lines, ...(file($work, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []));
            @unlink($work);
        }

        return $lines;
    }
}
