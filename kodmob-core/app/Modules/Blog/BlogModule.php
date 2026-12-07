<?php

namespace App\Modules\Blog;

use App\Core\Hooks\Boots;
use App\Core\Module;
use App\Modules\Content\Transfer\Transfer;

/**
 * Blog: `posts` tablosu; /panel/'den yazılır (BlogPosts). Her yazı tek dildedir:
 *
 * - Dil (tr/en/de): yazı yalnızca o dilin blogunda çıkar.
 * - Çeviri anahtarı: aynı anahtarı taşıyan yazılar birbirinin çevirisidir;
 *   dil seçici ve hreflang aralarında bağlantı kurar. Boşsa `post-<ID>`.
 * - Kategori: anahtarları ve etiketleri ön yüz sözlüğünde (kodmob-frontend/src/i18n → blog.categories),
 *   sunucuya manifestle gelir (SiteManifest::vocab('blogCategories')).
 */
final class BlogModule extends Module implements Boots
{
    public const VOCAB = 'blogCategories';

    public function boot(): void
    {
        // Aktarım (Sistem Ayarları › Yedekleme › Aktarım): blog yazıları seçilebilir birim.
        Transfer::register('posts', static fn () => new PostsUnit);
    }
}
