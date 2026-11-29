<?php

namespace App\Modules\Content\Transfer;

use App\Core\Support\Clock;
use App\Core\Support\Options;
use App\Modules\Seo\Services\PageMeta;
use App\Modules\Seo\Services\SeoConfig;
use Illuminate\Support\Facades\DB;

/** SEO: sayfa düzenlemeleri (rota + dil), robots kuralları ve yönlendirmeler (eski adres). */
final class SeoUnit extends Unit
{
    public function key(): string
    {
        return 'seo';
    }

    public function label(): string
    {
        return 'SEO (sayfa düzenlemeleri, robots, yönlendirmeler)';
    }

    public function rows(Context $ctx): array
    {
        $rows = [];
        foreach (PageMeta::all() as $route => $locales) {
            foreach ((array) $locales as $locale => $meta) {
                $meta = (array) $meta;
                $meta['image_id'] = $ctx->mediaRef((int) $meta['image_id']);
                $rows['page|'.$route.'|'.$locale] = $meta;
            }
        }
        $rows['robots'] = ['value' => (string) Options::get(SeoConfig::ROBOTS_OPTION, '')];
        foreach (DB::table('seo_redirects')->orderBy('position')->orderBy('id')->get() as $r) {
            $rows['redirect|'.$r->source] = ['target' => (string) $r->target, 'code' => (int) $r->code, 'is_regex' => (bool) $r->is_regex, 'active' => (bool) $r->active, 'note' => (string) $r->note];
        }

        return $rows;
    }

    public function write(string $key, array $row, bool $exists, Context $ctx): void
    {
        if ($key === 'robots') {
            Options::set(SeoConfig::ROBOTS_OPTION, (string) ($row['value'] ?? ''));

            return;
        }
        [$kind, $a, $b] = array_pad(explode('|', $key, 3), 3, '');
        if ($kind === 'page') {
            $pages = PageMeta::all();
            $pages[$a][$b] = ['image_id' => $ctx->mediaId((string) ($row['image_id'] ?? ''))] + $row;
            Options::set(PageMeta::OPTION, $pages);
        } elseif ($kind === 'redirect') {
            $source = substr($key, strlen('redirect|'));
            $values = ['target' => (string) ($row['target'] ?? ''), 'code' => (int) ($row['code'] ?? 301), 'is_regex' => (bool) ($row['is_regex'] ?? false),
                'active' => (bool) ($row['active'] ?? true), 'note' => (string) ($row['note'] ?? '')];
            if (DB::table('seo_redirects')->where('source', $source)->exists()) {
                DB::table('seo_redirects')->where('source', $source)->update($values);
            } else {
                DB::table('seo_redirects')->insert($values + ['source' => $source, 'position' => (int) DB::table('seo_redirects')->max('position') + 1, 'created_at' => Clock::now()]);
            }
        }
    }
}
