<?php

namespace App\Modules\Content\Http;

use App\Core\Activity\Activity;
use App\Core\Content\ContentList;
use App\Core\Content\ContentScope;
use App\Core\Content\ContentType;
use App\Core\Content\EditableContent;
use App\Core\Content\PageCache;
use App\Core\Content\Types;
use App\Core\Database\Sql;
use App\Core\Exceptions\DomainException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Hooks\ProvidesOverview;
use App\Core\Http\Controller;
use App\Core\Http\EditGuard;
use App\Core\Http\Field;
use App\Core\Http\ListQuery;
use App\Core\Http\Schema;
use App\Core\Modules;
use App\Core\Security\Capability;
use App\Core\Setup\Onboarding;
use App\Core\Support\Text;
use App\Modules\Auth\Models\User;
use App\Modules\Blog\BlogPosts;
use App\Modules\Content\MemberEntry;
use App\Modules\I18n\ContentTranslator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * İçerik uçları (6.0, K37): kaynağın adresinde, app ve yönetim aynı uçları çağırır; yetki türün kendisinin, kapsam
 * ContentScope'tan. Eski `/admin/…` adresleri 1.x boyunca takma ad (K68). `{type}`: projects, services, references,
 * posts. Türün yetkisi olmayan, "Kendi kayıtlarını girme" yetkisi olan kişi üye girişli türde (`memberEntry()`) şema,
 * liste, kayıt, ekleme, düzenleme ve silmede kısa formla çalışır (K69; Modules\Content\MemberEntry): gövde
 * `{ status, values }`, dil `?locale=`.
 *
 *   GET    /admin/overview                 sayılar, son değişenler, yeni talepler
 *   GET    /schema/{type}            form şeması
 *   GET    /content/{type}           liste
 *   GET    /content/{type}/new       boş kayıt
 *   GET    /content/{type}/{id}      kayıt
 *   POST   /content/{type}           yeni kayıt → kayıt
 *   PUT    /content/{type}/{id}      güncelle → kayıt
 *   DELETE /content/{type}/{id}      çöpe taşı
 *   POST   /content/{type}/{id}/review  { decision: approve | reject, note } üye kaydının onayı
 *   POST   /content/{type}/order     { ids: [] } sürükle-bırak sırası
 *   GET    /options/{type}           seçim kutusu için [{ value, label }]
 *   POST   /translate/{type}         { from, to, fields } Jarvis ile çeviri (kaydetmez)
 *   POST   /content/posts/{id}/translations  { locale, mode: empty|copy|ai } çeviri yazısı oluştur
 *   POST   /content/posts/{id}/link          { post_id } var olan yazıyı çeviri olarak bağla
 *   POST   /content/posts/{id}/unlink        yazıyı çeviri grubundan ayır
 *   GET    /admin/settings                 ayar tanımları ve değerleri
 */
final class AdminContentController extends Controller
{
    /** İlişki seçicisinin ilk sayfası (aramayla daralır). */
    public const OPTIONS = 50;

    public function schema(Request $request, string $type): array
    {
        $content = $this->type($type, $request, entry: true);
        if ($form = $this->entry($request, $content)) {
            return MemberEntry::schema($this->person($request), $form, MemberEntry::locale($request->query('locale')));
        }

        return $content->schema();
    }

    public function index(Request $request, string $type): array
    {
        $content = $this->type($type, $request, entry: true);
        if ($form = $this->entry($request, $content)) {
            return MemberEntry::page($this->person($request), $form, MemberEntry::locale($request->query('locale')), ListQuery::fromRequest($request))->toArray();
        }

        return ContentScope::page($request->user(), $content, ListQuery::fromRequest($request))->toArray();
    }

    /** Sırala kipi: türün bütün kayıtları sırasıyla, yalnızca başlık ve durum (en çok ContentList::ORDER_MAX). */
    public function orderList(Request $request, string $type): array
    {
        $this->type($type, $request);
        ContentScope::assertAll($request->user());
        $content = Types::get($type) ?? throw NotFoundException::message('Bu içerik sıralanamaz.');

        return ['items' => ContentList::order($content)];
    }

    public function blank(Request $request, string $type): array
    {
        $content = $this->type($type, $request, entry: true);

        return ($form = $this->entry($request, $content)) ? MemberEntry::blank($form) : $content->blankItem();
    }

    public function show(Request $request, string $type, int $id): array
    {
        $content = $this->type($type, $request, entry: true);
        if ($form = $this->entry($request, $content)) {
            return MemberEntry::item($this->person($request), $form, $id, MemberEntry::locale($request->query('locale')));
        }
        ContentScope::assert($request->user(), $content, $id);

        return $content->adminItem($id);
    }

