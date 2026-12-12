<?php

namespace App\Modules\Notifications;

use App\Core\Http\Controller;
use App\Core\Http\CursorQuery;
use Illuminate\Http\Request;

/**
 * Kişinin kendi bildirimleri (yetki gerekmez; her kullanıcı yalnızca kendisininkini görür). `surface` (manage | app)
 * hangi zilin (6.0, K56): yönetim `manage`, app `app` gönderir; verilmezse ikisi (6.0 öncesi istemciler).
 *
 *   GET  /notifications?surface=app            { items, next, unread } yeniden eskiye, imleçle (zil; `limit`, varsayılan
 *                                              30; "Daha fazla" `?cursor=<next>`); `status` = unread | read, `kind` = türün
 *                                              ilk parçası. `counts=1` (Bildirimler sayfası): ilk dilimde `total` ve `kinds`.
 *   POST /notifications/read       { ids: [1, 2] } ya da { all: true, surface } → { unread }
 *   POST /notifications/unread     { ids: [1, 2], surface } → { unread }
 *   POST /notifications/delete     { ids: [1, 2] } ya da { read: true, surface } (okunmuşların hepsi) → { deleted, unread }
 */
final class NotificationController extends Controller
{
    public function index(Request $request): array
    {
        return (new NotificationService)->feed((int) $request->user()->id, CursorQuery::fromRequest($request, 30),
            (string) $request->query('status', ''), (string) $request->query('kind', ''), self::surface($request->query('surface')), $request->boolean('counts'));
    }

    public function read(Request $request): array
    {
        $body = $this->input($request);
        $service = new NotificationService;
        $userId = (int) $request->user()->id;
        $surface = self::surface($body['surface'] ?? null);
        $service->markRead($userId, ! empty($body['all']) ? null : (array) ($body['ids'] ?? []), $surface);

        return ['unread' => $service->unread($userId, $surface)];
    }

    public function unread(Request $request): array
    {
        $body = $this->input($request);
        $service = new NotificationService;
        $userId = (int) $request->user()->id;
        $service->markUnread($userId, (array) ($body['ids'] ?? []));

        return ['unread' => $service->unread($userId, self::surface($body['surface'] ?? null))];
    }

    public function delete(Request $request): array
    {
        $body = $this->input($request);
        $service = new NotificationService;
        $userId = (int) $request->user()->id;
        $surface = self::surface($body['surface'] ?? null);
        $deleted = $service->delete($userId, ! empty($body['read']) ? null : (array) ($body['ids'] ?? []), $surface);

        return ['deleted' => $deleted, 'unread' => $service->unread($userId, $surface)];
    }

    /** Bilinmeyen yüzey yok sayılır (ikisi). */
    private static function surface(mixed $value): string
    {
        return is_string($value) && in_array($value, NotificationService::SURFACES, true) ? $value : '';
    }
}
