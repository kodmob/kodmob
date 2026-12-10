/**
 * Kılavuz'un rehberleri ve okuyucusu (6.0, K20, K90): yönetimin ve app'in Kılavuz'u aynı görünüm
 * (pages/panel/_guide-body.njk), her biri kendi yüzeyinin rehberleriyle (`surface`). Rehberler
 * `panel/guides/<dil>/<anahtar>.html` parçalarıdır (Türkçe ve İngilizce çatıyla gelir; içe aktarılan panel dilinde
 * İngilizcesi açılır; bölüm kimlikleri ve bağlantılar iki dilde aynı); yalnızca açılınca ayrı dosya olarak iner (`?raw`
 * dinamik içe aktarma) ve bellekte kalır. Rehberdeki bağlantı adres yazmaz: `<a data-route="seo" data-tab="ai">`
 * yüzeyin adres tablosundan çözülür. `kilavuz/<anahtar>` rehberi doğrudan açar; açıp kapamak adresi değiştirir.
 */
import { toast } from '../ui/toast.js';
import { t, uiLanguage } from './i18n.js';
import { hasRoute, href, navigate } from './nav.js';
import { currentSurface } from '../services/language.js';
import { packageGuides } from './guide-registry.js';

/**
 * Rehberler. `surface`: hangi yüzeyin Kılavuz'u (`manage` varsayılan, `app` ya da ikisi `both`); `can`: görmek için gereken yetkilerden
 * biri ('a|b'); boşsa herkes.
 */
export const GUIDES = [
    {
        key: 'app', surface: 'app', icon: 'smartphone', tone: 'primary', minutes: 4, audience: t('guide.audience.everyone'),
        title: t('guide.g.app.title'),
        summary: t('guide.g.app.summary'),
        load: {
            tr: () => import('../panel/guides/tr/app.html?raw'),
            en: () => import('../panel/guides/en/app.html?raw'),
        },
    },
    {
        key: 'baslangic', icon: 'compass', tone: 'primary', minutes: 7, audience: t('guide.audience.everyone'),
        title: t('guide.g.start.title'),
        summary: t('guide.g.start.summary'),
        load: {
            tr: () => import('../panel/guides/tr/baslangic.html?raw'),
            en: () => import('../panel/guides/en/baslangic.html?raw'),
        },
    },
    {
        key: 'site', icon: 'globe', tone: 'info', minutes: 9, audience: t('guide.audience.editors'), can: 'km_edit_layout|km_manage_languages|km_manage_seo',
        title: t('guide.g.site.title'),
        summary: t('guide.g.site.summary'),
        load: {
            tr: () => import('../panel/guides/tr/site.html?raw'),
            en: () => import('../panel/guides/en/site.html?raw'),
        },
    },
    {
        key: 'jarvis', surface: 'both', icon: 'sparkles', tone: 'success', minutes: 4, audience: t('guide.audience.everyone'), can: 'km_use_jarvis',
        title: t('guide.g.jarvis.title'),
        summary: t('guide.g.jarvis.summary'),
        load: {
            tr: () => import('../panel/guides/tr/jarvis.html?raw'),
            en: () => import('../panel/guides/en/jarvis.html?raw'),
        },
    },
    {
        key: 'yonetim', icon: 'shield-check', tone: 'danger', minutes: 8, audience: t('guide.audience.admin'),
        can: 'km_view_users|km_manage_roles|km_manage_settings|km_manage_ai|km_manage_backups|km_manage_security|km_manage_sites|km_view_health',
        title: t('guide.g.admin.title'),
        summary: t('guide.g.admin.summary'),
        load: {
            tr: () => import('../panel/guides/tr/yonetim.html?raw'),
            en: () => import('../panel/guides/en/yonetim.html?raw'),
        },
    },
    {
        key: 'hiz', icon: 'zap', tone: 'warning', minutes: 6, audience: t('guide.audience.dev'), can: 'km_view_health|km_manage_settings',
        title: t('guide.g.speed.title'),
        summary: t('guide.g.speed.summary'),
        load: {
            tr: () => import('../panel/guides/tr/hiz.html?raw'),
            en: () => import('../panel/guides/en/hiz.html?raw'),
        },
    },
];

const cache = new Map();

/** Paketin rehberi (guide-registry.js): metinler arayüzün dilinde (yoksa Türkçesi), dosya dil başına. */
function fromPackage(g) {
    const pick = (value) => (value ? value[uiLanguage()] || value.en || value.tr : '');
    const text = (url) => fetch(url, { headers: { Accept: 'text/html' } }).then((res) => {
        if (!res.ok) throw new Error(`guide ${res.status}`);
        return res.text();
    }).then((html) => ({ default: html }));
    return {
        key: g.key, surface: g.surface || 'manage', icon: g.icon || 'book', tone: g.tone || 'info', minutes: g.minutes || 5, can: g.can || '',
        audience: pick(g.audience) || t('guide.audience.everyone'), title: pick(g.title), summary: pick(g.summary), tool: g.tool,
        load: { tr: () => text(g.file.tr), en: () => text(g.file.en || g.file.tr) },
    };
}

