/**
 * Paketin çalışma anında gelen sayfası (yönetimde panel/runtime-pages.js, app'te app/runtime-pages.js; 6.0, K63):
 * şablonun çizilmesi ve ikon başvuruları, iki yüzeyde aynı.
 *
 * Kabukta `<div x-km-runtime="r.view">`: şablon yalnızca sayfa değişince çizilir. `x-html` rota nesnesi her değiştiğinde
 * (sekme, sorgu) şablonu baştan yazar, bileşeni (sekme, açık pencere, yazılan form) sıfırlardı.
 */

/** `x-km-runtime` yönergesi; `template(view)` görünümün yüklenmiş şablonu. */
export function registerRuntimeView(Alpine, template) {
    Alpine.directive('km-runtime', (el, { expression }, { effect, evaluateLater }) => {
        const view = evaluateLater(expression);
        let shown = null;
        effect(() => view((key) => {
            if (key === shown) return;
            shown = key;
            Alpine.mutateDom(() => {
                [...el.children].forEach((child) => Alpine.destroyTree(child));
                el.innerHTML = template(key);
                el._x_ignoreSelf = true;
                Alpine.initTree(el);
                delete el._x_ignoreSelf;
            });
        }));
    });
}

/**
 * İkon başvuruları: derlemede ikon seti ayrı dosyadır (`<html data-icons>`; vite/plugins.js iconSprite) ve çatının
 * şablonlarındaki `#i-…` oraya çevrilir. Modül şablonu çalışma anında gelir: aynı çeviri burada (Alpine ifadesindeki
 * `'#i-' + …` dahil). Geliştirmede set sayfaya gömülü, adres boş: başvuru olduğu gibi kalır.
 */
export function withIcons(markup, base = typeof document !== 'undefined' ? document.documentElement.dataset.icons || '' : '') {
    return base ? markup.replace(/(["'])#i-/g, `$1${base}#i-`) : markup;
}

/** Modülün dışa açtığı işlevler (Alpine bileşenleri). */
export function componentsOf(module) {
    return Object.fromEntries(Object.entries(module).filter(([, value]) => typeof value === 'function'));
}
