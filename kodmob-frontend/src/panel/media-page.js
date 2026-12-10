/**
 * İçerik › Medya (kodmob-core Modules\Media): kitaplıktaki bütün görseller, arama, "Kullanılmayanlar", yükleme, alt
 * metin, görselin kullanıldığı yerler (MediaUsage), silme ve kullanılmayanları toplu temizleme. Yetki
 * `km_manage_media`. Görsel seçme penceresi ayrı ($store.media, media.js).
 *
 * App'te de aynı görünüm (4c, K78–K80): kısa formla kayıt giren kişi (`km_submit_content`) kendi görsellerini görür,
 * alt metnini yazar, kullanılmayanı siler; kullanılan görseli zorla silmek ve toplu temizlik görsel yönetimi
 * yetkisiyle (sunucu da ister). Kullanıldığı yerin bağlantısını yüzey kurar (shell/nav.js `href`).
 */
import { api } from './api.js';
import { toast } from '../ui/toast.js';
import { confirmAction } from '../ui/confirm/confirm.js';
import { languages, defaultLocale } from './content-meta.js';
import { href } from '../shell/nav.js';
import { t } from '../shell/i18n.js';

const MANAGE = 'km_manage_media';

export function kmMediaPage() {
    return {
        items: [],
        total: 0,
        page: 1,
        pages: 0,
        search: '',
        unused: false,
        loading: true,
        uploading: 0,
        timer: null,
        // Seçili görsel: alt metinleri ve kullanıldığı yerler.
        current: null,
        alts: {},
        places: null,
        saving: false,
        purging: false,

        init() {
            this.load();
        },

        /** Toplu temizlik ve kullanılan görseli zorla silme (sunucu da ister). */
        get canManage() {
            return !!this.$store?.session?.can?.(MANAGE);
        },

        /** Kullanıldığı yerin bağlantısı: içerik kaydı bu yüzeyin düzenleyicisinde, öbürü sunucunun adresi. */
        placeUrl(place) {
            return (place.type && place.id && href('editor', { type: place.type, id: place.id })) || place.url || '';
        },

        get altLanguages() {
            const list = languages();
            const main = defaultLocale();
            return [...list.filter((l) => l.code === main), ...list.filter((l) => l.code !== main)];
        },

        async load() {
            this.loading = true;
            try {
                const res = await api.media({ page: this.page, search: this.search.trim(), unused: this.unused ? 1 : '' });
                Object.assign(this, { items: res.items, total: res.total, pages: res.pages });
            } catch (error) {
                toast.error(error);
            } finally {
                this.loading = false;
            }
        },

        goPage(page) {
            this.page = Math.min(Math.max(1, page), this.pages || 1);
            this.load();
        },

        find() {
            clearTimeout(this.timer);
            this.timer = setTimeout(() => {
                this.page = 1;
                this.load();
            }, 300);
        },

        filter(unused) {
            this.unused = unused;
            this.page = 1;
            this.close();
            this.load();
        },

        missingAlt(item) {
            return !String(item.alts?.[defaultLocale()] || '').trim();
        },

        async open(item) {
            this.current = item;
            this.alts = { ...item.alts };
            this.places = null;
            try {
                this.places = (await api.mediaUsage(item.id)).places;
            } catch (error) {
                toast.error(error);
            }
        },

        close() {
            this.current = null;
            this.places = null;
        },

        async saveAlts() {
            if (!this.current || this.saving) return;
            this.saving = true;
            try {
                const saved = await api.saveAlts(this.current.id, this.alts);
                this.items = this.items.map((i) => (i.id === saved.id ? { ...i, ...saved } : i));
                this.current = { ...this.current, ...saved };
                toast.success(t('media.altSaved'));
            } catch (error) {
                toast.error(error.details?.fields?.[`alts.${defaultLocale()}`] || error);
            } finally {
                this.saving = false;
            }
        },

        /** Siler; kullanılıyorsa kaç yerde olduğu söylenir, oralarda "resim yok" görseli görünür (tek tek kaldırmak gerekmez). */
        async remove() {
            const item = this.current;
            if (!item || this.places === null) return;
            const used = this.places.length;
            if (used && !this.canManage) {
                toast.error(t('media.removeFirst'));
                return;
            }
            const message = used
                ? t('media.deleteUsed', { count: used })
                : t('media.deleteUnused');
            if (!(await confirmAction({ title: t('records.confirmTitle', { name: item.filename }), message, confirmText: used ? t('media.deleteAnyway') : t('ui.delete'), tone: 'danger' }))) return;
            try {
                await api.mediaDelete(item.id, used > 0);
                toast.success(t('media.deleted'));
                this.close();
                this.load();
            } catch (error) {
                // Bu arada bir kayda eklendiyse: yerleri sunucudan.
                if (error.details?.places) this.places = error.details.places;
                toast.error(error);
            }
        },

        /** Kullanılmayanların hepsi (bir günden eskiler); sunucu istek başına 200 siler, kalan varsa sürer. */
        async purge() {
            if (this.purging) return;
            if (!(await confirmAction({ title: t('media.deleteUnusedTitle'), message: t('media.deleteUnusedText'), confirmText: t('media.deleteAll'), tone: 'danger' }))) return;
            this.purging = true;
            let deleted = 0;
            try {
                for (let round = 0; round < 50; round++) {
                    const res = await api.mediaPurge();
                    deleted += res.deleted;
                    if (!res.remaining || !res.deleted) break;
                }
                toast.success(deleted ? t('media.deletedMany', { count: deleted }) : t('media.nothingToDelete'));
                this.close();
                this.page = 1;
                this.load();
            } catch (error) {
                toast.error(error);
            } finally {
                this.purging = false;
            }
        },

        async uploadFiles(files) {
            for (const file of [...files]) {
                if (!/^image\/(jpeg|png|webp)$/.test(file.type)) {
                    toast.error(t('media.onlyImages', { name: file.name }));
                    continue;
                }
                this.uploading++;
                try {
                    const media = await api.upload(file);
                    this.items = [{ ...media, used: false }, ...this.items.filter((i) => i.id !== media.id)];
                    this.total++;
                } catch (error) {
                    toast.error(error);
                } finally {
                    this.uploading--;
                }
            }
        },
    };
}