/** Yüzeyin rehberleri: çatınınkiler, ardından paketlerinkiler (çatının anahtarını alan paket rehberi gösterilmez). */
export function guidesOf(surface) {
    const on = (g) => (g.surface || 'manage') === surface || g.surface === 'both';
    const keys = new Set(GUIDES.map((g) => g.key));
    return [...GUIDES.filter(on), ...packageGuides().filter((g) => on(g) && !keys.has(g.key)).map(fromPackage)];
}

/** Rehber metni: bağlantılar yüzeyin adres tablosundan (data-route, data-tab, data-type; shell/nav.js). */
function prepare(raw) {
    const doc = new DOMParser().parseFromString(raw, 'text/html');
    doc.querySelectorAll('a[data-route]').forEach((a) => {
        const { route, tab, type } = a.dataset;
        // Bu yüzeyde olmayan sayfa (kurulu olmayan paketinki de): bağlantı düz metin olur.
        if (!hasRoute(route)) {
            a.replaceWith(doc.createTextNode(a.textContent));
            return;
        }
        a.setAttribute('href', href(route, { ...(tab ? { tab } : {}), ...(type ? { type } : {}) }));
    });
    return {
        html: doc.body.innerHTML,
        toc: [...doc.querySelectorAll('h2[id]')].map((h) => ({ id: h.id, label: h.textContent.trim() })),
    };
}

/**
 * Kılavuz'un rehber listesi ve okuyucusu. `route.guide`: adresteki rehber (yönetimde panel/guide.js verir, app'te
 * rotanın parametresi). Tur yalnızca yönetimde (panel/guide.js `kmGuideTour`).
 */
export function kmGuides(route = null) {
    const surface = currentSurface() === 'app' ? 'app' : 'manage';
    return {
        surface,
        // init / destroy'da atananlar burada tanımlı olmalı: Alpine bileşende olmayan özelliği en dıştaki bileşene
        // (panel) yazar; ör. kapanan görünümün `destroyed`'ı sonraki görünüme geçerdi.
        onRoute: null,
        onTourEnd: null,
        observer: null,
        current: null,
        html: '',
        loading: false,
        toc: [],
        tocActive: '',

        init() {
            this.onRoute = (event) => this.show(event.detail?.guide || null);
            this.onTourEnd = () => {
                if (this.current) return;
                this.$refs.guidesTitle?.scrollIntoView({ block: 'start', behavior: 'smooth' });
                this.$refs.guidesTitle?.focus({ preventScroll: true });
            };
            window.addEventListener('km-route', this.onRoute);
            window.addEventListener('km-tour-end', this.onTourEnd);
            this.show(route?.guide || null);
        },

        destroy() {
            window.removeEventListener('km-route', this.onRoute);
            window.removeEventListener('km-tour-end', this.onTourEnd);
            this.observer?.disconnect();
        },

        get guides() {
            return guidesOf(surface).filter((g) => !g.can || this.$store.session.can(g.can));
        },

        startTour() {
            if (this.current) this.close();
            window.dispatchEvent(new CustomEvent('km-tour-start'));
        },

        open(key) {
            navigate(href('guide', { guide: key }));
        },

        close() {
            navigate(href('guide'));
        },

        /** Adresteki rehberi gösterir (yoksa liste). */
        async show(key) {
            const guide = key ? this.guides.find((g) => g.key === key) : null;
            this.observer?.disconnect();
            if (!guide) {
                this.current = null;
                this.html = '';
                this.toc = [];
                return;
            }
            this.current = guide;
            this.toc = [];
            window.scrollTo({ top: 0 });
            const lang = guide.load[uiLanguage()] ? uiLanguage() : 'en';
            const id = `${lang}/${key}`;
            if (!cache.has(id)) {
                this.loading = true;
                try {
                    cache.set(id, prepare((await guide.load[lang]()).default));
                } catch {
                    toast.error(t('guide.loadError'));
                    this.current = null;
                    return;
                } finally {
                    this.loading = false;
                }
            }
            if (this.current?.key !== key) return;
            ({ html: this.html, toc: this.toc } = cache.get(id));
            this.tocActive = this.toc[0]?.id || '';
            this.$nextTick(() => requestAnimationFrame(() => this.observe()));
        },

        /** Görünen bölümü içindekilerde vurgular. */
        observe() {
            const headings = this.$root.querySelectorAll('article.guide h2[id]');
            this.observer?.disconnect();
            if (!headings.length) return;
            this.observer = new IntersectionObserver((entries) => {
                const visible = entries.filter((e) => e.isIntersecting).sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top);
                if (visible[0]) this.tocActive = visible[0].target.id;
            }, { rootMargin: '-72px 0px -65% 0px' });
            headings.forEach((h) => this.observer.observe(h));
        },

        jump(id) {
            document.getElementById(id)?.scrollIntoView({ block: 'start', behavior: 'smooth' });
            this.tocActive = id;
        },

        print() {
            window.print();
        },
    };
}
