<?php

namespace App\Modules\Blog;

use App\Modules\Content\Transfer\Context;
use App\Modules\Content\Transfer\Unit;
use App\Modules\Seo\Services\SeoMeta;
use Illuminate\Support\Facades\DB;

/** Blog yazıları (aktarım birimi; BlogModule::boot() kaydeder, blog kapalıyken aktarımda yok). Anahtar: `dil:adres`. Kapak, gövdedeki görseller ve yazı SEO'su taşınabilir biçimde. */
final class PostsUnit extends Unit
{
    public function key(): string
    {
        return 'posts';
    }

    public function label(): string
    {
        return 'Blog yazıları';
    }

    public function group(): string
    {
        return 'content';
    }

    public function rows(Context $ctx): array
    {
        $blog = new BlogPosts;
        $rows = [];
        foreach ($blog->all() as $post) {
            $item = $blog->export($post);
            $row = [
                'status' => $item['status'], 'date' => $item['date'], 'title' => $item['title'], 'excerpt' => $item['excerpt'],
                'html' => $ctx->portableHtml((string) $item['html']), 'cover' => $ctx->mediaRef((int) $item['cover']),
                'category' => $item['category'], 'translation_group' => $item['translation_group'], 'source_hash' => $item['source_hash'],
                '_updated' => (string) $post['updated_at'],
            ];
            if ($seo = SeoMeta::export('post', (int) $post['id'])) {
                $seo['image_id'] = $ctx->mediaRef((int) $seo['image_id']);
                $row['seo'] = $seo;
            }
            $rows[$item['locale'].':'.$item['slug']] = $row;
        }

        return $rows;
    }

    public function write(string $key, array $row, bool $exists, Context $ctx): void
    {
        [$locale, $slug] = array_pad(explode(':', $key, 2), 2, '');
        $current = $exists ? (int) DB::table('posts')->whereNull('deleted_at')->where('locale', $locale)->where('slug', $slug)->value('id') : 0;
        $id = (new BlogPosts)->restoreInto($current ?: null, [
            'locale' => $locale, 'slug' => $slug, 'cover' => $ctx->mediaId((string) ($row['cover'] ?? '')),
            'html' => $ctx->restoreHtml((string) ($row['html'] ?? '')),
        ] + $row);
        if (isset($row['seo']) && is_array($row['seo'])) {
            $image = $ctx->mediaId((string) ($row['seo']['image_id'] ?? ''));
            SeoMeta::import('post', $id, ['image_id' => $image] + $row['seo'], [$image => $image]);
        }
    }
}
