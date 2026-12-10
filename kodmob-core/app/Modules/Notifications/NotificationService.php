<?php

namespace App\Modules\Notifications;

use App\Core\Database\Paged;
use App\Core\Http\MessageCatalog;
use App\Core\Http\Translatable;
use App\Core\Http\UiLanguage;
use App\Core\Modules;
use App\Core\Push\PushSubscriptions;
use App\Core\Push\SendPush;
use App\Core\Security\Roles;
use App\Core\Support\Clock;
use App\Core\Support\PanelUrl;
use App\Core\Support\Text;
use App\Modules\Account\AppUrl;
use App\Modules\Live\PulseFile;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Bildirimler, kullanıcı başına (her kullanıcının kendi okundu durumu). İki zil (6.0, K56; yüzey `surface` sütununda):
 *
 * - `notifyCapable()`: işin yetkisi olanlara sistem bildirimi, **yönetimin** zilinde (`manage`).
 * - `create()`: kişiye gönderilen kişisel bildirim, **app'in** zilinde (`app`).
 *
 * Gönderen yüzey seçmez; liste, sayı, "hepsini okundu say" ve "okunmuşları sil" yüzeye göre (`$surface`; boşsa ikisi,
 * 6.0 öncesi istemciler gibi). Yetkiye gönderilen:
 *
 *     NotificationService::notifyCapable(DomainsModule::USE, 'domains.job_finished',
 *         Translatable::of(<başlığın kalıbı>), Translatable::of(<iletinin kalıbı>, ['count' => 18]),
 *         PanelUrl::to('domains', ['job' => 12]), 'success');
 *
 * Başlık ve ileti kişinin dilinde (6.0, K41): `Translatable` ise Türkçe kalıp ve değerleriyle saklanır (`data`'nın
 * `_text`'i; sütunlarda Türkçesi), zilde okuyanın dilinde, anlık bildirimde alıcınınkinde kurulur. Düz metin olduğu gibi
 * kalır (paketler, eski kayıtlar).
 *
 * Her yazma nabzı (`notification`) dokunur: açık paneller zili hemen günceller.
 */
final class NotificationService
{
    public const KEEP_DAYS = 90;

    private const LIST_LIMIT = 50;

    /** Bildirimin yüzeyi: yönetimin zili ya da app'in zili. */
    public const SURFACES = ['manage', 'app'];

    private const TONES = ['primary', 'success', 'warning', 'danger', 'info', 'neutral'];

    /** `data`'da başlığın ve iletinin kalıbı (Translatable::toArray). */
    private const TEXT = '_text';

    /** Yetkisi olan bütün aktif kullanıcılara, yönetimin zilinde (ör. yeni talep → `km_view_briefs`). */
    public static function notifyCapable(string $capability, string $type, string|Translatable $title, string|Translatable $message = '', string $url = '', string $tone = 'primary', array $data = []): void
    {
        $service = new self;
        $roles = array_keys(array_filter(Roles::all(), static fn (array $r) => in_array($capability, $r['caps'], true)));
        if (! $roles) {
            return;
        }
        foreach (DB::table('users')->whereIn('role', $roles)->where('status', 'active')->pluck('id') as $userId) {
            $service->write((int) $userId, 'manage', $type, $title, $message, $url, $tone, $data);
        }
    }

    /** Kişiye bildirim, app'in zilinde (görev atandı, talebiniz onaylandı…). */
    public function create(int $userId, string $type, string|Translatable $title, string|Translatable $message = '', string $url = '', string $tone = 'primary', array $data = []): int
    {
        return $this->write($userId, 'app', $type, $title, $message, $url, $tone, $data);
    }

    private function write(int $userId, string $surface, string $type, string|Translatable $title, string|Translatable $message, string $url, string $tone, array $data): int
    {
        $text = array_filter(['title' => $title, 'message' => $message], static fn ($t) => $t instanceof Translatable);
        if ($text) {
            $data[self::TEXT] = array_map(static fn (Translatable $t) => $t->toArray(), $text);
        }
        // Sütunlarda Türkçesi (arama, eski istemciler); kişiye okunurken kendi dilinde (present()).
        $in = static fn (string|Translatable $t, string $lang) => $t instanceof Translatable ? $t->render($lang) : $t;
        $message = $in($message, 'tr');
        $id = (int) DB::table('notifications')->insertGetId([
            'user_id' => $userId,
            'surface' => $surface,
            'type' => substr($type, 0, 60),
            'tone' => in_array($tone, self::TONES, true) ? $tone : 'primary',
            'title' => mb_substr($in($title, 'tr'), 0, 190),
            'message' => $message !== '' ? mb_substr($message, 0, 500) : null,
            'url' => $url !== '' ? substr($url, 0, 255) : null,
            'data' => $data ? Text::json($data) : null,
            'is_read' => 0,
            'created_at' => Clock::now(),
        ]);
        PulseFile::touch('notification');
        // Anlık bildirimi açık cihazlara da, alıcının dilinde (kişinin aboneliği yoksa hiçbir şey yapmaz). Bağlantısız
        // bildirim dokununca kendi yüzeyinin Bildirimler sayfasını açar.
        if (PushSubscriptions::has('user', $userId)) {
            $lang = UiLanguage::of($userId);
            SendPush::to('user', $userId, array_filter([
                'title' => mb_substr($in($title, $lang), 0, 120), 'body' => mb_substr($text ? $in($text['message'] ?? $message, $lang) : $message, 0, 240),
                'url' => $url !== '' ? (string) PanelUrl::normalize($url) : self::pageUrl($surface, $lang), 'tag' => 'km-'.$id,
            ], static fn ($v) => $v !== ''));
        }

        return $id;
    }

    /** @return array{items:list<array>,unread:int} */
    public function forUser(int $userId, int $limit = 30, string $surface = ''): array
    {
        $rows = $this->mine($userId, $surface)->orderByDesc('id')->limit(max(1, min(self::LIST_LIMIT, $limit)))->get();

        return [
            'items' => $rows->map(fn ($row) => $this->present((array) $row))->all(),
            'unread' => $this->unread($userId, $surface),
        ];
    }

    /**
     * Bildirimler sayfası: sayfalı, `status` (unread | read) ve `kind` (türün ilk parçası) süzgeçli; türlerin sayısıyla.
     *
     * @return array{items:list<array>,total:int,page:int,per_page:int,pages:int,unread:int,kinds:list<array{key:string,label:string,count:int}>}
     */
    public function page(int $userId, int $page = 1, int $perPage = 20, string $status = '', string $kind = '', string $surface = ''): array
    {
        $perPage = max(1, min(self::LIST_LIMIT, $perPage));
        $page = max(1, $page);
        $query = $this->mine($userId, $surface);
        if ($status === 'unread' || $status === 'read') {
            $query->where('is_read', $status === 'read' ? 1 : 0);
        }
        // Tür adı harf, rakam ve alt çizgi (LIKE'ta kaçış gerekmez; `_` en çok tek karakter eşler).
        if ($kind !== '' && preg_match('/^[a-z0-9_]{1,40}$/', $kind)) {
            $query->where(static fn ($q) => $q->where('type', $kind)->orWhere('type', 'like', $kind.'.%'));
        }
        $paged = Paged::of($query->orderByDesc('id'), $page, $perPage, fn ($row) => $this->present((array) $row));

        $counts = [];
        foreach ($this->mine($userId, $surface)->select('type', DB::raw('count(*) as n'))->groupBy('type')->get() as $row) {
            $key = strtok((string) $row->type, '.') ?: 'other';
            $counts[$key] = ($counts[$key] ?? 0) + (int) $row->n;
        }
        $kinds = [];
        foreach ($counts as $key => $count) {
            $kinds[] = ['key' => $key, 'label' => self::kindLabel($key) ?? MessageCatalog::text((string) (Modules::optional()[$key]->label ?? ucfirst($key))), 'count' => $count];
        }
        // Çok olan önce; eşitse adına göre (veritabanından bağımsız, sabit sıra).
        usort($kinds, static fn ($a, $b) => [$b['count'], $a['key']] <=> [$a['count'], $b['key']]);

        return $paged + ['unread' => $this->unread($userId, $surface), 'kinds' => $kinds];
    }

    public function unread(int $userId, string $surface = ''): int
    {
        return $this->mine($userId, $surface)->where('is_read', 0)->count();
    }

    /** @param list<int>|null $ids null → yüzeyin hepsi */
    public function markRead(int $userId, ?array $ids = null, string $surface = ''): int
    {
        $query = $this->mine($userId, $ids === null ? $surface : '')->where('is_read', 0);
        if ($ids !== null) {
            $ids = array_values(array_filter(array_map('intval', $ids)));
            if (! $ids) {
                return 0;
            }
            $query->whereIn('id', $ids);
        }
        $count = $query->update(['is_read' => 1, 'read_at' => Clock::now()]);
        if ($count > 0) {
            PulseFile::touch('notification');
        }

        return $count;
    }

    /** @param list<int> $ids okunmadı sayılır */
    public function markUnread(int $userId, array $ids): int
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (! $ids) {
            return 0;
        }
        $count = DB::table('notifications')->where('user_id', $userId)->whereIn('id', $ids)->where('is_read', 1)->update(['is_read' => 0, 'read_at' => null]);
        if ($count > 0) {
            PulseFile::touch('notification');
        }

        return $count;
    }

    /**
     * Kişinin bildirimlerini siler: verilen kimlikler ya da (`$ids` null) yüzeyin okunmuşlarının hepsi.
     *
     * @param  list<int>|null  $ids
     */
    public function delete(int $userId, ?array $ids, string $surface = ''): int
    {
        $query = $this->mine($userId, $ids === null ? $surface : '');
        if ($ids === null) {
            $query->where('is_read', 1);
        } else {
            $ids = array_values(array_filter(array_map('intval', $ids)));
            if (! $ids) {
                return 0;
            }
            $query->whereIn('id', $ids);
        }
        $count = $query->delete();
        if ($count > 0) {
            PulseFile::touch('notification');
        }

        return $count;
    }

    /** Günlük: KEEP_DAYS'ten eski bildirimler silinir. */
    public function prune(): int
    {
        return DB::table('notifications')->where('created_at', '<', now()->subDays(self::KEEP_DAYS)->format('Y-m-d H:i:s'))->delete();
    }

    /** Yüzeyin Bildirimler sayfası (anlık bildirimin bağlantısı yoksa; deneme bildirimi). */
    public static function pageUrl(string $surface, ?string $lang = null): string
    {
        return $surface === 'app' ? AppUrl::to('notifications', $lang) : PanelUrl::to('notifications');
    }

    /** Kişinin bildirimleri, yüzey verilmişse yalnızca onunkiler. */
    private function mine(int $userId, string $surface): Builder
    {
        $query = DB::table('notifications')->where('user_id', $userId);

        return in_array($surface, self::SURFACES, true) ? $query->where('surface', $surface) : $query;
    }

    /**
     * Bildirimler sayfasındaki tür süzgecinin adı, isteğin dilinde: türün ilk parçası (`brief.received` → brief). Adı
     * buradan, yoksa türün modülünün adından (`newsletter` → Bülten), o da yoksa türün adıyla.
     */
    private static function kindLabel(string $key): ?string
    {
        return match ($key) {
            'brief' => MessageCatalog::text('Talepler'),
            'seo' => 'SEO',
            'jarvis' => MessageCatalog::text('Domain taraması'),
            'system' => MessageCatalog::text('Sistem'),
            default => null,
        };
    }

    private function present(array $row): array
    {
        $data = $row['data'] ? json_decode($row['data'], true) : null;
        $text = is_array($data) ? (array) ($data[self::TEXT] ?? []) : [];
        if (is_array($data)) {
            unset($data[self::TEXT]);
        }

        return [
            'id' => (int) $row['id'],
            'type' => $row['type'],
            'tone' => $row['tone'],
            // Kalıbıyla saklanan okuyanın dilinde (K41); düz metin olduğu gibi.
            'title' => Translatable::fromArray($text['title'] ?? null)?->render() ?? $row['title'],
            'message' => Translatable::fromArray($text['message'] ?? null)?->render() ?? (string) $row['message'],
            // Eski kayıtlar `#/…` saklıyordu (göç çevirir; kaçan olursa burada).
            'url' => (string) PanelUrl::normalize((string) $row['url']),
            'data' => $data ?: null,
            'is_read' => (bool) $row['is_read'],
            'created_at' => Clock::local($row['created_at']),
        ];
    }
}