    public function create(Request $request, string $type): JsonResponse
    {
        $content = $this->type($type, $request, entry: true);
        if ($form = $this->entry($request, $content)) {
            return $this->created(MemberEntry::save($this->person($request), $form, null, $request->all(), MemberEntry::locale($request->query('locale'))));
        }
        $input = $this->publishGuard($request, $type, null, $this->input($request));
        $id = $content->save(null, $input);
        ContentScope::claim($request->user(), $content, $id);
        $item = $content->adminItem($id);
        $this->activity($type, 'created', $id, $item);

        return $this->created($item);
    }

    public function update(Request $request, string $type, int $id): array
    {
        $content = $this->type($type, $request, entry: true);
        if ($form = $this->entry($request, $content)) {
            return MemberEntry::save($this->person($request), $form, $id, $request->all(), MemberEntry::locale($request->query('locale')));
        }
        ContentScope::assert($request->user(), $content, $id);
        // Çakışma koruması: panel açtığı sürümü If-Match ile gönderir; arada başkası kaydettiyse 412 (Core\Http\EditGuard).
        if ($request->hasHeader('If-Match')) {
            EditGuard::assertFresh($request, $content->adminItem($id)['modified'] ?? null, $content->recordKind(), $id);
        }
        $input = $this->publishGuard($request, $type, $id, $this->input($request));
        $id = $content->save($id, $input);
        $item = $content->adminItem($id);
        $this->activity($type, 'updated', $id, $item);

        return $item;
    }

    /** Üye kaydının onayı: { decision: approve | reject, note } (yayınlama yetkisiyle). */
    public function review(Request $request, string $type, int $id): array
    {
        $content = Types::get($type);
        if ($content === null || $content->memberEntry() === null) {
            throw NotFoundException::message('Bu türde onay yok.');
        }
        $this->own($request, $type, $id);
        if (! $request->user()->can(Capability::PUBLISH_CONTENT)) {
            throw new DomainException('km_forbidden', 'Onaylamak için yayınlama yetkisi gerekir.', 403, ['capability' => Capability::PUBLISH_CONTENT]);
        }
        $body = self::reviewSchema()->validate($this->input($request));
        $record = $content->review($id, $body['decision'] === 'approve', (string) $body['note']);
        Activity::type('content.reviewed');
        Activity::subject($content->recordKind(), $id, Text::stripTags((string) DB::table('contents')->where('id', $id)->value('title')));
        Activity::with(['approved' => $body['decision'] === 'approve', 'label' => $content->labels()[1], 'note' => mb_substr((string) $body['note'], 0, 120)]);

        return $content->adminItem($record->id);
    }

    public static function reviewSchema(): Schema
    {
        return Schema::object([
            'decision' => Field::enum(static fn () => ['approve', 'reject'], 'Onay ya da ret seçin.')->describe('approve: yayına al (süre yeniden başlar), reject: reddet.'),
            'note' => Field::string()->optional()->max(500)->multiline()->default('')->describe('Ret gerekçesi; üyeye gösterilir.'),
        ]);
    }

    public function delete(Request $request, string $type, int $id): Response
    {
        $content = $this->type($type, $request, entry: true);
        if ($form = $this->entry($request, $content)) {
            // Kişi kendi kaydını siler (Silinenler'e; silme yetkisi aranmaz, K69).
            MemberEntry::delete($this->person($request), $form, $id);

            return $this->noContent();
        }
        ContentScope::assert($request->user(), $content, $id);
        if (! $request->user()->can(Capability::DELETE_CONTENT)) {
            throw new DomainException('km_forbidden', 'İçerik silme yetkiniz yok.', 403, ['capability' => Capability::DELETE_CONTENT]);
        }
        $content->delete($id);
        $this->activity($type, 'deleted', $id, []);

        return $this->noContent();
    }

    public function order(Request $request, string $type): Response
    {
        $this->type($type, $request);
        ContentScope::assertAll($request->user());
        $content = Types::get($type) ?? throw NotFoundException::message('Bu içerik sıralanamaz.');
        $ids = (array) ($this->input($request)['ids'] ?? []);
        $content->reorder($ids);
        Activity::type('content.reordered');
        Activity::subject($content->recordKind(), 0, $content->labels()[0]);
        Activity::with(['label' => $content->labels()[0], 'count' => count($ids), 'fields' => []]);

        return $this->noContent();
    }

