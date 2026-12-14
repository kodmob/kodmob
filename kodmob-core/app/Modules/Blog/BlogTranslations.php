<?php

namespace App\Modules\Blog;

use App\Core\Content\Locales;
use App\Core\Content\Translations;
use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\ValidationException;
use App\Core\Http\MessageCatalog;
use App\Core\Support\Clock;
use App\Core\Support\HtmlSanitizer;
use App\Core\Support\Text;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Yazının çevirileri: aynı yazının dillerdeki karşılıkları bir çeviri grubudur (translation_group). Çeviri
 * oluşturma, bağlama ve ayırma, grubun kaynağı ve eskiyen çeviriler, site haritasının dil grupları.
 * BlogPosts'un parçası (yöntemleri onun).
 */
trait BlogTranslations
{
    /**
     * "Diller" kutusu: her kayıtlı dil için gruptaki yazı (yoksa id null).
     *
     * @return list<array{code:string,id:?int,title:string,status:?string,current:bool,source:bool,stale:bool}>
     */
    public function translations(array $post): array
    {
        $group = $this->group((string) $post['translation_group']);
        $source = self::sourceOf($group);
        $out = [];
        foreach (Locales::all() as $code) {
            $row = $group[$code] ?? null;
            $out[] = [
                'code' => $code,
                'id' => $row ? (int) $row['id'] : null,
                'title' => $row ? (string) $row['title'] : '',
                'status' => $row ? self::status($row) : null,
                'current' => $row !== null && (int) $row['id'] === (int) $post['id'],
                'source' => $row !== null && $source !== null && (int) $source['id'] === (int) $row['id'],
                'stale' => $row !== null && self::staleIn($row, $group),
            ];
        }

        return $out;
    }

