<?php

namespace App\Modules\Media;

use App\Core\Activity\Activity;
use App\Core\Content\ContentScope;
use App\Core\Content\Locales;
use App\Core\Content\MediaPayload;
use App\Core\Content\PageCache;
use App\Core\Exceptions\DomainException;
use App\Core\Exceptions\ValidationException;
use App\Core\Http\Controller;
use App\Core\Http\ListQuery;
use App\Core\Http\MessageCatalog;
use App\Core\Security\Capability;
use App\Core\Support\Text;
use App\Modules\Auth\Models\User;
use App\Modules\Content\MemberEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Panel görsel kitaplığı. Alt metin her dilde ayrıdır. Kapsam politikası (Core\Content\ContentScope): "herkesin
 * içeriği" yetkisi olmayan kişi yalnızca yüklediği görselleri görür, değiştirir ve temizler.
 *
 *   GET    /media?search=&page=&unused=1   görseller (yeniden eskiye, sayfalı; `used`: bir yerde kullanılıyor)
 *   POST   /media                   yükle (multipart `file`; isteğe bağlı alts[tr|en|de])
 *   POST   /media/url               { url, alts } adresten indir, kitaplığa ekle
 *   PUT    /media/{id}              { alts: { tr, en, de } } alt metinleri (TR zorunlu)
 *   GET    /media/{id}/usage        görselin kullanıldığı yerler (MediaUsage)
 *   DELETE /media/{id}?force=1      sil (dosyalarıyla); kullanılıyorsa `force` olmadan 409 (yerleriyle), `force` ile
 *                                         başvurular bırakılır ve sayfada "resim yok" görseli görünür (MediaUsage::release)
 *   POST   /media/purge             kullanılmayan görselleri sil (bir günden eski, istek başına en çok 200)
 *
 * Yükleme alt metinsiz yapılabilir (sürükle-bırak); panel alt metin
 * yazılmadan görseli seçtirmez, içerik kaydı da alt metinsiz görseli reddeder.
 */
final class MediaController extends Controller
{
    /** Sayfa boyu (rota: `paged:40`). */
    public const PER_PAGE = 40;

    /** Toplu temizlikte bir istekte silinen en çok görsel (paylaşımlı hostingde istek süresi). */
    private const PURGE_MAX = 200;

    public function __construct(private readonly MediaLibrary $library) {}

    public function index(Request $request): array
    {
        $unused = $request->boolean('unused');
        $query = ListQuery::fromRequest($request, self::PER_PAGE);
        // Arama `q` (liste sözleşmesi); eski istemcilerin `search`'ü de okunur.
        $search = $query->search !== '' ? $query->search : Text::field((string) $request->query('search', ''));
        $page = $this->library->page($search, $query->page, $query->perPage, $unused, ContentScope::mediaOwner($request->user()));
        $used = $unused ? [] : MediaUsage::used($page['items']);
        $items = [];
        foreach ($page['items'] as $id) {
            if ($item = MediaPayload::admin($id)) {
                $items[] = $item + ['used' => isset($used[$id]), 'member' => MediaLibrary::find($id)['member_id'] !== null];
            }
        }

        return ['items' => $items, 'total' => $page['total'], 'page' => $query->page, 'per_page' => $query->perPage, 'pages' => $page['pages']];
    }

    public function usage(Request $request, int $id): array
    {
        ContentScope::assertMedia($request->user(), MediaLibrary::find($id));

        return ['places' => MediaUsage::where($id)];
    }

    public function destroy(Request $request, int $id): Response
    {
        $row = MediaLibrary::find($id);
        ContentScope::assertMedia($request->user(), $row);
        if ($places = MediaUsage::where($id)) {
            $first = $places[0]['source'].': '.$places[0]['title'];
            // Görsel yönetimi yetkisi olmayan (kendi görselini silen üye; 4c K79) kullanılan görseli zorla silemez:
            // başkasının kaydında da kullanılıyor olabilir. Önce kaydından kaldırır.
            if (! $request->user()?->can(Capability::MANAGE_MEDIA)) {
                throw new DomainException('km_media_in_use', MessageCatalog::format('Bu görsel kullanılıyor ({place}). Silmek için önce oradan kaldırın.', ['place' => $first]), 409, ['places' => $places]);
            }
            if (! $request->boolean('force')) {
                throw new DomainException('km_media_in_use', count($places) > 1
                    ? MessageCatalog::format('Bu görsel kullanılıyor ({place} ve {count} yer daha). Silinirse oralarda "resim yok" görseli görünür.', ['place' => $first, 'count' => count($places) - 1])
                    : MessageCatalog::format('Bu görsel kullanılıyor ({place}). Silinirse oralarda "resim yok" görseli görünür.', ['place' => $first]), 409, ['places' => $places]);
            }
            MediaUsage::release($id);
            Activity::with(['places' => count($places)]);
        }
        MediaLibrary::delete($id);
        Activity::subject('media', $id, (string) $row['file']);

        return $this->noContent();
    }

    /** Kullanılmayan görseller (bir günden eskiler); kalan varsa panel yeniden çağırır. */
    public function purge(Request $request): array
    {
        $owner = ContentScope::mediaOwner($request->user());
        $result = MediaUsage::purge(self::PURGE_MAX, $owner === null ? null : static fn ($query) => $query->where('user_id', $owner));
        Activity::with(['count' => $result['deleted']]);

        return $result;
    }

    public function upload(Request $request): JsonResponse
    {
        $file = $request->file('file');
        // Görsel yükleme yetkisi olmayan, kendi kayıtlarını giren kişi (K69): kotayla, alt metni tek metin.
        $user = $request->user();
        if ($user instanceof User && ! $user->can(Capability::MANAGE_MEDIA) && $user->can(Capability::SUBMIT_CONTENT)) {
            return $this->created(MemberEntry::upload($user, $file, (string) $request->input('alt', '')));
        }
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
        ContentScope::assertMedia($request->user(), MediaLibrary::find($id));
        $alts = (array) ($this->input($request)['alts'] ?? []);
        $default = Locales::default();
        if (trim((string) ($alts[$default] ?? '')) === '') {
            throw ValidationException::fields(['alts.'.$default => MessageCatalog::format('{language} alt metin gerekli: görselde ne olduğunu kısaca anlatın.', ['language' => Locales::labels()[$default] ?? $default])]);
        }
        MediaPayload::saveAlts($id, $alts);
        PageCache::flush();
        Activity::subject('media', $id, (string) (MediaLibrary::find($id)['file'] ?? ''));

        return MediaPayload::admin($id);
    }
}
