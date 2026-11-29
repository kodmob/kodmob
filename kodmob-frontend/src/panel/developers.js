/**
 * Geliştiriciler (/panel/gelistiriciler): sitenin API'si insanın okuyacağı biçimde ve araçlara aktarılacak belgesi.
 *
 * - Adresler: OpenAPI belgesinden (GET /system/openapi; kodmob-core Core\Contracts, `kodmob:contracts`) aranabilir tablo:
 *   yöntem, yol, ne yaptığı, modülü, istediği yetki.
 * - OpenAPI belgesi (JSON): Postman, Insomnia, Swagger UI ya da kod üreticisine içe aktarmak için. Her adresin yetkisi,
 *   istek şeması ve olası hata yanıtları yazıldığından uzundur (300 adres girintili ~11.000 satır); elle okunmaz,
 *   okumak için tablo.
 * - Komutlar: araç paketi, blok önizlemeleri, sözleşme (geliştirme bilgisayarında).
 */
import { api } from './api.js';
import { toast } from '../ui/toast.js';
import { copyText } from '../ui/clipboard.js';
import { localSource } from '../ui/grid/local-source.js';

const METHOD_TONE = { get: 'primary', post: 'success', put: 'warning', patch: 'warning', delete: 'danger' };

/** Geliştirme bilgisayarında çalışan komutlar (kodmob-core ve kodmob-frontend klasörlerinde). */
const COMMANDS = [
    { command: 'php artisan kodmob:tool new <ad>', text: 'Yeni araç paketi iskeleti (panel sayfası, ayar, uç, test).' },
    { command: 'php artisan kodmob:add <anahtar|zip>', text: 'Topluluk aracını ya da paketi kurar.' },
    { command: 'php artisan kodmob:module <ad> --label=…', text: 'Yeni içerik türü (panelde liste ve form, sitede sayfa).' },
    { command: 'php artisan kodmob:contracts', text: 'Bu sayfadaki adres listesini ve OpenAPI belgesini koddan yeniden üretir.' },
    { command: 'npm run blocks:previews', text: 'Sayfa bloklarının küçük resimlerini yerel siteden çeker (Araç Pazarı › Sayfa blokları).' },
];

export function kmDevelopers() {
    return {
        loading: true,
        doc: null,
        grid: null,
        commands: COMMANDS,

        async init() {
            try {
                this.doc = await api.openapi();
            } catch (error) {
                toast.error(error);
            } finally {
                this.loading = false;
            }
            if (this.doc) this.grid = this.gridConfig();
        },

        /** Belgedeki adresler tablonun satırları olarak. */
        get rows() {
            const modules = Object.fromEntries((this.doc?.tags || []).map((t) => [t.name, t.description || t.name]));
            return Object.entries(this.doc?.paths || {}).flatMap(([path, ops]) => Object.entries(ops).map(([method, op]) => ({
                id: `${method} ${path}`,
                method: method.toUpperCase(),
                path: `/api${path}`,
                summary: op.summary || '',
                module: modules[op.tags?.[0]] || op.tags?.[0] || '—',
                auth: op.security?.length ? 'panel' : 'public',
                caps: (op['x-kodmob-capabilities'] || []).join(', '),
            })));
        },

        get stats() {
            const rows = this.rows;
            return { total: rows.length, public: rows.filter((r) => r.auth === 'public').length, modules: new Set(rows.map((r) => r.module)).size };
        },

        gridConfig() {
            const rows = this.rows;
            return {
                id: 'developers-endpoints',
                rowKey: 'id',
                pageSize: 20,
                sort: { key: 'path', order: 'asc' },
                source: (q) => localSource(rows, { search: ['path', 'summary', 'module', 'caps'], facets: ['auth', 'module', 'method'] })(q),
                empty: { title: 'Adres yok', text: 'Aramayı değiştirin.', icon: 'code' },
                columns: [
                    { key: 'method', label: 'Yöntem', chips: (r) => [{ label: r.method, tone: METHOD_TONE[r.method.toLowerCase()] || 'neutral' }], card: 'spec' },
                    { key: 'path', label: 'Adres', mono: true, strong: true, sortable: true, card: 'title', sub: (r) => r.summary },
                    { key: 'module', label: 'Modül', sortable: true, filterBy: 'module', card: 'spec', hideBelow: 'md' },
                    { key: 'caps', label: 'Yetki', muted: true, cell: (r) => (r.auth === 'public' ? 'Herkese açık' : r.caps || 'Oturum'), hideBelow: 'lg', card: 'meta' },
                ],
                filters: [
                    { key: 'q', type: 'search', placeholder: 'Adres, açıklama, modül ya da yetki' },
                    { key: 'auth', type: 'tabs', label: 'Erişim', options: [{ value: 'panel', label: 'Panel (oturumla)' }, { value: 'public', label: 'Herkese açık' }] },
                    { key: 'module', type: 'select', label: 'Modül' },
                    { key: 'method', type: 'select', label: 'Yöntem' },
                ],
            };
        },

        /** OpenAPI belgesi: araçlara aktarmak için (girintili; diff ve okuma kolaylığı). */
        download() {
            if (!this.doc) return;
            const url = URL.createObjectURL(new Blob([JSON.stringify(this.doc, null, 2)], { type: 'application/json' }));
            const link = Object.assign(document.createElement('a'), { href: url, download: 'kodmob-openapi.json' });
            link.click();
            setTimeout(() => URL.revokeObjectURL(url), 1000);
        },

        async copy(text) {
            if (await copyText(text)) toast.success('Kopyalandı.');
        },
    };
}
