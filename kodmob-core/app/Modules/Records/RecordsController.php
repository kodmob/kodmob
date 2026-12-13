<?php

namespace App\Modules\Records;

use App\Core\Activity\Activity;
use App\Core\Content\ContentScope;
use App\Core\Content\ContentType;
use App\Core\Content\Types;
use App\Core\Database\Sql;
use App\Core\Exceptions\DomainException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Http\Controller;
use App\Core\Http\ListQuery;
use App\Core\Http\ListResult;
use App\Core\Http\MessageCatalog;
use App\Core\Records\RecordKinds;
use App\Core\Security\Capability;
use App\Core\Support\Clock;
use App\Core\Support\UserNames;
use App\Modules\Blog\BlogPosts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Genel "Sil" ve "Silinenler" (panelde
 * ui/records/records.js ve ortak tablo kullanır):
 *
 *   GET  /records/plan?type=&id=       silme penceresi: başlık, engeller, notlar, kalıcı mı
 *   POST /records/hide { type, id }    sil (içerik çöpe gider; talep kalıcı silinir)
 *   POST /records/restore { type, id } geri yükle
 *   GET  /records/hidden?type=         bu türün silinen kayıtları
 *
 * Yetki türe göredir: içerik silmek `km_delete_content` + türün düzenleme yetkisi; modülün kayıt türü (Core\Records\
 * RecordKinds; ör. talep) kendi silme yetkisi ve kalıcı silmesiyle. Silinenler ve geri yükleme `km_restore_records`.
 */
final class RecordsController extends Controller
{
    /**
     * tür => [etiket, tablo, yönetim yetkisi, kalıcı mı]. İçerik türleri kayıttan (Types), modüllerin kayıt türleri
     * RecordKinds'ten (kalıcı silinir).
     *
     * @return array<string,array{0:string,1:string,2:string,3:bool}>
     */
    private static function types(): array
    {
        $types = [];
        foreach (Types::editable() as $content) {
            $types[$content->recordKind()] = [$content->labels()[1], $content instanceof ContentType ? 'contents' : 'posts', $content->capability(), false];
        }
        foreach (RecordKinds::all() as $kind => $def) {
            if ($def['purge'] !== null) {
                $types[$kind] ??= [$def['label'], $def['table'], $def['view'], true];
            }
        }

        return $types;
    }

    public function plan(Request $request): array
    {
        [$type, $id] = $this->target($request->query());
        $this->authorizeHide($request, $type);
        $row = $this->row($type, $id, false);
        [$label, , , $permanent] = self::types()[$type];
        $notes = [];
        if ($type === 'post' && ! empty($row['translation_group'])) {
            $others = DB::table('posts')->where('translation_group', $row['translation_group'])->where('id', '<>', $id)->whereNull('deleted_at')->count();
            if ($others) {
                $notes[] = MessageCatalog::format('Diğer dillerdeki {count} çevirisi silinmez.', ['count' => $others]);
            }
        }
        if (Types::byKind($type) !== null && ($row['status'] ?? '') === 'publish') {
            $notes[] = MessageCatalog::text('Sitede yayından kalkar.');
        }
        if ($permanent && ($note = RecordKinds::get($type)['note'] ?? '') !== '') {
            $notes[] = $note;
        }

        return [
            'type' => $type,
            'id' => $id,
            'title' => $this->title($type, $row) ?: MessageCatalog::text($label)." #{$id}",
            'blockers' => [],
            'groups' => [],
            'options' => [],
            'notes' => $notes,
            'permanent' => $permanent,
        ];
    }

    public function hide(Request $request): array
    {
        [$type, $id] = $this->target($this->input($request));
        $this->authorizeHide($request, $type);
        $row = $this->row($type, $id, false);
        // Kapsam (ContentScope): "herkesin içeriği" yetkisi yoksa yalnızca kendi kaydı; başkasınınki yokmuş gibi (404).
        if (RecordKinds::get($type) === null) {
            ContentScope::assert($request->user(), $this->handler($type), $id);
        }
        $title = $this->title($type, $row);

        if (($kind = RecordKinds::get($type)) !== null && $kind['purge'] !== null) {
            ($kind['purge'])($id); // olayı (ör. brief.deleted) modülün servisi yazar
            Activity::skip();

            return ['permanent' => true, 'linked' => 0, 'message' => $kind['deleted']];
        }
        $this->handler($type)->delete($id);
        Activity::type($type.'.deleted');
        Activity::subject($type, $id, $title);

        return ['permanent' => false, 'linked' => 0];
    }

