<?php

namespace App\Modules\Media;

use App\Core\Activity\Activity;
use App\Core\Content\Locales;
use App\Core\Content\MediaPayload;
use App\Core\Content\PageCache;
use App\Core\Exceptions\DomainException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Http\Controller;
use App\Core\Support\Text;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Panel görsel kitaplığı — yalnızca yönetici. Alt metin her dilde ayrıdır.
 *
 *   GET    /admin/media?search=&page=&unused=1   görseller (yeniden eskiye, sayfalı; `used`: bir yerde kullanılıyor)
 *   POST   /admin/media                   yükle (multipart `file`; isteğe bağlı alts[tr|en|de])
 *   POST   /admin/media/url               { url, alts } adresten indir, kitaplığa ekle
 *   PUT    /admin/media/{id}              { alts: { tr, en, de } } alt metinleri (TR zorunlu)
 *   GET    /admin/media/{id}/usage        görselin kullanıldığı yerler (MediaUsage)
 *   DELETE /admin/media/{id}?force=1      sil (dosyalarıyla); kullanılıyorsa `force` olmadan 409 (yerleriyle), `force` ile
 *                                         başvurular bırakılır ve sayfada "resim yok" görseli görünür (MediaUsage::release)
 *   POST   /admin/media/purge             kullanılmayan görselleri sil (bir günden eski, istek başına en çok 200)
 *
 * Yükleme alt metinsiz yapılabilir (sürükle-bırak); panel alt metin
 * yazılmadan görseli seçtirmez, içerik kaydı da alt metinsiz görseli reddeder.
 */
final class MediaController extends Controller
{
    private const PER_PAGE = 40;

    /** Toplu temizlikte bir istekte silinen en çok görsel (paylaşımlı hostingde istek süresi). */
    private const PURGE_MAX = 200;

    public function __construct(private readonly MediaLibrary $library) {}

    public function index(Request $request): array
    {
        $unused = $request->boolean('unused');
        $page = $this->library->page(Text::field($request->query('search', '')), max(1, (int) $request->query('page', 1)), self::PER_PAGE, $unused);
        $used = $unused ? [] : MediaUsage::used($page['items']);
        $items = [];
        foreach ($page['items'] as $id) {
            if ($item = MediaPayload::admin($id)) {
                $items[] = $item + ['used' => isset($used[$id]), 'member' => MediaLibrary::find($id)['member_id'] !== null];
            }
        }

        return ['items' => $items, 'total' => $page['total'], 'pages' => $page['pages']];
    }

    public function usage(int $id): array
    {
        if (! MediaLibrary::find($id)) {
            throw NotFoundException::message('Görsel bulunamadı.');
        }

        return ['places' => MediaUsage::where($id)];
    }

    public function destroy(Request $request, int $id): Response
    {
        $row = MediaLibrary::find($id);
        if (! $row) {
            throw NotFoundException::message('Görsel bulunamadı.');
        }
        if ($places = MediaUsage::where($id)) {
            if (! $request->boolean('force')) {
                $first = $places[0]['source'].': '.$places[0]['title'];
                throw new DomainException('km_media_in_use', sprintf('Bu görsel kullanılıyor (%s%s). Silinirse oralarda "resim yok" görseli görünür.', $first, count($places) > 1 ? sprintf(' ve %d yer daha', count($places) - 1) : ''), 409, ['places' => $places]);
            }
            MediaUsage::release($id);
            Activity::with(['places' => count($places)]);
        }
        MediaLibrary::delete($id);
        Activity::subject('media', $id, (string) $row['file']);

        return $this->noContent();
    }

    /** Kullanılmayan görseller (bir günden eskiler); kalan varsa panel yeniden çağırır. */
    public function purge(): array
    {
        $result = MediaUsage::purge(self::PURGE_MAX);
        Activity::with(['count' => $result['deleted']]);

        return $result;
    }

    public function upload(Request $request): JsonResponse
    {
        $file = $request->file('file');
        $id = $this->library->storeUpload($file);
        $alts = (array) $request->input('alts', []);
        if (array_filter($alts)) {
            MediaPayload::saveAlts($id, $alts);
        }
        Activity::subject('media', $id, (string) $file?->getClientOriginalName());
        Activity::with(['fields' => []]);

        return $this->created(MediaPayload::admin($id));
    }

    public function fromUrl(Request $request): JsonResponse
    {
        $body = $this->input($request);
        $url = Text::url($body['url'] ?? '');
        if ($url === '' || str_starts_with($url, '/')) {
            throw ValidationException::field('url', 'Geçerli bir görsel adresi yazın (https://…).');
        }
        $id = $this->library->storeUrl($url);
        if (array_filter((array) ($body['alts'] ?? []))) {
            MediaPayload::saveAlts($id, (array) $body['alts']);
        }
        Activity::subject('media', $id, basename((string) parse_url($url, PHP_URL_PATH)));
        Activity::with(['url' => mb_substr($url, 0, 300), 'fields' => []]);

        return $this->created(MediaPayload::admin($id));
    }

    public function update(Request $request, int $id): array
    {
        if (! MediaLibrary::find($id)) {
            throw NotFoundException::message('Görsel bulunamadı.');
        }
        $alts = (array) ($this->input($request)['alts'] ?? []);
        $default = Locales::default();
        if (trim((string) ($alts[$default] ?? '')) === '') {
            throw ValidationException::fields(['alts.'.$default => sprintf('%s alt metin gerekli: görselde ne olduğunu kısaca anlatın.', Locales::labels()[$default] ?? $default)]);
        }
        MediaPayload::saveAlts($id, $alts);
        PageCache::flush();
        Activity::subject('media', $id, (string) (MediaLibrary::find($id)['file'] ?? ''));

        return MediaPayload::admin($id);
    }
}
