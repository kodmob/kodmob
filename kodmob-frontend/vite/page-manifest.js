/**
 * km-manifest.json'un parçaları (i18n-pages.js `manifest()`): sunucunun bastığı metinler ve rota tablosunun satırı.
 * Biçimi kodmob-core okur (SiteManifest, Router, render.php).
 */
import path from 'node:path';
import { normalizePath } from 'vite';

/** Sunucunun bastığı metinler, dil başına. `t`: dilin çevirmeni; `opt`: modüle ya da profile bağlı metin (yoksa boş). */
export function manifestStrings(t, opt, routes) {
    return {
        siteName: t('meta.siteName'),
        titleSuffix: t('meta.titleSuffix'),
        // Logo yazısı (üst bar ve alt bilgi); sunucu panelde değiştirilmişse kabukta değiştirir.
        brand: t('nav.brand'),
        brandSub: t('nav.brandSub'),
        home: t('nav.home'),
        projects: opt('nav.projects'),
        blog: opt('nav.blog'),
        // Kayıt sayfalarının listesi (rotanın `fallback`'i) → menüdeki adı: kırıntı yolu, llms.txt.
        lists: Object.fromEntries([...new Set(routes.filter((r) => r.dynamic).map((r) => r.fallback || 'home'))].map((name) => [name, opt(`nav.${name}`)])),
        blogTitle: `${opt('nav.blog')} · ${t('meta.siteName')}`,
        blogDescription: opt('blog.meta.description'),
        // Sunucunun bastığı metinler (kodmob-core SiteManifest::string).
        description: t('meta.description'),
        toc: opt('post.toc'),
        briefReplySubject: opt('brief.reply.subject'),
        briefReplyBody: opt('brief.reply.body'),
        // Üyenin kaydı: anlık bildirim başlıkları (kodmob-core MembersModule::tell).
        memberApproved: opt('account.push.approved'),
        memberRejected: opt('account.push.rejected'),
        memberExpired: opt('account.push.expired'),
    };
}

/** Rota tablosunun satırı: `p` derlenen sayfa (rota, dil, kabuk dosyası). */
export function manifestRoute(p, { pathFor, listOf, srcDir }) {
    return {
        name: p.route.name,
        locale: p.locale,
        ...(p.route.dynamic ? { pattern: pathFor(p.route, p.locale), dynamic: p.route.dynamic, fallback: p.route.fallback || 'home' } : { path: p.urlPath }),
        // En son denenen kalıp (blok sayfaları `/:slug/`; kodmob-core Router::findLast).
        ...(p.route.last ? { last: true } : {}),
        // Çok parçalı adres (`/:slug/` → hizmet/il/ilçe; kodmob-core Router::routeRegex, Text::path).
        ...(p.route.deep ? { deep: true } : {}),
        // Tek sayfa (app, 6.0): kökün altındaki her adres bu kabuk (kodmob-core Router::find, render.php).
        ...(p.route.spa ? { spa: true } : {}),
        shell: path.posix.relative(normalizePath(srcDir), p.file),
        needs: p.route.needs || [],
        // Sayfalı liste (kodmob-core Router::listed, PageData): sayfa sözcüğü dilin sözlüğünden (`/ilanlar/sayfa/2/`).
        ...(p.route.list && !p.route.dynamic ? { list: listOf(p.route.list, p.locale) } : {}),
        // Rotanın ait olduğu isteğe bağlı modül: projede kapalıysa sayfa 404 (kodmob-core Renderer::moduleOff).
        ...(p.route.module ? { module: p.route.module } : {}),
        // Yasal belge (vite/legal.js; gövdesini sunucu yazar: Site\Legal\LegalSsr).
        ...(p.route.legal ? { legal: p.route.legal } : {}),
        sitemap: !p.route.dynamic && p.route.sitemap !== false,
        ...(p.route.name === 'notFound' ? { status: 404 } : {}),
    };
}
