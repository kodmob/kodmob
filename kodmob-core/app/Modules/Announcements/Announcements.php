<?php

namespace App\Modules\Announcements;

use App\Core\Database\Sql;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Http\CursorQuery;
use App\Core\Http\CursorResult;
use App\Core\Http\Field;
use App\Core\Http\ListQuery;
use App\Core\Http\ListResult;
use App\Core\Http\Schema;
use App\Core\Http\UiLanguage;
use App\Core\Push\SendPush;
use App\Core\Support\Clock;
use App\Modules\Account\AppUrl;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Duyurular (6.0, K39): sistemin yayını, kişilerin içeriği değil. Yönetimde yazılır (`km_manage_announcements`), app'te
 * giriş yapmış herkes okur; kapatınca bir daha çıkmaz (kişi başına okundu kaydı).
 *
 *   Announcements::forManage()                 yönetimin listesi (zamanlanan ve biten dahil, okunma sayısıyla)
 *   Announcements::save($id, $input, $author)  yeni ya da düzenleme
 *   Announcements::forUser($userId, $cursor)   kişinin yayındaki duyuruları (sabitlenen üstte, imleçle) ve okunmamış sayısı
 *   Announcements::markRead($userId, $ids)     okundu (yoksa yayındakilerin hepsi)
 *   Announcements::announceDue()               yayına giren duyurunun anlık bildirimi (kaydedince ve beş dakikada bir)
 */
final class Announcements
{
    private const LIMIT = 100;

    public static function schema(): Schema
    {
        return Schema::object([
            'title' => Field::string('Başlık en az 3, en çok 160 karakter olmalı.')->min(3)->max(160)->describe('Duyurunun başlığı.'),
            'body' => Field::string('Duyurunun metnini yazın (en çok 5000 karakter).')->multiline()->min(3)->max(5000)->describe('Düz metin; satır sonları korunur.'),
            'link' => Field::string('Bağlantı / ile başlayan bir adres ya da https:// ile başlayan tam adres olmalı.')->optional()->max(500)
                ->pattern('#^(/(?![/\\\\])|https://)\S*$#')->describe('İsteğe bağlı bağlantı: sitenin adresi (/…) ya da https:// ile tam adres.'),
            'pinned' => Field::boolean()->default(false)->describe('App\'teki Duyurular listesinde üstte tutulur.'),
            'starts_at' => Field::string('Yayın zamanını seçin.')->optional()->pattern('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2})?$/')
                ->describe('Yayın zamanı (site saati); boşsa yeni duyuru hemen yayında, düzenlemede değişmez.'),
            'ends_at' => Field::string('Bitiş tarihini seçin.')->optional()->pattern('/^\d{4}-\d{2}-\d{2}$/')->describe('Son gün (dahil); boşsa süresiz.'),
        ]);
    }

    /** Yönetim listesi, sayfalı (yeniden eskiye; `q` başlıkta). */
    public static function forManage(?ListQuery $query = null): array
    {
        $query ??= new ListQuery(1, self::LIMIT);
        $query->assertSortable(['starts_at']);
        $base = DB::table('announcements as a');
        if ($query->search !== '') {
            $base->whereRaw(Sql::like('a.title'), [Sql::pattern($query->search)]);
        }
        $total = (clone $base)->count();
        $reads = DB::table('announcement_reads')->selectRaw('announcement_id, COUNT(*) as c')->groupBy('announcement_id');
        $rows = $base->leftJoinSub($reads, 'r', 'r.announcement_id', '=', 'a.id')
            ->leftJoin('users as u', 'u.id', '=', 'a.author_id')
            ->orderBy('a.starts_at', $query->sort === null ? 'desc' : $query->order)->orderByDesc('a.id')
            ->limit($query->perPage)->offset($query->offset())
            ->get(['a.*', 'r.c as reads', 'u.display_name as author']);

        return (new ListResult($rows->map(static fn ($row) => self::present($row) + [
            'status' => self::status($row),
            'reads' => (int) ($row->reads ?? 0),
            'author' => (string) ($row->author ?? ''),
            'announced' => $row->announced_at !== null,
        ])->all(), $total, $query))->toArray();
    }