    /**
     * İlişki seçicisi: başka türün kaydı da seçilir (türün yetkisi istenmez). Kapsam: "herkesin içeriği" yetkisi
     * yoksa yayındaki kayıtlar ve kişinin kendi kayıtları; başkasının taslağı görünmez. Sınırlı: başlığa göre aranır
     * (`q`), ilk OPTIONS kayıt; `more` daha fazlası olduğunu söyler. `ids` (virgüllü): seçili kayıtlar her zaman listede.
     */
    public function options(Request $request, string $type): array
    {
        $content = $this->type($type);
        $posts = $content instanceof BlogPosts;
        $base = DB::table($posts ? 'posts' : 'contents')->whereNull('deleted_at');
        if (! $posts) {
            $base->where('type', $content instanceof ContentType ? $content->postType() : $content->name());
        }
        if (! ContentScope::all($user = $request->user())) {
            $uid = (int) $user?->getAuthIdentifier();
            $base->where(static fn ($w) => $posts
                ? $w->where('status', 'publish')->orWhere('author_id', $uid)
                : $w->where('status', 'publish')->orWhere(static fn ($o) => $o->where('owner_type', 'user')->where('owner_id', $uid)));
        }
        $found = clone $base;
        $q = Text::field((string) $request->query('q', ''));
        if ($q !== '') {
            $found->whereRaw(Sql::like('title'), [Sql::pattern($q)]);
        }
        $rows = ($posts ? $found->orderBy('title') : $found->orderBy('position')->orderByDesc('created_at'))->orderByDesc('id')
            ->limit(self::OPTIONS + 1)->get(['id', 'title', 'status'])->all();
        $more = count($rows) > self::OPTIONS;
        $rows = array_slice($rows, 0, self::OPTIONS);
        $ids = array_values(array_diff(array_filter(array_map('intval', explode(',', (string) $request->query('ids', '')))), array_map(static fn ($r) => (int) $r->id, $rows)));
        if ($ids !== []) {
            array_push($rows, ...(clone $base)->whereIn('id', array_slice($ids, 0, self::OPTIONS))->get(['id', 'title', 'status'])->all());
        }

        return ['items' => array_map(static fn ($row) => ['value' => (int) $row->id, 'label' => (string) $row->title ?: '(Başlıksız)', 'status' => (string) $row->status], $rows), 'more' => $more];
    }

    /** Jarvis ile çeviri: formdaki kaynak dil alanları hedef dile çevrilir (kaydedilmez). */
    public function translate(Request $request, string $type): array
    {
        $this->type($type, $request);
        ContentTranslator::ensureAvailable();
        $in = $this->input($request);

        return ['fields' => (new ContentTranslator)->translate((array) ($in['fields'] ?? []), (string) ($in['from'] ?? ''), (string) ($in['to'] ?? ''))];
    }

    /** Blog: yazının bir dildeki çevirisini oluşturur (taslak). */
    public function createPostTranslation(Request $request, int $id): JsonResponse
    {
        $this->own($request, 'posts', $id);
        $in = $this->input($request);
        $locale = (string) ($in['locale'] ?? '');
        $mode = in_array($in['mode'] ?? '', ['copy', 'ai'], true) ? (string) $in['mode'] : 'empty';
        $posts = new BlogPosts;
        $translated = [];
        if ($mode === 'ai') {
            ContentTranslator::ensureAvailable();
            $source = $posts->adminItem($id);
            $translated = (new ContentTranslator)->translate(
                array_filter(['title' => $source['title'], 'excerpt' => $source['excerpt'], 'html' => $source['html']], static fn ($v) => $v !== ''),
                (string) $source['locale'],
                $locale
            );
        }
        $newId = $posts->createTranslation($id, $locale, $mode, $translated);
        $item = $posts->adminItem($newId);
        Activity::type('post.translation_created');
        Activity::subject('post', $newId, Text::stripTags((string) $item['title']));
        Activity::with(['locale' => $locale, 'mode' => $mode, 'source' => $id]);

        return $this->created(['id' => $newId, 'item' => $item]);
    }

    /** Blog: var olan yazıyı bu yazının çevirisi olarak bağlar. */
    public function linkPost(Request $request, int $id): array
    {
        $this->own($request, 'posts', $id);
        $other = (int) ($this->input($request)['post_id'] ?? 0);
        $this->own($request, 'posts', $other);
        $posts = new BlogPosts;
        $posts->link($id, $other);
        Activity::type('post.translation_linked');
        Activity::subject('post', $other, Text::stripTags((string) DB::table('posts')->where('id', $other)->value('title')));
        Activity::with(['source' => $id]);

        return $posts->adminItem($id);
    }

    /** Blog: yazıyı çeviri grubundan ayırır. */
    public function unlinkPost(Request $request, int $id): array
    {
        $this->own($request, 'posts', $id);
        $posts = new BlogPosts;
        $posts->unlink($id);
        Activity::type('post.translation_unlinked');
        Activity::subject('post', $id, Text::stripTags((string) DB::table('posts')->where('id', $id)->value('title')));

        return $posts->adminItem($id);
    }

