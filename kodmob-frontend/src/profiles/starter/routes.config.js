/**
 * Sitenin sayfa listesi — tek kaynak. Her rota her dil için ayrı bir HTML olarak derlenir; adresi dil öneki +
 * yol (varsayılan dil öneksiz). Çatının rotaları (panel) kodmob-frontend/vite/framework-routes.js'te ayrıca eklenir.
 *
 * - `name`: rota adı; şablonda `url('blog')` ile adres üretilir
 * - `paths`: dil → yol. Bir dil yoksa sayfa o dilde üretilmez.
 * - `dynamic: 'post'`: kayıt sayfası; `:slug` kaydın o dildeki adresidir. Her dilde tek kabuk üretilir.
 * - `needs`: sayfanın içerik ihtiyacı (posts; içerik türü eklenince onun adı). Bkz. kodmob-core Content\PageData.
 * - `list: { type, perPage, terms, facets }`: sayfalı liste (`/ilanlar/sayfa/2/`; `terms` kategori alanıyla
 *   `/ilanlar/meyve/`, adreste süzme `?city=konya&price=1000-5000&sort=-price` önbelleğe girmez). Şablonda
 *   `{% include "ui/pager/pager.njk" %}` (süzme arayüzü `ui/list-filter/list-filter.njk`, arama `?q=`); türün listesi o
 *   sayfanın kayıtlarıdır, `$store.km.list` sayfa bilgisi.
 * - `template` / `script`: bu profilin (yoksa kodmob-frontend/src'nin) şablonu ve giriş modülü
 * - `titleKey` / `descriptionKey`: sözlükteki başlık ve açıklama
 * - `sitemap: false`, `noindex: true`: arama motoru dışı; `data(locale)`: şablona ek veri
 *
 * Yeni sayfa: buraya bir satır, pages/<ad>/index.njk + main.js, sözlükte metinleri.
 */
const page = (name) => ({ template: `pages/${name}/index.njk`, script: `pages/${name}/main.js` });

export const ROUTES = [
    { name: 'home', paths: { tr: '/', en: '/' }, ...page('home'), needs: ['posts'], titleKey: 'home.meta.title', descriptionKey: 'home.meta.description' },

    { name: 'blog', paths: { tr: '/blog/', en: '/blog/' }, ...page('blog'), needs: ['posts'], titleKey: 'blog.meta.title', descriptionKey: 'blog.meta.description' },
    { name: 'post', dynamic: 'post', fallback: 'blog', paths: { tr: '/blog/:slug/', en: '/blog/:slug/' }, ...page('post'), titleKey: 'nav.blog' },

    { name: 'contact', paths: { tr: '/iletisim/', en: '/contact/' }, ...page('contact'), titleKey: 'contact.meta.title', descriptionKey: 'contact.meta.description' },


    { name: 'notFound', paths: { tr: '/404.html', en: '/404.html' }, ...page('404'), titleKey: 'notFound.title', sitemap: false, noindex: true },
];