    /**
     * @param  array<string,mixed>  $input
     * @return array<string,mixed>
     */
    public static function save(?int $id, array $input, int $authorId): array
    {
        $current = $id !== null ? self::find($id) : null;
        [$clean, $errors] = self::schema()->check($input);
        $starts = $clean['starts_at'] !== '' ? self::moment((string) $clean['starts_at']) : ($current->starts_at ?? Clock::now());
        $ends = $clean['ends_at'] !== '' ? (string) $clean['ends_at'] : null;
        if (! isset($errors['ends_at']) && $ends !== null && $ends < substr((string) $starts, 0, 10)) {
            $errors['ends_at'] = 'Bitiş tarihi yayından önce olamaz.';
        }
        if ($errors !== []) {
            throw ValidationException::fields($errors);
        }

        $now = Clock::now();
        $data = [
            'title' => $clean['title'],
            'body' => $clean['body'],
            'link' => $clean['link'] !== '' ? $clean['link'] : null,
            'pinned' => (bool) $clean['pinned'],
            'starts_at' => $starts,
            'ends_at' => $ends,
            'updated_at' => $now,
        ];
        if ($current !== null) {
            DB::table('announcements')->where('id', $id)->update($data);
        } else {
            $id = (int) DB::table('announcements')->insertGetId($data + ['author_id' => $authorId, 'created_at' => $now]);
            // Yazan kendi duyurusunu okumuş sayılır (app'te ona açılmaz).
            DB::table('announcement_reads')->insertOrIgnore(['announcement_id' => $id, 'user_id' => $authorId, 'read_at' => $now]);
        }
        self::announceDue();

        return self::present(self::find($id));
    }

    public static function delete(int $id): string
    {
        $title = (string) self::find($id)->title;
        DB::table('announcements')->where('id', $id)->delete();

        return $title;
    }

    /**
     * Kişinin yayındaki duyuruları: sabitlenen üstte, yeniden eskiye, imleçle (CursorResult). `popup`: açılır pencereyle
     * gösterilecek (okunmamış, hesabı açıldıktan sonra yayınlanmış; yeni hesaba eski duyurular pencereyle çıkmaz, listede
     * okunmamış durur); `$popup` yalnızca onları getirir (kabuğun penceresi). `unread` hepsinin okunmamış sayısı.
     *
     * @return array{items:list<array<string,mixed>>,next:?string,unread:int}
     */
    public static function forUser(int $userId, ?CursorQuery $cursor = null, bool $popup = false): array
    {
        $joined = (string) DB::table('users')->where('id', $userId)->value('created_at');
        $query = self::live()
            ->leftJoin('announcement_reads as r', static fn ($j) => $j->on('r.announcement_id', '=', 'a.id')->where('r.user_id', '=', $userId))
            ->select(['a.*', 'r.read_at']);
        if ($popup) {
            $query->whereNull('r.read_at')->where('a.starts_at', '>=', $joined);
        }
        $feed = CursorResult::fromQuery($query, $cursor ?? new CursorQuery, ['a.pinned' => 'desc', 'a.starts_at' => 'desc', 'a.id' => 'desc'],
            static fn ($row) => self::present($row) + [
                'read' => $row->read_at !== null,
                'popup' => $row->read_at === null && (string) $row->starts_at >= $joined,
            ]);

        return $feed + ['unread' => self::unread($userId)];
    }

    /** Kişinin okumadığı yayındaki duyuruların sayısı. */
    public static function unread(int $userId): int
    {
        return self::live()
            ->whereNotExists(static fn ($q) => $q->from('announcement_reads as r')->whereColumn('r.announcement_id', 'a.id')->where('r.user_id', $userId))
            ->count();
    }

