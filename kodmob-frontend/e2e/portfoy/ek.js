/**
 * Uçtan uca testlerin deneme profili "portföy": başlangıç profili + deneme türlerinin (kodmob-core
 * tests/Support/Portfolio: Projeler, Hizmetler, Referanslar) sayfaları. Profil her koşuda başlangıç profilinden üretilir
 * (e2e/portfoy-profil.mjs → e2e/.e2e/profil): başlangıç profili iki yerde tutulmaz, değişince deneme profili de değişir.
 *
 * Bu klasörde yalnızca ekler: `pages/` (projeler listesi ve proje sayfası), `panel.js` (panel türleri), `i18n/`
 * (sözlüğe derin birleşir) ve aşağıdakiler.
 */

/**
 * Sunucu tarafındaki deneme türleri (KODMOB_E2E_TYPES; config/kodmob.php e2e_types). İlanlar üye girişli tür
 * (tests/Support/Taxonomy/AdType; app'te Kayıtlarım, 6.0 aşama 4b2).
 */
export const TYPES = ['Tests\\Support\\Portfolio\\ProjectType', 'Tests\\Support\\Portfolio\\ServiceType', 'Tests\\Support\\Portfolio\\ReferenceType', 'Tests\\Support\\Taxonomy\\AdType'];

const page = (name) => ({ template: `pages/${name}/index.njk`, script: `pages/${name}/main.js` });

/** Başlangıç profilinin rotalarına, 404'ün önüne eklenenler. */
export const ROUTES = [
    { name: 'projects', paths: { tr: '/projeler/', en: '/projects/' }, ...page('projects'), needs: ['projects'], titleKey: 'projects.meta.title', descriptionKey: 'projects.meta.description' },
    { name: 'project', dynamic: 'project', fallback: 'projects', paths: { tr: '/projeler/:slug/', en: '/projects/:slug/' }, ...page('project'), titleKey: 'nav.projects' },
];

/** Başlangıç profilinin site.config.js `SITE`'ına eklenenler. */
export const SITE = {
    contentTypes: ['projects', 'services', 'references', 'ads'],
    vocab: { projectCategories: 'projects.categories' },
};