    public function restore(Request $request): array
    {
        [$type, $id] = $this->target($this->input($request));
        if (self::types()[$type][3]) {
            throw new DomainException('km_record_permanent', 'Bu kayıt kalıcı silinir; geri yüklenemez.', 409);
        }
        $row = $this->row($type, $id, true);
        if (! $this->handler($type)->untrash($id)) {
            throw NotFoundException::message('Silinen kayıt bulunamadı.');
        }
        Activity::type('records.restored');
        Activity::subject($type, $id, $this->title($type, $row));
        Activity::with(['type_label' => self::types()[$type][0]]);

        return ['restored' => true];
    }

    public function hidden(Request $request): array
    {
        $type = $this->type((string) $request->query('type'));
        $list = ListQuery::fromRequest($request, 50);
        $list->assertSortable(['hidden_at']);
        if (self::types()[$type][3]) {
            return (new ListResult([], 0, $list))->toArray();
        }
        $query = DB::table(self::types()[$type][1])->whereNotNull('deleted_at');
        if (self::types()[$type][1] === 'contents') {
            $query->where('type', $this->handler($type)->postType());
        }
        if ($list->search !== '') {
            $query->whereRaw(Sql::like(RecordKinds::get($type)['title'] ?? 'title'), [Sql::pattern($list->search)]);
        }
        $total = (clone $query)->count();
        $rows = $query->orderBy('deleted_at', $list->sort === null ? 'desc' : $list->order)->orderByDesc('id')
            ->limit($list->perPage)->offset($list->offset())->get()->map(fn ($r) => (array) $r)->all();
        $names = UserNames::map(array_column($rows, 'deleted_by'));

        return (new ListResult(array_map(fn (array $r) => [
            'id' => (int) $r['id'],
            'object_type' => $type,
            'object_id' => (int) $r['id'],
            'label' => $this->title($type, $r),
            'hidden_at' => Clock::local((string) $r['deleted_at']),
            'hidden_by_name' => $r['deleted_by'] ? ($names[(int) $r['deleted_by']] ?? null) : null,
            'linked' => 0,
        ], $rows), $total, $list))->toArray();
    }

    // ------------------------------------------------------------ yardımcılar

    /** @return array{0:string,1:int} */
    private function target(array $input): array
    {
        $id = (int) ($input['id'] ?? 0);
        if ($id <= 0) {
            throw NotFoundException::message('Kayıt belirtilmedi.');
        }

        return [$this->type((string) ($input['type'] ?? '')), $id];
    }

    private function type(string $type): string
    {
        // Panel adresindeki tür (projects) de kabul edilir → kayıt türü (project).
        $type = (Types::editable()[$type] ?? null)?->recordKind() ?? RecordKinds::resolve($type);
        if (! isset(self::types()[$type])) {
            throw NotFoundException::message('Bu tür kayıt silinemez.');
        }

        return $type;
    }

    private function authorizeHide(Request $request, string $type): void
    {
        $user = $request->user();
        $kind = RecordKinds::get($type);
        $capability = $kind !== null ? $kind['delete'] : Capability::DELETE_CONTENT;
        $allowed = $kind !== null ? $user->can($capability) : $user->can(Capability::DELETE_CONTENT) && $user->can(self::types()[$type][2]);
        if (! $allowed) {
            throw new DomainException('km_forbidden', 'Bu kaydı silme yetkiniz yok.', 403, ['capability' => $capability]);
        }
    }

    /** @return array<string,mixed> */
    private function row(string $type, int $id, bool $deleted): array
    {
        [$label, $table] = self::types()[$type];
        $query = DB::table($table)->where('id', $id);
        if ($table === 'contents') {
            $query->where('type', $this->handler($type)->postType());
        }
        if (RecordKinds::get($type) === null) {
            $deleted ? $query->whereNotNull('deleted_at') : $query->whereNull('deleted_at');
        }
        $row = $query->first();
        if (! $row) {
            throw NotFoundException::message($deleted
                ? MessageCatalog::format('Silinen {type} bulunamadı.', ['type' => MessageCatalog::text($label)])
                : MessageCatalog::format('{type} bulunamadı. Silinmiş olabilir.', ['type' => MessageCatalog::text($label)]));
        }

        return (array) $row;
    }

    private function title(string $type, array $row): string
    {
        return (string) ($row[RecordKinds::get($type)['title'] ?? 'title'] ?? '');
    }

    /** Çöp kutusu işi (sil, geri al, tür adı) yalnızca çatının içerik türlerinde; paketin kendi türü 404. */
    private function handler(string $type): ContentType|BlogPosts
    {
        $content = Types::byKind($type);

        return $content instanceof ContentType || $content instanceof BlogPosts ? $content : throw NotFoundException::message('Bu tür kayıt silinemez.');
    }
}