    /**
     * Çeviri oluşturur (taslak): `copy` kaynağın metinleriyle, `empty` yalnızca başlıkla,
     * `ai` verilen çevrilmiş metinlerle (Modules\I18n\ContentTranslator). Kapak ve kategori
     * kaynaktan gelir. Yeni yazının kimliği döner.
     */
    public function createTranslation(int $id, string $locale, string $mode, array $translated = []): int
    {
        $source = $this->get($id);
        if (! Locales::valid($locale)) {
            throw ValidationException::field('locale', 'Geçersiz dil.');
        }
        $group = (string) $source['translation_group'];
        if ($group === '') {
            $group = Translations::newGroup();
            DB::table('posts')->where('id', $id)->update(['translation_group' => $group]);
        }
        $existing = $this->group($group)[$locale] ?? null;
        if ($existing !== null) {
            throw new ConflictException('km_translation_exists', MessageCatalog::format('Bu yazının {language} çevirisi zaten var: "{title}".', ['language' => Locales::labels()[$locale] ?? $locale, 'title' => $existing['title']]), ['id' => (int) $existing['id']]);
        }
        $texts = match ($mode) {
            'copy' => ['title' => $source['title'], 'excerpt' => $source['excerpt'], 'html' => $source['html']],
            'ai' => ['title' => (string) ($translated['title'] ?? ''), 'excerpt' => (string) ($translated['excerpt'] ?? ''), 'html' => (string) ($translated['html'] ?? '')],
            default => ['title' => $source['title'], 'excerpt' => '', 'html' => ''],
        };
        $title = Text::field($texts['title']) ?: (string) $source['title'];
        $sourcePost = self::sourceOf($this->group($group));
        $now = Clock::now();
        $newId = (int) DB::table('posts')->insertGetId([
            'locale' => $locale,
            'translation_group' => $group,
            // Jarvis çevirisi kaynağın bugünkü haline dayanır; kopya ve boş yazı henüz çeviri değildir.
            'source_hash' => $mode === 'ai' && $sourcePost ? self::textHash($sourcePost) : null,
            'slug' => $this->uniqueSlug(Text::slug($title), $locale, 0),
            'title' => $title,
            'excerpt' => Text::textarea($texts['excerpt']),
            'html' => HtmlSanitizer::clean((string) $texts['html']),
            'text_hash' => self::textHash(['title' => $title, 'excerpt' => Text::textarea($texts['excerpt']), 'html' => HtmlSanitizer::clean((string) $texts['html'])]),
            'cover_id' => (int) $source['cover_id'],
            'category' => (string) $source['category'],
            'status' => 'draft',
            'published_at' => $now,
            'author_id' => Auth::id(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->changed($newId);

        return $newId;
    }

    /** Var olan yazıyı bu yazının çeviri grubuna bağlar (o dilde grupta yazı olmamalı). */
    public function link(int $id, int $otherId): void
    {
        $post = $this->get($id);
        $other = $this->get($otherId);
        if ($id === $otherId) {
            throw ValidationException::field('post_id', 'Yazı kendisine bağlanamaz.');
        }
        $group = (string) $post['translation_group'] ?: Translations::newGroup();
        $locale = Locales::normalize($other['locale']);
        $taken = $this->group($group)[$locale] ?? null;
        if ($taken !== null && (int) $taken['id'] !== $otherId) {
            throw new ConflictException('km_translation_exists', MessageCatalog::format('Bu grupta {language} yazı zaten var: "{title}". Önce onu gruptan ayırın.', ['language' => Locales::labels()[$locale] ?? $locale, 'title' => $taken['title']]));
        }
        $before = $this->groupIds([$otherId]);
        DB::table('posts')->whereIn('id', [$id, $otherId])->update(['translation_group' => $group]);
        DB::table('posts')->where('id', $otherId)->update(['source_hash' => null]);
        $this->changed($id, ...$before);
    }

    /**
     * Yazıdaki bağlantıları değiştirir (Seo\Services\LinkChecker). Kaynak yazının bağlantı düzeltmesi
     * çevirileri eskitmez: güncel olan çeviriler güncel kalır.
     *
     * @param  array<string,string>  $map  eski href → yeni href
     */
    public function replaceLinks(int $id, array $map): bool
    {
        $post = $this->get($id);
        $values = ['html' => Translations::swapLinks((string) $post['html'], $map), 'excerpt' => Translations::swapLinks((string) $post['excerpt'], $map)];
        if ($values['html'] === $post['html'] && $values['excerpt'] === $post['excerpt']) {
            return false;
        }
        $source = self::sourceOf($this->group((string) $post['translation_group']));
        DB::table('posts')->where('id', $id)->update($values + ['text_hash' => self::textHash($values + $post), 'updated_at' => Clock::now()]);
        if ($source !== null && (int) $source['id'] === $id) {
            DB::table('posts')->where('translation_group', $post['translation_group'])->where('source_hash', self::textHash($post))
                ->update(['source_hash' => self::textHash($values + $post)]);
        }
        $this->changed($id);

        return true;
    }

    /** Yazıyı çeviri grubundan ayırır (kendi grubunu alır). */
    public function unlink(int $id): void
    {
        $this->get($id);
        $before = $this->groupIds([$id]);
        DB::table('posts')->where('id', $id)->update(['translation_group' => Translations::newGroup(), 'source_hash' => null]);
        $this->changed(...$before);
    }

    /**
     * Sitemap için: çeviri anahtarı → dil → adres.
     *
     * @return array<string,array<string,string>>
     */
    public function translationGroups(): array
    {
        $groups = [];
        foreach ($this->published(null) as $post) {
            $groups[self::translationKey($post)][Locales::normalize($post['locale'])] = $post['slug'];
        }

        return $groups;
    }

    /**
     * Site haritası için: çeviri anahtarı → dil → yazı (id, slug, updated_at, cover_id).
     *
     * @return array<string,array<string,array>>
     */
    public function sitemapGroups(): array
    {
        $groups = [];
        // Gövde (html) okunmaz: site haritası yalnızca adres, tarih ve kapak ister.
        foreach ($this->publishedQuery(null)->get(['id', 'locale', 'slug', 'translation_group', 'updated_at', 'cover_id']) as $row) {
            $post = (array) $row;
            $groups[self::translationKey($post)][Locales::normalize($post['locale'])] = $post;
        }

        return $groups;
    }

    public static function translationKey(array $post): string
    {
        return ! empty($post['translation_group']) ? (string) $post['translation_group'] : 'post-'.$post['id'];
    }

    /** Metinlerin özeti (eskimiş çeviri karşılaştırması). */
    public static function textHash(array $post): string
    {
        return Translations::hash(['title' => (string) ($post['title'] ?? ''), 'excerpt' => (string) ($post['excerpt'] ?? ''), 'html' => (string) ($post['html'] ?? '')]);
    }

    /** Grubun kaynak yazısı: varsayılan dildeki, yoksa ilk yazılan. @param array<string,array> $group */
    public static function sourceOf(array $group): ?array
    {
        $default = Locales::default();
        if (isset($group[$default])) {
            return $group[$default];
        }
        $first = null;
        foreach ($group as $post) {
            $id = (int) ($post['id'] ?? 0) ?: PHP_INT_MAX;
            if ($first === null || $id < ((int) ($first['id'] ?? 0) ?: PHP_INT_MAX)) {
                $first = $post;
            }
        }

        return $first;
    }

    /** Yazı, grubunun kaynağına göre eskimiş mi (özeti varsa ve tutmuyorsa). */
    public static function staleIn(array $post, array $group): bool
    {
        $source = self::sourceOf($group);

        return $source !== null && (int) $source['id'] !== (int) $post['id'] && ! empty($post['source_hash']) && $post['source_hash'] !== self::textHash($source);
    }

    /** @return array<string,array> grubun yazıları (çöp hariç): dil → satır */
    private function group(string $group): array
    {
        if ($group === '') {
            return [];
        }
        $out = [];
        foreach (DB::table('posts')->whereNull('deleted_at')->where('translation_group', $group)->orderBy('id')->get() as $row) {
            $out[Locales::normalize($row->locale)] ??= (array) $row;
        }

        return $out;
    }

    /** Yeni yazının grubu: çevirisi olduğu yazının grubu, yoksa yeni. */
    private function groupFor(mixed $translationOf): string
    {
        $group = is_numeric($translationOf) ? (string) DB::table('posts')->whereNull('deleted_at')->where('id', (int) $translationOf)->value('translation_group') : '';

        return $group !== '' ? $group : Translations::newGroup();
    }

    /**
     * Kaydedilen yazının kaynak özeti: kaynak yazının kendisinde yok; çeviri yeni yazıldıysa,
     * metni değiştiyse ya da "Güncel say" denildiyse kaynağın bugünkü özeti, değilse önceki.
     */
    private function stampSource(?array $post, array $values, array $group, bool $current): ?string
    {
        $self = ['id' => $post['id'] ?? 0] + $values + ($post ?? []);
        foreach ($group as $code => $row) {
            if ((int) $row['id'] === (int) $self['id']) {
                unset($group[$code]);
            }
        }
        $group[$values['locale']] = $self;
        $source = self::sourceOf($group);
        // Kaydedilen yazı grubun kaynağıysa özeti yok.
        if ($source === null || $source === $self) {
            return null;
        }
        $changed = $post === null || self::textHash($post) !== self::textHash($values) || $current || empty($post['source_hash']);

        return $changed ? self::textHash($source) : (string) $post['source_hash'];
    }

    /**
     * Verilen yazıların çeviri grupları (anahtar → dil → adres), yalnızca yayındaki çevirileriyle: bütün yazıları
     * okumadan (translationGroups'un bu yazılarla sınırlı hali).
     *
     * @param  list<array>  $posts
     * @return array<string,array<string,string>>
     */
    private function groupsOf(array $posts): array
    {
        $groups = [];
        $wanted = [];
        foreach ($posts as $post) {
            if (empty($post['translation_group'])) {
                $groups[self::translationKey($post)][Locales::normalize($post['locale'])] = $post['slug'];
            } else {
                $wanted[(string) $post['translation_group']] = true;
            }
        }
        foreach (array_chunk(array_keys($wanted), 500) as $part) {
            foreach ($this->publishedQuery(null)->whereIn('translation_group', $part)->get(['id', 'locale', 'slug', 'translation_group']) as $row) {
                $groups[(string) $row->translation_group][Locales::normalize((string) $row->locale)] = (string) $row->slug;
            }
        }

        return $groups;
    }

    /**
     * Yazılar ve aynı çeviri grubundaki yazılar.
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    private function groupIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $groups = DB::table('posts')->whereIn('id', $ids)->whereNotNull('translation_group')->pluck('translation_group')->all();
        $members = $groups ? DB::table('posts')->whereIn('translation_group', $groups)->pluck('id')->map(fn ($id) => (int) $id)->all() : [];

        return array_values(array_unique([...$ids, ...$members]));
    }
}
