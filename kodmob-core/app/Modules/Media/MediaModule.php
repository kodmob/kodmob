<?php

namespace App\Modules\Media;

use App\Core\Hooks\Boots;
use App\Core\Hooks\ErasesPersonalData;
use App\Core\Hooks\ProvidesPersonalData;
use App\Core\Hooks\ProvidesSettings;
use App\Core\Module;
use App\Core\Settings\SettingDefinition;
use App\Core\Support\PanelUrl;
use Illuminate\Support\Facades\DB;

/**
 * Görseller: yükleme, ara boyutlar (srcset), çok dilli alt metin.
 * Uçlar: MediaController (/admin/media).
 */
final class MediaModule extends Module implements Boots, ErasesPersonalData, ProvidesPersonalData, ProvidesSettings
{
    public const WEBP = 'media.webp';

    public function settings(): array
    {
        return [
            // Sayfa hızı (Core Web Vitals) bir SEO konusu: ayar SEO › Ayarlar › Görseller'de (anahtar değişmedi).
            new SettingDefinition(self::WEBP, 'bool', true, 'Ara boyutları WebP üret', 'SEO',
                'JPEG ve PNG yüklemelerinin küçük boyutları WebP olarak kaydedilir: dosya küçülür, sayfa hızlı açılır (Core Web Vitals). Mevcut görseller etkilenmez.'),
        ];
    }

    public function boot(): void
    {
        // Blog yazılarının kapağı ve metnindeki görseller (çöptekiler de). Blog modülü kapalıyken de yazılar tabloda
        // durur: açılınca görselleri yerinde olsun diye burada.
        MediaUsage::register('posts', static function (): iterable {
            yield from DB::table('posts')->where('cover_id', '>', 0)->pluck('cover_id')->map('intval')->all();
            foreach (DB::table('posts')->where('html', 'like', '%<img%')->select('html')->cursor() as $row) {
                yield from MediaLibrary::idsInHtml((string) $row->html);
            }
        }, static function (int $id): array {
            $out = [];
            foreach (DB::table('posts')->where('cover_id', $id)->orWhere('html', 'like', '%<img%')->orderByDesc('id')->limit(500)->get(['id', 'title', 'cover_id', 'html', 'deleted_at']) as $post) {
                if ((int) $post->cover_id === $id || in_array($id, MediaLibrary::idsInHtml((string) $post->html), true)) {
                    $out[] = ['source' => 'Blog yazısı', 'title' => (string) $post->title, 'trashed' => $post->deleted_at !== null,
                        'url' => $post->deleted_at === null ? PanelUrl::to('editor', ['type' => 'posts', 'id' => (int) $post->id]) : null];
                }
            }

            return $out;
        });
    }

    /** Kişinin yüklediği görseller (dosya adı, tür, tarih; KVKK, K58). */
    public function personalData(int $userId): array
    {
        return ['media' => DB::table('media')->where('user_id', $userId)->orderBy('id')->get(['path', 'file', 'mime', 'created_at'])
            ->map(static fn ($row) => ['file' => (string) $row->file, 'mime' => (string) $row->mime, 'created_at' => $row->created_at, 'url' => MediaLibrary::url((array) $row, (string) $row->file)])->all()];
    }

    /**
     * Hiçbir yerde kullanılmayan yüklemeleri hemen silinir; başka yerde (çöpteki kaydında, sayfada) kullanılanlar kişiden
     * ayrılır ve kullanılmaz olunca Medya'nın temizliğiyle gider.
     */
    public function erasePersonalData(int $userId): void
    {
        MediaUsage::purge(PHP_INT_MAX, static fn ($query) => $query->where('user_id', $userId), '+1 minute');
        DB::table('media')->where('user_id', $userId)->update(['user_id' => null]);
    }
}
