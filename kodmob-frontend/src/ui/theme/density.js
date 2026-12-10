import { t } from '../../shell/i18n.js';
/**
 * Panelin yoğunluğu: `comfortable` (rahat; dokunmatiğe uygun büyük alanlar) ya da `compact` (sık; masaüstü programı
 * ölçüsü: küçük satır ve alanlar, sistem yazı tipi, tam genişlik; styles/panel/compact.css).
 *
 * Projenin varsayılanı derlemede <html data-density>'ye yazılır (profilin site.config.js `panel.density`); kişi
 * kullanıcı menüsünden değiştirirse `km_density` (localStorage) onu ezer. `applyStoredDensity()` panelin giriş
 * dosyasında en başta çağrılır (ilk çizime en yakın an; CSP satır içi betiğe kapalı).
 */
const KEY = 'km_density';
export const DENSITIES = ['comfortable', 'compact'];

const root = () => document.documentElement;

/** Derlemenin yazdığı varsayılan (ilk değer; kişinin seçimi yazılmadan önce saklanır). */
function projectDefault() {
    const el = root();
    el.dataset.densityDefault ??= DENSITIES.includes(el.dataset.density) ? el.dataset.density : 'comfortable';
    return el.dataset.densityDefault;
}

function read() {
    try {
        const value = localStorage.getItem(KEY);
        if (DENSITIES.includes(value)) return value;
    } catch {
        /* depolama kapalı: projenin varsayılanı */
    }
    return projectDefault();
}

function apply(density) {
    projectDefault();
    root().dataset.density = density;
}

export function applyStoredDensity() {
    apply(read());
}

export function kmDensity() {
    return {
        density: read(),

        /** Sık ↔ rahat; projenin varsayılanına dönen seçim saklanmaz (proje değiştirirse kişiye de geçer). */
        toggle() {
            this.density = this.density === 'compact' ? 'comfortable' : 'compact';
            try {
                if (this.density === projectDefault()) localStorage.removeItem(KEY);
                else localStorage.setItem(KEY, this.density);
            } catch {
                /* depolama kapalı: yalnızca bu sayfada geçerli */
            }
            apply(this.density);
        },

        get label() {
            return this.density === 'compact' ? t('ui.densityCompact') : t('ui.densityComfortable');
        },
    };
}
