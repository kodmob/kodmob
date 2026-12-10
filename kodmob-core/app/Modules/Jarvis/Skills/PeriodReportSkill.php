<?php

namespace App\Modules\Jarvis\Skills;

use App\Core\Activity\EventGroups;
use App\Core\Content\Types;
use App\Core\Events\EventCatalog;
use App\Core\Exceptions\ValidationException;
use App\Core\Http\MessageCatalog;
use App\Core\Support\Clock;
use App\Modules\Auth\Models\User;
use App\Modules\History\HistoryScope;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Dönem raporu ("geçen ayın raporunu hazırla"): seçilen aralıkta ve önceki eşit aralıkta işlem sayıları (İşlem
 * Geçmişi), içerik üretimi (tür başına eklenen / güncellenen, yayımlanan blog yazısı) ve en çok görüntülenen
 * kayıtlar. Model bu sayılardan raporu yazar; beceri yorum yapmaz.
 *
 * Gizlilik: olayların ayrıntısı (payload) ve kaydın adı (`subject_label`; talepte kişinin adı olabilir) gitmez,
 * yalnızca türlere göre sayılar. İşlemler kişinin İşlem Geçmişi'nde göreceğiyle sınırlı (HistoryScope `all`);
 * kullanıcı yoksa (zamanlanmış iş) sınırsız.
 */
final class PeriodReportSkill implements Skill
{
    public const PERIODS = ['last_7_days', 'last_30_days', 'this_week', 'last_week', 'this_month', 'last_month', 'this_year', 'last_year'];

    /** Aralık en çok bu kadar gün (yıllık rapor sığsın, sorgu sınırsız büyümesin). */
    private const MAX_DAYS = 366;

    public function name(): string
    {
        return 'period_report';
    }

    public function title(): string
    {
        return 'Dönem raporu';
    }

