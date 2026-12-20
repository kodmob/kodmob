/**
 * Sistem Sağlığı (/panel/sistem-sagligi): kurulumun tek bakışta özeti.
 * Kartlar sunucudan gelir (kodmob-core Core\Health; modüller `health()` kancasıyla kart ekler) ve burada
 * yalnızca çizilir: yeni modülün kartı için panelde kod gerekmez. Bulgular üstte, en kötüsü önce.
 *
 * Hata kodları (ErrorJournal): kullanıcı "Hata kodu: DB-3F9A1C" iletince ayrıntısı burada aranır.
 * "Bildir": özeti Ayarlar › Sistem sağlığı'ndaki rapor alıcısına e-postayla gönderir.
 */
import { api } from './api.js';
import { href } from './routes.js';
import { toast } from '../ui/toast.js';
import { confirmAction } from '../ui/confirm/confirm.js';
import { t } from '../shell/i18n.js';

const LEVELS = {
    ok: [t('health.level.ok'), 'badge-success'],
    info: [t('health.level.info'), 'badge-neutral'],
    warn: [t('health.level.warn'), 'badge-warning'],
    critical: [t('health.level.critical'), 'badge-danger'],
};
const OVERALL = { ok: t('health.overall.ok'), warn: t('health.overall.warn'), critical: t('health.overall.critical') };
const RANK = { critical: 0, warn: 1, info: 2 };

export function kmHealth() {
    return {
        report: null,
        loading: true,
        error: '',
        sending: false,
        errors: [],
        query: '',

        async init() {
            await this.load();
        },

        async load() {
            this.loading = true;
            this.error = '';
            api.healthErrors().then((items) => (this.errors = items)).catch(() => {});
            try {
                this.report = await api.health();
            } catch (e) {
                this.error = e?.message || t('health.loadFailedDot');
            } finally {
                this.loading = false;
            }
        },

        get sections() {
            return this.report?.sections || [];
        },

        /** Bütün kartların bulguları (bilgi notları hariç), kart adıyla; kritik önce. */
        get findings() {
            return this.sections
                .flatMap((s) => (s.flags || []).filter((f) => f.level !== 'info').map((f) => ({ ...f, area: s.title, link: s.link })))
                .sort((a, b) => RANK[a.level] - RANK[b.level]);
        },

        levelText: (level) => (LEVELS[level] || LEVELS.ok)[0],
        levelBadge: (level) => (LEVELS[level] || LEVELS.ok)[1],

        get overallText() {
            return OVERALL[this.report?.level] || '';
        },

        link(target) {
            if (target?.url) return target.url; // yönetimin dışındaki ekran (ör. paketin app sayfası; 1.5)
            return target ? href(target.route, target.tab ? { tab: target.tab } : {}) : null;
        },

        /** Rapor alıcısı ayarı: Ayarlar sayfası açılıp alan vurgulanır (ui/spotlight.js). */
        get recipientSetting() {
            return `${href('settings')}#ayar=health.report_to`;
        },

        async send() {
            if (!this.report?.report_to) {
                toast.warning(t('health.recipientFirst'));
                return;
            }
            this.sending = true;
            try {
                await api.healthReport();
                toast.success(t('health.sent'));
            } catch (e) {
                toast.error(e);
            } finally {
                this.sending = false;
            }
        },

        /** Koda ya da metne göre süzülmüş hata kodları (kullanıcının ilettiği kod buraya yazılır). */
        get shownErrors() {
            const q = this.query.trim().toLocaleLowerCase('tr-TR');
            if (!q) return this.errors;
            return this.errors.filter((e) => [e.ref, e.error, e.request, e.context, e.user_name].some((v) => String(v || '').toLocaleLowerCase('tr-TR').includes(q)));
        },

        async clearErrors() {
            const ok = await confirmAction({
                title: t('health.clearTitle'),
                message: t('health.clearText'),
                confirmText: t('health.clear'),
                tone: 'danger',
            });
            if (!ok) return;
            try {
                await api.clearHealthErrors();
                this.errors = [];
                toast.success(t('health.cleared'));
            } catch (e) {
                toast.error(e);
            }
        },
    };
}
