<?php

namespace App\Modules\Content\Transfer;

use App\Modules\Site\Blocks\Layouts;
use App\Modules\Site\Pages\PageType;
use Illuminate\Support\Facades\DB;

/** Sayfa düzeni: bölgelerin yayındaki ve taslak blokları. Blok sayfasının bölgesi (`page.main@<kimlik>`) sayfanın anahtarıyla. */
final class LayoutsUnit extends Unit
{
    public function key(): string
    {
        return 'layouts';
    }

    public function label(): string
    {
        return 'Sayfa düzeni (bloklar)';
    }

    public function rows(Context $ctx): array
    {
        $rows = [];
        foreach (DB::table('page_layouts')->orderBy('zone')->get() as $r) {
            $zone = $this->portableZone((string) $r->zone, $ctx);
            if ($zone === null) {
                continue;
            }
            $map = static fn (?array $blocks) => $blocks === null ? null : Layouts::walkImages($blocks, static fn ($id) => $ctx->mediaRef((int) $id));
            $rows[$zone] = ['published' => $map(Layouts::decode($r->published)), 'draft' => $map(Layouts::decode($r->draft))];
        }

        return $rows;
    }

    public function write(string $key, array $row, bool $exists, Context $ctx): void
    {
        $zone = $key;
        if (preg_match('/^(.+)@(.+)$/', $key, $m)) {
            $id = $ctx->contentId('pages:'.$m[2]);
            if (! $id) {
                return;
            }
            $zone = $m[1].'@'.$id;
        }
        $map = static fn ($blocks) => is_array($blocks) ? Layouts::encode(Layouts::walkImages($blocks, static fn ($ref) => $ctx->mediaId((string) $ref))) : null;
        DB::table('page_layouts')->updateOrInsert(['zone' => $zone], ['published' => $map($row['published'] ?? null), 'draft' => $map($row['draft'] ?? null)]);
    }

    /** `page.main@12` → `page.main@hakkimizda` (sayfanın anahtarı); sayfası yoksa null. */
    private function portableZone(string $zone, Context $ctx): ?string
    {
        if (! preg_match('/^(.+)@(\d+)$/', $zone, $m)) {
            return $zone;
        }
        $ref = $ctx->contentRef((new PageType)->postType(), (int) $m[2]);

        return $ref !== '' ? $m[1].'@'.explode(':', $ref, 2)[1] : null;
    }
}