    /**
     * Okundu: verilen duyurular (yoksa yayındakilerin hepsi). Yayında olmayan işaretlenmez.
     *
     * @param  list<int>|null  $ids
     */
    public static function markRead(int $userId, ?array $ids = null): int
    {
        $query = self::live();
        if ($ids !== null) {
            $query->whereIn('a.id', $ids);
        }
        $now = Clock::now();
        foreach ($query->pluck('a.id') as $id) {
            DB::table('announcement_reads')->insertOrIgnore(['announcement_id' => (int) $id, 'user_id' => $userId, 'read_at' => $now]);
        }

        return self::unread($userId);
    }

    /**
     * Yayına girmiş ama anlık bildirimi gitmemiş duyurular: anlık bildirimi açık her kişiye (yazan ve okumuş olan hariç),
     * dokununca app'in Duyurular sayfası. Duyuru bir kez bildirilir (`announced_at`). Gönderilen duyuru sayısı döner.
     */
    public static function announceDue(): int
    {
        $due = self::live()->whereNull('a.announced_at')->orderBy('a.id')->get(['a.id', 'a.title', 'a.body', 'a.author_id']);
        if ($due->isEmpty()) {
            return 0;
        }
        DB::table('announcements')->whereIn('id', $due->pluck('id'))->update(['announced_at' => Clock::now()]);
        $owners = DB::table('push_subscriptions as p')->join('users as u', 'u.id', '=', 'p.owner_id')
            ->where('p.owner_type', 'user')->where('u.status', 'active')->distinct()->pluck('p.owner_id')->map('intval')->all();
        foreach ($due as $row) {
            $read = DB::table('announcement_reads')->where('announcement_id', $row->id)->pluck('user_id')->map('intval')->all();
            foreach (array_diff($owners, $read, [(int) $row->author_id]) as $userId) {
                SendPush::to('user', $userId, [
                    'title' => mb_substr((string) $row->title, 0, 120),
                    'body' => mb_substr(str_replace("\n", ' ', (string) $row->body), 0, 240),
                    'url' => AppUrl::to('announcements', UiLanguage::of($userId)),
                    'tag' => 'km-announcement-'.$row->id,
                ]);
            }
        }

        return $due->count();
    }

    /** Yayındaki duyurular: yayın zamanı gelmiş, bitiş günü geçmemiş. */
    private static function live(): Builder
    {
        $today = Clock::today();

        return DB::table('announcements as a')->where('a.starts_at', '<=', Clock::now())
            ->where(static fn ($q) => $q->whereNull('a.ends_at')->orWhere('a.ends_at', '>=', $today));
    }

    private static function find(int $id): object
    {
        return DB::table('announcements')->where('id', $id)->first() ?? throw NotFoundException::for('announcement', $id, 'Duyuru bulunamadı.');
    }

    private static function moment(string $value): string
    {
        $value = str_replace('T', ' ', $value);

        return strlen($value) === 16 ? $value.':00' : $value;
    }

    private static function status(object $row): string
    {
        if ((string) $row->starts_at > Clock::now()) {
            return 'scheduled';
        }

        return $row->ends_at !== null && substr((string) $row->ends_at, 0, 10) < Clock::today() ? 'ended' : 'live';
    }

    /** @return array<string,mixed> */
    private static function present(object $row): array
    {
        return [
            'id' => (int) $row->id,
            'title' => (string) $row->title,
            'body' => (string) $row->body,
            'link' => $row->link !== null ? (string) $row->link : null,
            'pinned' => (bool) $row->pinned,
            'starts_at' => Clock::local((string) $row->starts_at),
            'ends_at' => $row->ends_at !== null ? substr((string) $row->ends_at, 0, 10) : null,
            'created_at' => Clock::local((string) $row->created_at),
            'updated_at' => Clock::local((string) $row->updated_at),
        ];
    }
}
