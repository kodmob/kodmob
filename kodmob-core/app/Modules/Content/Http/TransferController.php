<?php

namespace App\Modules\Content\Http;

use App\Core\Activity\Activity;
use App\Core\Exceptions\ValidationException;
use App\Core\Http\Controller;
use App\Modules\Content\Transfer\Transfer;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Aktarım (`km_manage_backups`; docs/aktarim-raporu.md): seçilen birimlerin dışa aktarılması ve başka sitenin
 * dosyasının birleştirilerek içe aktarılması.
 *
 *   GET  /admin/transfer/units     birimler (grup, kişisel mi, kayıt sayısı)
 *   GET  /admin/transfer/export    ?only[]=…&personal=1 → aktarım dosyası (indirme)
 *   POST /admin/transfer/plan      dosya (`file`) + only[] + personal → plan (yazmaz)
 *   POST /admin/transfer/import    dosya + only[] + personal → uygular (önce anlık yedek)
 */
final class TransferController extends Controller
{
    public function units(): array
    {
        return ['items' => Transfer::catalog()];
    }

    public function export(Request $request): StreamedResponse
    {
        $only = array_values(array_filter(array_map('strval', (array) $request->query('only', []))));
        $package = (new Transfer)->export($only, $request->boolean('personal'));
        Activity::subject('transfer', 0, implode(', ', array_keys((array) $package['units'])) ?: 'aktarım');
        Activity::with(['units' => array_map(static fn ($u) => $u['count'], (array) $package['units'])]);
        $name = 'kodmob-aktarim-'.parse_url(url('/'), PHP_URL_HOST).'-'.now()->format('Y-m-d-His').'.json';

        return response()->streamDownload(static function () use ($package) {
            echo json_encode($package, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }, $name, ['Content-Type' => 'application/json']);
    }

    public function plan(Request $request): array
    {
        [$package, $only, $personal] = $this->read($request);

        return (new Transfer)->plan($package, $only, $personal);
    }

    public function import(Request $request): array
    {
        [$package, $only, $personal] = $this->read($request);
        $result = (new Transfer)->import($package, $only, $personal);
        Activity::subject('transfer', 0, (string) ($package['site'] ?? 'aktarım'));
        Activity::with(['units' => array_map(static fn ($c) => $c['add'] + $c['update'], $result['units']), 'fields' => []]);

        return $result;
    }

    /** @return array{0:array,1:list<string>,2:bool} */
    private function read(Request $request): array
    {
        $file = $request->file('file');
        if (! $file || ! $file->isValid()) {
            throw ValidationException::field('file', 'Aktarım dosyasını seçin.');
        }
        $package = Transfer::decode((string) file_get_contents((string) $file->getRealPath()));
        $only = array_values(array_filter(array_map('strval', (array) $request->input('only', []))));

        return [$package, $only, $request->boolean('personal')];
    }
}
