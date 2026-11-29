<?php

namespace App\Modules\Files;

use App\Core\Activity\Activity;
use App\Core\Http\Controller;
use App\Core\Storage\Attachments;
use App\Core\Support\Text;
use App\Modules\Auth\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

/**
 * Dosya ekleri (panel; yetki kaydın kuralından: Attachments::subject):
 *
 *   GET    /admin/attachments/{type}/{id}       kaydın dosyaları + izinli türler, en büyük boyut
 *   POST   /admin/attachments/{type}/{id}       dosya ekle (multipart `file`)
 *   GET    /admin/attachments/file/{aid}        indir (her zaman ek olarak; tarayıcıda çalışmaz)
 *   DELETE /admin/attachments/file/{aid}        sil
 */
final class FilesController extends Controller
{
    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }

    public function index(Request $request, string $type, int $id): array
    {
        Attachments::authorize($this->user($request), $type, $id);

        return ['items' => Attachments::list($type, $id), 'extensions' => Attachments::extensions(), 'max_bytes' => Attachments::maxBytes()];
    }

    public function store(Request $request, string $type, int $id): JsonResponse
    {
        Attachments::authorize($this->user($request), $type, $id, true);
        $item = Attachments::store($this->user($request), $type, $id, $request->file('file'));
        Activity::subject($type, $id);
        Activity::with(['name' => $item['name'], 'size' => $item['size'], 'fields' => []]);

        return $this->created($item);
    }

    public function download(Request $request, int $aid): BinaryFileResponse
    {
        $row = Attachments::find($aid);
        Attachments::authorize($this->user($request), (string) $row['subject_type'], (int) $row['subject_id']);
        $response = new BinaryFileResponse(Attachments::absolute($row), 200, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, (string) $row['name'], Text::fileName((string) $row['name']));

        return $response;
    }

    public function destroy(Request $request, int $aid): array
    {
        $row = Attachments::find($aid);
        Attachments::authorize($this->user($request), (string) $row['subject_type'], (int) $row['subject_id'], true);
        Attachments::delete($row);
        Activity::subject((string) $row['subject_type'], (int) $row['subject_id']);
        Activity::with(['name' => $row['name'], 'fields' => []]);

        return ['deleted' => true];
    }
}
