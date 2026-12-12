<?php

namespace App\Modules\Blog;

use App\Core\Content\ContentIndex;
use App\Core\Content\Locales;
use App\Core\Content\MediaPayload;
use App\Core\Http\ListQuery;
use App\Core\Http\ListResult;
use App\Core\Support\Clock;
use App\Core\Support\SiteManifest;
use App\Core\Support\UserNames;
use App\Modules\Media\MediaLibrary;
use Illuminate\Support\Facades\DB;

/**
 * Blogun panel listesi, sayfalı (BlogPosts::adminPage; `GET /admin/content/posts`, `paged`): **dil grubu başına tek
 * satır** (aynı yazının dilleri dil sütununda). Satırın yazısı kaynak yazı; `locale` süzgecinde o dildeki yazı.
 *
 * Yalnızca hafif sütunlar okunur (gövde, özet yok): "Güncellenmeli" çevirinin `source_hash`'i ile kaynağın
 * `text_hash`'inin karşılaştırmasıdır. Gruplama, süzme ve sayılar bellekte (yazı sayısı yönetilebilir; gövde yok).
 *
 * Süzgeçler: `status` (satırın yazısının durumu, `future` dahil), `locale` (grupta o dil var), `category` (adı),
 * `translation` (`stale` / `missing` / `complete`, yayındaki diller), `q` (gruptaki başlıklar, kategori, yazar).
 * Sıralama: `published_at` (varsayılan, yeniden eskiye), `title`, `modified`, `category`.
 */
final class BlogList
{
    public const SORTS = ['published_at', 'title', 'modified', 'category'];

    private const COLUMNS = ['id', 'locale', 'translation_group', 'source_hash', 'text_hash', 'title', 'category', 'status', 'published_at', 'author_id', 'cover_id', 'updated_at'];

    public static function page(ListQuery $query, ?int $ownerId): ListResult
    {
        $query->assertSortable(self::SORTS);
        $base = DB::table('posts')->whereNull('deleted_at');
        if ($ownerId !== null) {
            $base->where('author_id', $ownerId);
        }
        $posts = $base->orderByDesc('published_at')->orderBy('id')->get(self::COLUMNS)->map(static fn ($r) => (array) $r)->all();
        $posts = self::hashed($posts);
        $categories = SiteManifest::vocab(BlogModule::VOCAB);
        $authors = UserNames::map(array_column($posts, 'author_id'));

        $groups = [];
        foreach ($posts as $post) {
            $groups[BlogPosts::translationKey($post)][Locales::normalize($post['locale'])] ??= $post;
        }
        $active = Locales::active();
        $entries = [];
        foreach ($groups as $key => $group) {
            $source = BlogPosts::sourceOf($group) ?? reset($group);
            $stale = array_filter($group, static fn (array $p) => self::stale($p, $source));
            $words = [];
            foreach ($group as $p) {
                $words[] = $p['title'];
                $words[] = $p['author_id'] ? ($authors[(int) $p['author_id']] ?? '') : '';
            }
            $words[] = $categories[$source['category']] ?? $source['category'];
            $entries[] = [
                'key' => (string) $key,
                'group' => $group,
                'source' => $source,
                'translation' => $stale !== [] ? 'stale' : (array_diff($active, array_keys($group)) !== [] ? 'missing' : 'complete'),
                'text' => ' '.implode(' ', ContentIndex::words(implode(' ', $words), 400, 4000)),
            ];
        }

        $locale = is_string($query->filter('locale')) ? Locales::normalize((string) $query->filter('locale')) : null;
        $status = self::values($query->filter('status'));
        $category = self::values($query->filter('category'));
        $translation = is_string($query->filter('translation')) ? (string) $query->filter('translation') : null;
        $search = ContentIndex::words($query->search);
        $post = static fn (array $e, bool $byLocale = true): array => $byLocale && $locale !== null && isset($e['group'][$locale]) ? $e['group'][$locale] : $e['source'];
        $match = static function (array $e, ?string $skip = null) use ($locale, $status, $category, $translation, $search, $categories, $post): bool {
            if ($skip !== 'locale' && $locale !== null && ! isset($e['group'][$locale])) {
                return false;
            }
            $p = $post($e, $skip !== 'locale');
            if ($skip !== 'status' && $status !== [] && ! in_array(BlogPosts::status($p), $status, true)) {
                return false;
            }
            if ($skip !== 'category' && $category !== [] && ! in_array($categories[$p['category']] ?? $p['category'], $category, true)) {
                return false;
            }
            if ($skip !== 'translation' && $translation !== null && $translation !== '' && $e['translation'] !== $translation) {
                return false;
            }
            foreach ($search as $word) {
                if (! str_contains($e['text'], ' '.$word)) {
                    return false;
                }
            }

            return true;
        };

        $found = array_values(array_filter($entries, static fn (array $e) => $match($e)));
        $sort = $query->sort ?? 'published_at';
        $desc = $query->sort === null || $query->order === 'desc';
        usort($found, static function (array $a, array $b) use ($sort, $desc, $post, $categories): int {
            [$x, $y] = [$post($a), $post($b)];
            $cmp = match ($sort) {
                'title' => strcmp(implode('-', ContentIndex::words((string) $x['title'])), implode('-', ContentIndex::words((string) $y['title']))),
                'modified' => strcmp((string) $x['updated_at'], (string) $y['updated_at']),
                'category' => strcmp((string) ($categories[$x['category']] ?? $x['category']), (string) ($categories[$y['category']] ?? $y['category'])),
                default => strcmp((string) $x['published_at'], (string) $y['published_at']),
            };

            return ($desc ? -$cmp : $cmp) ?: ((int) $y['id'] <=> (int) $x['id']);
        });

        $facets = ['status' => [], 'locale' => [], 'category' => [], 'translation' => []];
        foreach ($entries as $e) {
            if ($match($e, 'status')) {
                $facets['status'][BlogPosts::status($post($e))] = ($facets['status'][BlogPosts::status($post($e))] ?? 0) + 1;
            }
            if ($match($e, 'locale')) {
                foreach (array_keys($e['group']) as $code) {
                    $facets['locale'][$code] = ($facets['locale'][$code] ?? 0) + 1;
                }
            }
            if ($match($e, 'category')) {
                $label = $categories[$post($e)['category']] ?? $post($e)['category'];
                $facets['category'][$label] = ($facets['category'][$label] ?? 0) + 1;
            }
            if ($match($e, 'translation')) {
                $facets['translation'][$e['translation']] = ($facets['translation'][$e['translation']] ?? 0) + 1;
            }
        }

        $slice = array_slice($found, $query->offset(), $query->perPage);
        MediaLibrary::prime(array_map(static fn (array $e) => (int) $post($e)['cover_id'], $slice));

        return new ListResult(
            array_map(static fn (array $e) => self::row($post($e), $e, $authors, $categories), $slice),
            count($found),
            $query,
            [],
            $facets,
        );
    }

