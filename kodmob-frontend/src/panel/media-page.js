/**
 * İçerik › Medya (kodmob-core Modules\Media): kitaplıktaki bütün görseller, arama, "Kullanılmayanlar", yükleme, alt
 * metin, görselin kullanıldığı yerler (MediaUsage), silme ve kullanılmayanları toplu temizleme. Yetki
 * `km_manage_media`. Görsel seçme penceresi ayrı ($store.media, media.js).
 */
import { api } from './api.js';
import { toast } from '../ui/toast.js';
import { confirmAction } from '../ui/confirm/confirm.js';
import { languages, defaultLocale } from './meta.js';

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
                toast.success('Alt metin kaydedildi.');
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
            const message = used
                ? `Bu görsel ${used} yerde kullanılıyor. Silinirse oralarda "resim yok" görseli görünür; logo ya da paylaşım görseli gibi ayarlar varsayılanına döner. Görsel ve bütün boyutları kalıcı olarak silinir.`
                : 'Görsel ve bütün boyutları kalıcı olarak silinir; geri alınamaz.';
            if (!(await confirmAction({ title: `${item.filename} silinsin mi?`, message, confirmText: used ? 'Yine de sil' : 'Sil', tone: 'danger' }))) return;
            try {
                await api.mediaDelete(item.id, used > 0);
                toast.success('Görsel silindi.');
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
            if (!(await confirmAction({ title: 'Kullanılmayan görseller silinsin mi?', message: 'Hiçbir kayıtta, sayfada ya da ayarda kullanılmayan ve bir günden eski görseller dosyalarıyla kalıcı olarak silinir.', confirmText: 'Hepsini sil', tone: 'danger' }))) return;
            this.purging = true;
            let deleted = 0;
            try {
                for (let round = 0; round < 50; round++) {
                    const res = await api.mediaPurge();
                    deleted += res.deleted;
                    if (!res.remaining || !res.deleted) break;
                }
                toast.success(deleted ? `${deleted} görsel silindi.` : 'Silinecek eski görsel yok (son bir günde yüklenenler kalır).');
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
                    toast.error(`${file.name}: yalnızca JPG, PNG ya da WebP yüklenebilir.`);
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
