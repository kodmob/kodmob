/**
 * Sayfa düzenleyicinin yayını, taslağı ve eski halleri; yeni blok sayfası.
 * Parçası olduğu bileşen: ../builder.js (`this` düzenleyici; `ctx` çerçeve, zamanlayıcılar, geçmiş).
 */
import { api } from '../api.js';
import { href } from '../routes.js';
import { toast } from '../../ui/toast.js';
import { confirmAction } from '../../ui/confirm/confirm.js';
import * as M from './model.js';
import { t } from '../../shell/i18n.js';

/** @param {object} ctx */
export function publishPart(ctx) {
    return {
        // ------------------------------------------------------------ yayın, taslak, geçmiş
        async publish() {
            if (this.publishing) return;
            this.publishing = true;
            try {
                await this.flush();
                const res = await api.publishLayouts(null, this.pageIsDraft ? [this.page.record.id] : []);
                for (const zone of res.published) {
                    this.zones[zone] = { ...this.zones[zone], ...res.zones[zone] };
                }
                const pages = res.pages || [];
                if (pages.length) this.pages = this.pages.map((p) => (pages.includes(p.record?.id) ? { ...p, record: { ...p.record, status: 'publish' } } : p));
                if (this.pageIsDraft) toast.warning(t('builder.noPublishRight'));
                else if (pages.length) toast.success(t('builder.pageLive'));
                else toast.success(res.published.length ? t('builder.publishedZones', { count: res.published.length }) : t('builder.nothingToPublish'));
            } catch (error) {
                toast.error(error);
            } finally {
                this.publishing = false;
            }
        },

        async discard() {
            this.menu = false;
            const zones = this.draftZones;
            if (!zones.length) return;
            const ok = await confirmAction({
                title: t('builder.discardTitle'),
                message: t('builder.discardText', { count: zones.length }),
                confirmText: t('builder.discardOk'),
                tone: 'danger',
            });
            if (!ok) return;
            Object.keys(ctx.timers).forEach((zone) => clearTimeout(ctx.timers[zone]));
            this.pending = {};
            try {
                for (const zone of zones) {
                    const res = await api.discardLayout(zone);
                    this.zones[zone] = { ...this.zones[zone], draft: null, published: res.published ?? this.zones[zone].published };
                    this.layout[zone] = M.workingCopy(this.zones[zone]);
                }
                ctx.history.clear();
                this.canUndo = this.canRedo = false;
                this.$store.panel.dirty = false;
                this.openPage({ keepScroll: true });
                toast.success(t('builder.discarded'));
            } catch (error) {
                toast.error(error);
            }
        },

        async openRevisions(zone) {
            this.menu = false;
            this.revisions = { open: true, zone, items: [], loading: true };
            try {
                this.revisions.items = (await api.layoutRevisions(zone)).items;
            } catch (error) {
                toast.error(error);
            } finally {
                this.revisions.loading = false;
            }
        },

        async restore(item) {
            const zone = this.revisions.zone;
            await this.flush();
            try {
                const res = await api.restoreLayout(zone, item.id);
                this.remember();
                this.zones[zone] = { ...this.zones[zone], draft: res.draft };
                this.layout[zone] = res.draft.map(M.normalizeBlock);
                this.revisions.open = false;
                await this.renderZone(zone);
                toast.success(t('builder.restored'));
            } catch (error) {
                toast.error(error);
            }
        },

        /** Bölgeyi derlemenin varsayılan bloklarına döndürür (taslak olarak). */
        async resetZone(zone) {
            this.remember();
            this.layout[zone] = M.deepClone(this.zones[zone].defaults || []).map(M.normalizeBlock);
            this.queueSave(zone);
            await this.renderZone(zone);
        },

        // ------------------------------------------------------------ blok sayfaları
        openNewPage() {
            this.pagePicker = false;
            this.newPage = { open: true, title: this.pageQuery.trim(), slug: '', busy: false, errors: {} };
            this.pageQuery = '';
            this.$nextTick(() => this.$refs.newPageTitle?.focus());
        },

        /** Başlıktan önerilen adres (sunucu kayıtta aynı kuralla türetir; elle değiştirilebilir). */
        get newPageSlug() {
            return M.slugify(this.newPage.slug || this.newPage.title);
        },

        /** Yeni sayfanın bu dildeki adresi (önizleme): blok sayfasının kalıbıyla. */
        get newPagePath() {
            const pattern = this.pages.find((p) => p.records)?.paths?.[this.locale] || '/:slug/';
            return pattern.replace(':slug', this.newPageSlug || '…');
        },

        /**
         * Yeni blok sayfası: taslak olarak bu dilde açılır; ilk bölümü sayfanın başlığıyla bir karşılama (taslak).
         * Yayına almak düzenleyicinin Yayınla düğmesinde.
         */
        async createPage() {
            const title = this.newPage.title.trim();
            if (!title || this.newPage.busy) return;
            this.newPage.busy = true;
            this.newPage.errors = {};
            const locale = this.locale;
            try {
                await this.flush();
                const item = await api.create('pages', { status: 'draft', locales: { [locale]: { status: 'publish' } }, cover: 0, i18n: { [locale]: { title, slug: this.newPage.slug.trim(), description: '' } } });
                this.merge(await api.layouts());
                const name = `page@${item.id}`;
                const zone = this.pages.find((p) => p.name === name)?.zones.find((z) => z.includes('@'));
                const hero = this.def('hero');
                if (zone && hero) {
                    const texts = { ...(hero.defaults?.i18n?.[locale] || {}), eyebrow: '', title, titleAccent: '', lead: '', secondary: '' };
                    this.layout[zone] = [M.normalizeBlock({ type: 'hero', data: M.deepClone(hero.defaults?.data || {}), i18n: { [locale]: texts } })];
                    await this.save(zone);
                }
                this.newPage = { open: false, title: '', slug: '', busy: false, errors: {} };
                ctx.history.clear();
                this.canUndo = this.canRedo = false;
                this.pageName = name;
                this.openPage();
                toast.success(t('builder.pageCreated'));
            } catch (error) {
                this.newPage.errors = error?.fields || {};
                if (!error?.fields) toast.error(error);
            } finally {
                this.newPage.busy = false;
            }
        },

        /** Hata: alan adından (`i18n.tr.slug`) ilk mesaj. */
        newPageError(name) {
            const key = Object.keys(this.newPage.errors).find((k) => k === name || k.endsWith(`.${name}`));
            return key ? this.newPage.errors[key] : '';
        },

        /** Sunucudan gelen yeni sayfa ve bölgeleri ekler (açık düzen ve kaydı bekleyen değişiklikler korunur). */
        merge(data) {
            this.pages = data.pages || this.pages;
            for (const [key, zone] of Object.entries(data.zones || {})) {
                if (this.zones[key]) continue;
                this.zones[key] = zone;
                this.layout[key] = M.workingCopy(zone);
            }
            this.media = { ...this.media, ...(data.media || {}) };
        },

        /** Sayfa ayarları (başlık, adres, açıklama, paylaşım görseli, diller): içerik düzenleyicisinde. */
        pageSettingsUrl() {
            return this.page?.record ? href('editor', { type: 'pages', id: this.page.record.id }) : '';
        },
    };
}