    public function description(): string
    {
        return 'Bir dönemin faaliyet raporu için veriler: panelde yapılan işlemlerin sayısı (bölümlere ve işlem türlerine göre, '
            .'önceki eşit dönemle karşılaştırmalı), içerik üretimi (türe göre eklenen ve güncellenen kayıtlar, yayımlanan blog '
            .'yazıları) ve en çok görüntülenen sayfalar. "Geçen ayın raporu", "bu hafta neler yapıldı" gibi isteklerde kullan; '
            .'`period` ya da `from`/`to` ver. Kişisel veri içermez.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'period' => ['type' => 'string', 'enum' => self::PERIODS, 'description' => 'Hazır dönem (varsayılan: last_30_days). `from`/`to` verilirse yok sayılır.'],
                'from' => ['type' => 'string', 'description' => 'Başlangıç günü, YYYY-AA-GG (dahil).'],
                'to' => ['type' => 'string', 'description' => 'Bitiş günü, YYYY-AA-GG (dahil; varsayılan bugün).'],
            ],
            'additionalProperties' => false,
        ];
    }

    public function run(array $input): array
    {
        [$from, $to, $prevFrom, $prevTo] = self::range($input);
        $user = Auth::user();
        $scope = $user instanceof User ? HistoryScope::for($user, HistoryScope::ALL) : null;

        return [
            'range' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'days' => (int) $from->diffInDays($to) + 1],
            'previous_range' => ['from' => $prevFrom->toDateString(), 'to' => $prevTo->toDateString()],
            'activity' => self::activity($scope, $from, $to, $prevFrom, $prevTo),
            'content' => self::content($from, $to, $prevFrom, $prevTo),
            'most_viewed' => self::mostViewed($from, $to),
        ];
    }

    /**
     * Girdiden aralık ve önceki aralık (takvim ayı / yılı ise bir önceki ay / yıl, yoksa eşit uzunlukta önceki günler).
     *
     * @return array{0:Carbon,1:Carbon,2:Carbon,3:Carbon}
     */
    public static function range(array $input): array
    {
        $today = Clock::moment()->startOfDay();
        $custom = isset($input['from']) || isset($input['to']);
        $period = $custom ? 'custom' : (string) ($input['period'] ?? 'last_30_days');

        [$from, $to] = match ($period) {
            'custom' => [self::day($input['from'] ?? null, 'from') ?? $today->copy()->subDays(29), self::day($input['to'] ?? null, 'to') ?? $today->copy()],
            'last_7_days' => [$today->copy()->subDays(6), $today->copy()],
            'last_30_days' => [$today->copy()->subDays(29), $today->copy()],
            'this_week' => [$today->copy()->startOfWeek(), $today->copy()],
            'last_week' => [$today->copy()->subWeek()->startOfWeek(), $today->copy()->subWeek()->endOfWeek()->startOfDay()],
            'this_month' => [$today->copy()->startOfMonth(), $today->copy()],
            'last_month' => [$today->copy()->subMonthNoOverflow()->startOfMonth(), $today->copy()->subMonthNoOverflow()->endOfMonth()->startOfDay()],
            'this_year' => [$today->copy()->startOfYear(), $today->copy()],
            'last_year' => [$today->copy()->subYear()->startOfYear(), $today->copy()->subYear()->endOfYear()->startOfDay()],
            // Seçenekler girdi şemasında (enum); mesaj sabit kalsın (çeviri kataloğu).
            default => throw ValidationException::field('period', 'Geçersiz dönem: last_7_days, last_30_days, this_week, last_week, this_month, last_month, this_year ya da last_year olmalı.'),
        };
        if ($from->gt($to)) {
            throw ValidationException::field('from', 'Başlangıç, bitişten sonra olamaz.');
        }
        if ($from->diffInDays($to) + 1 > self::MAX_DAYS) {
            throw ValidationException::field('from', 'Aralık en çok 366 gün (bir yıl) olabilir.');
        }

        if (in_array($period, ['last_month', 'this_month'], true)) {
            $prevFrom = $from->copy()->subMonthNoOverflow()->startOfMonth();
            $prevTo = $period === 'last_month' ? $prevFrom->copy()->endOfMonth()->startOfDay() : $prevFrom->copy()->addDays(min((int) $from->diffInDays($to), $prevFrom->daysInMonth - 1));
        } elseif (in_array($period, ['last_year', 'this_year'], true)) {
            $prevFrom = $from->copy()->subYear();
            $prevTo = $period === 'last_year' ? $prevFrom->copy()->endOfYear()->startOfDay() : $to->copy()->subYear();
        } else {
            $prevTo = $from->copy()->subDay();
            $prevFrom = $prevTo->copy()->subDays((int) $from->diffInDays($to));
        }

        return [$from, $to, $prevFrom, $prevTo];
    }

    private static function day(mixed $value, string $field): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) || ! checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))) {
            throw ValidationException::field($field, 'Tarih YYYY-AA-GG biçiminde olmalı.');
        }

        return Carbon::createFromFormat('Y-m-d', $value, Clock::moment()->getTimezone())->startOfDay();
    }

    /** `created_at` aralığı: bitiş günü dahil (saatli sütunda da). */
    private static function between(Builder $query, string $column, Carbon $from, Carbon $to): Builder
    {
        return $query->where($column, '>=', $from->format('Y-m-d 00:00:00'))->where($column, '<', $to->copy()->addDay()->format('Y-m-d 00:00:00'));
    }

    private static function events(?HistoryScope $scope): Builder
    {
        $query = DB::table('events as t');
        if ($scope && ($sql = $scope->sql('t'))) {
            $query->whereRaw($sql[0], $sql[1]);
        }

        return $query;
    }

    private static function activity(?HistoryScope $scope, Carbon $from, Carbon $to, Carbon $prevFrom, Carbon $prevTo): array
    {
        $current = static fn () => self::between(self::events($scope), 't.created_at', $from, $to);

        $groups = [];
        foreach ($current()->groupBy('t.group_key')->selectRaw('t.group_key as g, count(*) as n')->orderByDesc('n')->get() as $r) {
            $groups[] = ['group' => (string) $r->g, 'label' => EventGroups::label((string) $r->g), 'count' => (int) $r->n];
        }
        $types = [];
        foreach ($current()->groupBy('t.event_type')->selectRaw('t.event_type as e, count(*) as n')->orderByDesc('n')->orderBy('t.event_type')->limit(25)->get() as $r) {
            $types[] = ['type' => (string) $r->e, 'label' => EventCatalog::title((string) $r->e), 'count' => (int) $r->n];
        }

        return [
            'total' => $current()->count(),
            'previous_total' => self::between(self::events($scope), 't.created_at', $prevFrom, $prevTo)->count(),
            'active_users' => (int) $current()->whereNotNull('t.user_id')->distinct()->count('t.user_id'),
            'by_group' => $groups,
            'by_type' => $types,
            'scope' => $scope === null || $scope->groups === null ? 'all' : 'limited',
        ];
    }

    private static function content(Carbon $from, Carbon $to, Carbon $prevFrom, Carbon $prevTo): array
    {
        $out = [];
        foreach (Types::all() as $type) {
            $base = static fn () => DB::table('contents')->where('type', $type->postType())->whereNull('deleted_at');
            $created = self::between($base(), 'created_at', $from, $to)->count();
            $row = [
                'type' => $type->name(),
                'label' => MessageCatalog::text($type->labels()[0]),
                'created' => $created,
                'previous_created' => self::between($base(), 'created_at', $prevFrom, $prevTo)->count(),
                'updated' => self::between($base(), 'updated_at', $from, $to)->where('created_at', '<', $from->format('Y-m-d 00:00:00'))->count(),
                'published_total' => $base()->where('status', 'publish')->count(),
            ];
            if ($row['created'] + $row['previous_created'] + $row['updated'] + $row['published_total'] > 0) {
                $out[] = $row;
            }
        }

        $blog = null;
        if (isset(Types::editable()['posts'])) {
            $published = static fn () => DB::table('posts')->where('status', 'publish')->whereNull('deleted_at');
            $blog = [
                'published' => self::between($published(), 'published_at', $from, $to)->count(),
                'previous_published' => self::between($published(), 'published_at', $prevFrom, $prevTo)->count(),
            ];
        }

        return ['types' => $out, 'blog' => $blog];
    }

    /** @return list<array{title:string,type:string,views:int}> */
    private static function mostViewed(Carbon $from, Carbon $to): array
    {
        $labels = [];
        foreach (Types::all() as $type) {
            $labels[$type->postType()] = MessageCatalog::text($type->labels()[1]);
        }
        $rows = DB::table('content_stats')->join('contents', 'contents.id', '=', 'content_stats.content_id')
            ->whereNull('contents.deleted_at')
            ->where('content_stats.day', '>=', $from->toDateString())
            ->where('content_stats.day', '<', $to->copy()->addDay()->toDateString())
            ->groupBy('contents.id', 'contents.title', 'contents.type')
            ->selectRaw('contents.title as title, contents.type as type, sum(content_stats.views) as views')
            ->orderByDesc('views')->orderBy('contents.id')->limit(10)->get();

        return $rows->map(static fn ($r) => [
            'title' => (string) $r->title,
            'type' => $labels[(string) $r->type] ?? (string) $r->type,
            'views' => (int) $r->views,
        ])->all();
    }
}