    public function overview(Request $request): array
    {
        $types = Types::editable();
        $counts = [];
        $recent = [];
        foreach ($types as $name => $type) {
            // Genel bakış da kişinin kapsamında: kendi kayıtları ya da hepsi (ContentScope).
            $rows = ContentScope::list($request->user(), $type);
            $counts[$name] = [
                'total' => count($rows),
                'published' => count(array_filter($rows, static fn ($r) => $r['status'] === 'publish')),
                'draft' => count(array_filter($rows, static fn ($r) => $r['status'] === 'draft')),
            ];
            foreach ($rows as $row) {
                $recent[] = ['type' => $name] + array_intersect_key($row, array_flip(['id', 'title', 'status', 'image', 'modified']));
            }
        }
        usort($recent, static fn ($a, $b) => strcmp((string) $b['modified'], (string) $a['modified']));

        $can = static fn (string $cap) => (bool) $request->user()?->can($cap);
        // Modüllerin bölümleri (ProvidesOverview; ör. Talepler'in yeni talep sayısı ve son talepleri).
        $modules = array_merge([], ...array_map(static fn (ProvidesOverview $module) => $module->overview($can), Modules::with(ProvidesOverview::class)));

        return $modules + [
            'counts' => $counts,
            'recent' => array_slice($recent, 0, 6),
            'cache' => PageCache::count(),
            // Sıradaki adımlar (modüllerin `steps()`'i; kişinin yetkisine göre).
            'steps' => Onboarding::for($can),
        ];
    }

    /** İçerik türü; kullanıcının o türü düzenleme yetkisi yoksa 403. */
    /** Tür ve kayıt kişinin kapsamında mı (başkasının kaydı yokmuş gibi, 404). */
    private function own(Request $request, string $type, int $id): EditableContent
    {
        $content = $this->type($type, $request);
        ContentScope::assert($request->user(), $content, $id);

        return $content;
    }

    /**
     * İçerik türü; kişinin o türü düzenleme yetkisi yoksa 403. `entry`: uç kısa formu da bilir, üye girişli türde
     * "Kendi kayıtlarını girme" yetkisi yeterli (K69).
     */
    private function type(string $name, ?Request $request = null, bool $entry = false): EditableContent
    {
        $content = Types::editable()[$name] ?? throw NotFoundException::message('Bilinmeyen içerik türü.');
        if ($request && ! $request->user()->can($content->capability()) && ! ($entry && MemberEntry::opens($this->person($request), $content))) {
            throw new DomainException('km_forbidden', 'Bu içeriği düzenleme yetkiniz yok.', 403, ['capability' => $content->capability()]);
        }

        return $content;
    }

    /** Kişi bu türde kısa formla çalışıyorsa tür (türün yetkisi yok, üye girişi açık; MemberEntry), yoksa null. */
    private function entry(Request $request, EditableContent $content): ?ContentType
    {
        return $content instanceof ContentType && MemberEntry::opens($this->person($request), $content) ? $content : null;
    }

    private function person(Request $request): User
    {
        $user = $request->user();

        return $user instanceof User ? $user : throw new DomainException('km_unauthenticated', 'Oturumunuz kapanmış. Lütfen yeniden giriş yapın.', 401);
    }

    /**
     * Yayınlama yetkisi (`km_publish_content`) yoksa yeni kayıt taslak kalır,
     * var olan kaydın yayın durumu değişmez (Yazar yazar, Editör yayınlar). Aynısı dil başına:
     * dillerin yayın durumu değişmez, yeni eklenen dil taslak gelir.
     */
    private function publishGuard(Request $request, string $type, ?int $id, array $input): array
    {
        if ($request->user()->can(Capability::PUBLISH_CONTENT)) {
            return $input;
        }
        $current = $id ? DB::table($type === 'posts' ? 'posts' : 'contents')->where('id', $id)->value('status') : null;
        $input['status'] = $current ?: 'draft';
        $content = Types::get($type);
        if ($content !== null && is_array($input['locales'] ?? null)) {
            $before = $id && ($record = $content->find($id)) ? $content->languages($record->data) : [];
            foreach (array_keys($input['locales']) as $code) {
                if (is_array($input['locales'][$code])) {
                    $input['locales'][$code]['status'] = $before[$code]['status'] ?? 'draft';
                }
            }
        }

        return $input;
    }

    private function activity(string $type, string $action, int $id, array $item): void
    {
        $kind = $this->type($type)->recordKind();
        $title = (string) DB::table($type === 'posts' ? 'posts' : 'contents')->where('id', $id)->value('title');
        Activity::type("{$kind}.{$action}");
        Activity::subject($kind, $id, Text::stripTags($title));
        if ($action !== 'deleted') {
            Activity::with(['status' => (string) ($item['status'] ?? '')]);
        }
    }
}
