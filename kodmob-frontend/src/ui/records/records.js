/**
 * Genel "Sil" ve "Silinenler": paneldeki tek silme akışı
 * (kodmob-core Modules/Records). Ortak tablo (ui/grid) her satırda bunu kullanır; düzenleme
 * formundaki "Sil" düğmesi de aynısını çağırır:
 *
 *     if (await deleteRecord({ type: 'post', id: post.id, label: post.title })) navigate(href('list', { type: 'posts' }));
 *
 * Pencerenin içeriği sunucudan gelir (`/records/plan`): engeller, notlar ("Sitede yayından
 * kalkar") ve kaydın kalıcı silinip silinmeyeceği (talepler kalıcı silinir, KVKK). İçerik
 * kalıcı silinmez: Silinenler'den geri yüklenir; bildirimde "Geri Al" düğmesi çıkar.
 */
import { http } from '../../services/http.js';
import { fmt } from '../../domain/format.js';
import { t } from '../../shell/i18n.js';

const store = (name) => window.Alpine.store(name);

/**
 * @param {{ type: string, id: number|string, label?: string, onRestored?: Function }} record
 * @returns {Promise<object|null>} silindiyse sunucu yanıtı; vazgeçildiyse, engel ya da hata varsa null
 */
export async function deleteRecord({ type, id, label = '', onRestored = null }) {
    const toast = store('toast');
    try {
        const plan = await http.get('/records/plan', { type, id });
        const name = plan.title || label || `#${id}`;
        if (plan.blockers?.length) {
            toast.error(plan.blockers[0], { title: t('records.cannotDelete', { name }) });
            return null;
        }
        const notes = (plan.notes || []).slice(0, 3).join(' ');
        const ok = await store('confirm').ask({
            title: t('records.confirmTitle', { name }),
            message: plan.permanent
                ? [t('records.permanent'), notes].filter(Boolean).join(' ')
                : [t('records.hidden'), notes, t('records.restorable')].filter(Boolean).join(' '),
            summary: (plan.groups || []).map((g) => ({ label: g.label, value: t('grid.records', { count: g.count, n: fmt.number(g.count) }) })),
            confirmText: plan.permanent ? t('records.deletePermanently') : t('ui.delete'),
            tone: 'danger',
        });
        if (!ok) return null;
        const result = await http.post('/records/hide', { type, id, label: label || name });
        toast.success(result.message || t('records.deleted', { name }), result.permanent ? {} : {
            action: { label: t('records.undo'), run: async () => (await restoreRecord({ type, id, label: name })) && onRestored?.() },
        });
        return result;
    } catch (error) {
        toast.error(error);
        return null;
    }
}

/**
 * Toplu "Sil": seçilen kayıtlar tek onayla silinir. Her kayıt sunucuda kendi kuralından
 * geçer; silinemeyenler nedeniyle bildirilir ve yerinde kalır.
 *
 * @param {Array<{ type: string, id: number|string, label?: string }>} items
 * @returns {Promise<{ done: number, failed: Array<{ label: string, message: string }> } | null>} vazgeçildiyse null
 */
export async function deleteRecords(items) {
    const toast = store('toast');
    if (!items.length) return null;
    const ok = await store('confirm').ask({
        title: t('records.bulkTitle', { count: items.length, n: fmt.number(items.length) }),
        message: t('records.bulkMessage'),
        confirmText: t('records.deleteAll'),
        tone: 'danger',
    });
    if (!ok) return null;
    let done = 0;
    const failed = [];
    for (const item of items) {
        try {
            await http.post('/records/hide', { type: item.type, id: item.id, label: item.label || `#${item.id}` });
            done += 1;
        } catch (error) {
            failed.push({ label: item.label || `#${item.id}`, message: error?.message || t('records.failedOne') });
        }
    }
    if (done) toast.success(t('records.bulkDone', { count: done, n: fmt.number(done) }));
    if (failed.length) {
        const first = failed.slice(0, 3).map((f) => `${f.label}: ${f.message}`).join(' · ');
        toast.error(`${t('records.bulkFailed', { count: failed.length, n: fmt.number(failed.length) })} ${first}${failed.length > 3 ? ' …' : ''}`);
    }
    return { done, failed };
}

/** Silinen kaydı geri yükler. @returns {Promise<boolean>} */
export async function restoreRecord({ type, id, label = '' }) {
    try {
        await http.post('/records/restore', { type, id });
        store('toast').success(t('records.restored', { name: label || `#${id}` }));
        return true;
    } catch (error) {
        store('toast').error(error);
        return false;
    }
}

/** Bu türün silinen kayıtları (Silinenler). */
export async function hiddenRecords(type) {
    try {
        // Sayfalı uç: tablonun Silinenler görünümü en yeni 100'ü gösterir.
        return (await http.get('/records/hidden', { type, per_page: 100 })).items || [];
    } catch (error) {
        store('toast').error(error);
        return [];
    }
}
