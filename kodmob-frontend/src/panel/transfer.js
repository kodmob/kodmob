/**
 * Sistem Ayarları › Yedekleme › Aktarım (`kmTransfer`; kodmob-core Content\Transfer, docs/aktarim-raporu.md).
 *
 * Tam yedekten farkı: birimler seçilir (içerik türleri, blog, modül verisi, ayarlar, sayfa düzeni, SEO, yasal metinler,
 * sayfa metinleri) ve içe aktarma **birleştirir**: aynı anahtarlı kayıt güncellenir, yenisi eklenir, dosyada olmayana
 * dokunulmaz. Dosya seçilince önce plan gösterilir (eklenecek / güncellenecek / aynı / hedefte daha yeni); "Uygula"
 * öncesinde sunucu anlık yedek alır. Yerelde hazırlanan içeriği canlıya taşımanın yolu.
 */
import { http } from '../services/http.js';
import { toast } from '../ui/toast.js';
import { confirmAction } from '../ui/confirm/confirm.js';

export const GROUPS = [
    { key: 'content', label: 'İçerik' },
    { key: 'module', label: 'Modül verisi' },
    { key: 'site', label: 'Site' },
];

const LONG = 600000;

/** Dosya seçilince planı ve uygulamayı aynı dosyayla yapmak için (File, Alpine vekiline konmaz). */
let picked = null;

export function kmTransfer() {
    return {
        GROUPS,
        units: [],
        selected: {},
        personal: false,
        busy: '',
        plan: null,
        result: null,
        fileName: '',

        async init() {
            try {
                this.units = (await http.get('/admin/transfer/units')).items || [];
                this.selected = Object.fromEntries(this.units.filter((u) => !u.personal).map((u) => [u.key, u.group === 'content']));
            } catch (error) {
                toast.error(error);
            }
        },

        inGroup(group) {
            return this.units.filter((u) => u.group === group);
        },

        get chosen() {
            return this.units.filter((u) => this.selected[u.key]).map((u) => u.key);
        },

        get needsPersonal() {
            return this.units.some((u) => u.personal && this.selected[u.key]);
        },

        toggleGroup(group, on) {
            for (const u of this.inGroup(group)) this.selected[u.key] = on;
        },

        async exportFile() {
            if (!this.chosen.length) {
                toast.error('Aktarılacak en az bir birim seçin.');
                return;
            }
            this.busy = 'export';
            try {
                const query = new URLSearchParams();
                this.chosen.forEach((key) => query.append('only[]', key));
                if (this.personal) query.set('personal', '1');
                const response = await http.download(`/admin/transfer/export?${query}`, undefined, { timeout: LONG });
                const blob = await response.blob();
                const name = /filename="?([^";]+)"?/.exec(response.headers.get('Content-Disposition') || '')?.[1] || 'kodmob-aktarim.json';
                const a = Object.assign(document.createElement('a'), { href: URL.createObjectURL(blob), download: name });
                document.body.append(a);
                a.click();
                a.remove();
                setTimeout(() => URL.revokeObjectURL(a.href), 1000);
                toast.success('Aktarım dosyası indirildi.');
            } catch (error) {
                toast.error(error);
            } finally {
                this.busy = '';
            }
        },

        form() {
            const body = new FormData();
            body.append('file', picked);
            if (this.personal) body.append('personal', '1');
            return body;
        },

        async pick(files) {
            picked = files?.[0] || null;
            this.plan = null;
            this.result = null;
            this.fileName = picked?.name || '';
            if (!picked) return;
            this.busy = 'plan';
            try {
                this.plan = await http.post('/admin/transfer/plan', this.form(), { timeout: LONG });
            } catch (error) {
                picked = null;
                this.fileName = '';
                toast.error(error);
            } finally {
                this.busy = '';
            }
        },

        get changes() {
            return (this.plan?.units || []).reduce((sum, u) => sum + u.add + u.update, 0);
        },

        async apply() {
            if (!picked || !this.plan) return;
            const newer = this.plan.units.reduce((sum, u) => sum + u.newer, 0);
            const ok = await confirmAction({
                title: 'Aktarım uygulansın mı?',
                message: `${this.changes} kayıt eklenecek ya da güncellenecek.${newer ? ` ${newer} kayıt bu sitede dosyadan sonra değişmiş: dosyadaki geçecek.` : ''} Önce bu sitenin anlık yedeği alınır; geri almak için Yedek listesinden geri yükleyebilirsiniz.`,
                confirmText: 'Uygula',
                tone: newer ? 'danger' : 'primary',
            });
            if (!ok) return;
            this.busy = 'import';
            try {
                this.result = await http.post('/admin/transfer/import', this.form(), { timeout: LONG });
                this.plan = null;
                picked = null;
                this.fileName = '';
                toast.success('Aktarım uygulandı.');
            } catch (error) {
                toast.error(error);
            } finally {
                this.busy = '';
            }
        },

        cancel() {
            picked = null;
            this.plan = null;
            this.fileName = '';
        },
    };
}