    /** Çeviri kaynağına göre eskimiş mi (özeti varsa ve kaynağın bugünkü özetini tutmuyorsa). */
    public static function stale(array $post, ?array $source): bool
    {
        return $source !== null && (int) $source['id'] !== (int) $post['id'] && ! empty($post['source_hash']) && $post['source_hash'] !== $source['text_hash'];
    }

    private static function row(array $post, array $entry, array $authors, array $categories): array
    {
        $group = $entry['group'];
        $source = $entry['source'];
        $locale = Locales::normalize($post['locale']);

        return [
            'id' => (int) $post['id'],
            'status' => BlogPosts::status($post),
            'order' => 0,
            'title' => $post['title'] ?: '(Başlıksız)',
            'subtitle' => ($categories[$post['category']] ?? '').' · '.Clock::carbon($post['published_at'])->locale('tr')->translatedFormat('j M Y'),
            'image' => MediaPayload::shown((int) $post['cover_id'], 'thumbnail'),
            'locales' => [$locale],
            // Dil sütunu: grubun dilleri, her birinin durumu ve kaynağa göre eskimişliği.
            'languages' => array_map(static fn ($code) => [
                'code' => $code, 'id' => (int) $group[$code]['id'], 'status' => BlogPosts::status($group[$code]), 'stale' => self::stale($group[$code], $source),
            ], array_values(array_intersect(Locales::all(), array_keys($group)))),
            'stale' => self::stale($post, $source),
            'translation' => $entry['translation'],
            'group' => $entry['key'],
            'group_title' => (string) ($source['title'] ?? '') ?: '(Başlıksız)',
            'featured' => false,
            'modified' => Clock::atom($post['updated_at']),
            'locale' => $locale,
            'category' => $categories[$post['category']] ?? $post['category'],
            'published_at' => Clock::local($post['published_at']),
            'author' => $post['author_id'] ? ($authors[(int) $post['author_id']] ?? null) : null,
        ];
    }

    /**
     * Özeti olmayan yazı (bu sürümden önce veritabanına doğrudan yazılmış): özeti hesaplanıp yazılır.
     *
     * @param  list<array<string,mixed>>  $posts
     * @return list<array<string,mixed>>
     */
    private static function hashed(array $posts): array
    {
        $missing = array_column(array_filter($posts, static fn (array $p) => empty($p['text_hash'])), 'id');
        if ($missing === []) {
            return $posts;
        }
        $hashes = [];
        foreach (array_chunk($missing, 200) as $part) {
            foreach (DB::table('posts')->whereIn('id', $part)->get(['id', 'title', 'excerpt', 'html']) as $row) {
                $hashes[(int) $row->id] = BlogPosts::textHash((array) $row);
                DB::table('posts')->where('id', $row->id)->update(['text_hash' => $hashes[(int) $row->id]]);
            }
        }

        return array_map(static fn (array $p) => isset($hashes[(int) $p['id']]) ? ['text_hash' => $hashes[(int) $p['id']]] + $p : $p, $posts);
    }

    /** @return list<string> */
    private static function values(string|array|null $value): array
    {
        $list = is_array($value) ? $value : explode(',', (string) $value);

        return array_values(array_filter(array_map('trim', $list), static fn ($v) => $v !== ''));
    }
}
