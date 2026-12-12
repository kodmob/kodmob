<?php

namespace App\Modules\Announcements;

use App\Core\Activity\Activity;
use App\Core\Http\Controller;
use App\Core\Http\CursorQuery;
use App\Core\Http\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Duyurular (6.0, K39). Yönetim (`km_manage_announcements`):
 *
 *   GET    /announcements/manage   { items } (zamanlanan ve biten dahil; `status` scheduled | live | ended, `reads`)
 *   POST   /announcements          yeni (Announcements::schema)
 *   PUT    /announcements/{id}     düzenleme
 *   DELETE /announcements/{id}
 *
 * Kişinin kendisi (oturum yeter; app):
 *
 *   GET    /announcements          { items, next, unread } (yayındakiler, imleçle; `read`, `popup`); `popup=1`: yalnızca
 *                                   açılır pencerede çıkacaklar
 *   POST   /announcements/read     { ids: [1, 2] } ya da { all: true } → { unread }
 */
final class AnnouncementsController extends Controller
{
    public function manage(Request $request): array
    {
        return Announcements::forManage(ListQuery::fromRequest($request, 50));
    }

    public function store(Request $request): JsonResponse
    {
        $row = Announcements::save(null, $this->input($request), (int) $request->user()->id);
        Activity::subject('announcement', $row['id'], $row['title']);

        return $this->created($row);
    }

    public function update(Request $request, int $id): array
    {
        $row = Announcements::save($id, $this->input($request), (int) $request->user()->id);
        Activity::subject('announcement', $row['id'], $row['title']);

        return $row;
    }

    public function destroy(int $id): Response
    {
        Activity::subject('announcement', $id, Announcements::delete($id));

        return $this->noContent();
    }

    public function index(Request $request): array
    {
        return Announcements::forUser((int) $request->user()->id, CursorQuery::fromRequest($request), $request->boolean('popup'));
    }

    public function read(Request $request): array
    {
        $body = $this->input($request);
        $ids = ! empty($body['all']) ? null : array_values(array_filter(array_map('intval', (array) ($body['ids'] ?? [])), static fn (int $id) => $id > 0));

        return ['unread' => Announcements::markRead((int) $request->user()->id, $ids)];
    }
}
