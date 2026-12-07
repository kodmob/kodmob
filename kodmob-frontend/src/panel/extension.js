/**
 * Panel uzantı noktası: projenin panel.js'i (profil klasöründe) çatının panel dosyalarına dokunmadan
 * içerik türleri (`TYPES`) ve özel sayfalar (`PAGES`) ekler. Bu dosya profil takma adı gerektirmez:
 * derleme (vite.config.js → km-manifest `panel`) ve Node testleri de açar; tarayıcıda profile.js okur.
 */

/**
 * Çatının panel içerik türleri: blog ve blok sayfaları (yan menüde İçerik bölümünün sekmeleri). Paketlerin türleri
 * (Mağaza'nın ürünleri gibi) sunucudan gelir (runtime-pages.js `runtimeTypes`). Modülü kapalı olan türün yetkisi
 * yoktur, menüde görünmez. `menu: false`: menüde değil, Tüm İşlemler'de (blok
 * sayfaları Sayfa düzenleyiciden açılır). `blocks`: içeriği Sayfa düzenleyicide (düzenleyicide bağlantı).
 */
export const FRAMEWORK_TYPES = {
    posts: { label: 'Blog', singular: 'Yazı', icon: 'pencil', orderable: false, newLabel: 'Yeni yazı', record: 'post', can: 'km_manage_posts', slug: 'blog' },
    pages: { label: 'Blok sayfaları', singular: 'Blok sayfası', icon: 'layers', orderable: false, newLabel: 'Yeni sayfa', record: 'page', can: 'km_manage_pages', slug: 'blok-sayfalari', menu: false, blocks: true,
        guide: 'Sayfa düzenleyicide bloklarla kurulan sayfalar (kampanya, etkinlik, hakkımızda…): başlık, adres ve paylaşım bilgisi burada; içeriği Sayfa düzenleyicide.' },
};

/** Projenin türleri önce (menü sırası), paketlerinki ardından, çatınınkiler sonda. */
export const panelTypes = (projectTypes = {}, packageTypes = {}) => ({ ...projectTypes, ...packageTypes, ...FRAMEWORK_TYPES });

/**
 * Projenin özel sayfaları (panel.js `PAGES`), boşlukları doldurulmuş:
 *
 *   { key: 'reports', path: 'raporlar/:tab?', label: 'Raporlar', icon: 'chart', section: 'inbox',
 *     can: 'km_view_reports', guide: 'Turdaki tanıtım.', hint: 'Tüm İşlemler kartındaki açıklama.',
 *     menu: false, load: () => import('./panel/reports.js'), template: 'panel/_reports.njk' }
 *
 * - `key`: sayfa ve görünüm adı: küçük harf, rakam, tire (Hızlı İşlem anahtarı olur; çatının sayfalarıyla çakışamaz) · `path`: adres (routes.js söz dizimi)
 * - `section`: yan menünün bölümü (varsayılan content: İçerik; work: İş yönetimi; inbox, growth, settings); sayfa o bölümde sekme olur ·
 *   `can`: yetki (projenin modülü verir)
 * - `load`: görünümün bileşenleri (modülün dışa açtığı işlevler Alpine'a kaydedilir; şablondaki x-data)
 * - `template`: profil klasöründe Nunjucks şablonu (sayfa açıkken çizilir)
 */
export function projectPages(pages = []) {
    return pages.map((p) => {
        if (!/^[a-z][a-z0-9-]{1,40}$/.test(p?.key || '')) throw new Error(`panel.js PAGES: geçersiz anahtar "${p?.key}"`);
        if (!p.path || !p.template) throw new Error(`panel.js PAGES ${p.key}: path ve template gerekli`);
        return { group: 'project', icon: 'layers', can: null, guide: '', hint: '', ...p };
    });
}
