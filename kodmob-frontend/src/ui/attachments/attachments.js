/**
 * Dosya ekleri (kmAttachments): bir kaydın dosyaları (kodmob-core Core\Storage\Attachments). Modül sayfasında
 * `<div x-data="kmAttachments({ type: 'task', id: task.id })"><!--km:attachments--></div>`.
 *
 * Sürükle-bırak ya da seç (birden çok dosya sırayla), yükleme ilerlemesi, indirme (oturumla; tarayıcıda açılmaz),
 * silme. Harita verisi (`GEO_EXTENSIONS`) için "Haritada göster": `attachment-map` olayı `{ item, text }` ile (sayfa
 * kmMap'e verir). `readText(item)` dosyanın metnini döner (ölçüm dosyasını işlemek için).
 */
import { http } from '../../services/http.js';
import { toast } from '../toast.js';
import { confirmAction } from '../confirm/confirm.js';
import { t } from '../../shell/i18n.js';

export const GEO_EXTENSIONS = ['ncn', 'csv', 'txt', 'geojson', 'json', 'kml', 'gpx'];

const ICONS = { pdf: 'file-check', jpg: 'image', jpeg: 'image', png: 'image', webp: 'image', zip: 'package', dwg: 'ruler', dxf: 'ruler', xlsx: 'grid', xls: 'grid', csv: 'grid' };

export const fileIcon = (ext) => (GEO_EXTENSIONS.includes(ext) && !['csv', 'txt', 'json'].includes(ext) ? 'map' : ICONS[ext] || 'file');

export function formatBytes(bytes) {
    const n = Number(bytes) || 0;
    if (n < 1024) return `${n} B`;
    if (n < 1024 * 1024) return `${(n / 1024).toLocaleString('tr-TR', { maximumFractionDigits: 1 })} KB`;
    return `${(n / 1024 / 1024).toLocaleString('tr-TR', { maximumFractionDigits: 1 })} MB`;
}

export function kmAttachments({ type, id, canEdit = true } = {}) {
    return {
        items: [],
        extensions: [],
        maxBytes: 0,
        loading: true,
        uploading: [],
        dragging: false,
        canEdit,
        fileIcon,
        formatBytes,

        async init() {
            this.loaded = this.load();
            await this.loaded;
        },

        get base() {
            return `/attachments/${type}/${id}`;
        },

        get accept() {
            return this.extensions.map((e) => `.${e}`).join(',');
        },

        async load() {
            if (!id) return;
            this.loading = true;
            try {
                const res = await http.get(this.base);
                this.items = res.items || [];
                this.extensions = res.extensions || [];
                this.maxBytes = res.max_bytes || 0;
            } catch (error) {
                toast.error(error);
            } finally {
                this.loading = false;
            }
        },

        isGeo(item) {
            return GEO_EXTENSIONS.includes(item.ext);
        },

        /** Seçilen ya da bırakılan dosyalar: önce tür ve boyut tarayıcıda (sunucu yine denetler), sonra sırayla. */
        async add(files) {
            this.dragging = false;
            const list = [...(files || [])];
            // İzinli türler ve sınır yüklenmeden seçilen dosya reddedilmesin.
            await this.loaded;
            for (const file of list) {
                const ext = file.name.split('.').pop().toLowerCase();
                if (!this.extensions.includes(ext)) {
                    toast.error(t('files.typeNotAllowed', { name: file.name }));
                    continue;
                }
                if (this.maxBytes && file.size > this.maxBytes) {
                    toast.error(t('files.tooBig', { name: file.name, size: formatBytes(this.maxBytes) }));
                    continue;
                }
                const job = { name: file.name, size: file.size };
                this.uploading.push(job);
                try {
                    const body = new FormData();
                    body.append('file', file);
                    this.items.unshift(await http.post(this.base, body, { timeout: 300000 }));
                } catch (error) {
                    toast.error(error);
                } finally {
                    this.uploading = this.uploading.filter((j) => j !== job);
                }
            }
            this.$dispatch('attachments-changed', { type, id, count: this.items.length });
        },

        async blob(item) {
            const res = await http.download(`/attachments/file/${item.id}`, undefined, { timeout: 300000 });
            return res.blob();
        },

        async readText(item) {
            return (await this.blob(item)).text();
        },

        async download(item) {
            try {
                const url = URL.createObjectURL(await this.blob(item));
                const a = Object.assign(document.createElement('a'), { href: url, download: item.name });
                document.body.append(a);
                a.click();
                a.remove();
                setTimeout(() => URL.revokeObjectURL(url), 10000);
            } catch (error) {
                toast.error(error);
            }
        },

        async showOnMap(item) {
            try {
                this.$dispatch('attachment-map', { item, text: await this.readText(item) });
            } catch (error) {
                toast.error(error);
            }
        },

        async remove(item) {
            if (!(await confirmAction({ title: t('files.deleteTitle'), message: t('files.deleteText', { name: item.name }), confirmText: t('ui.delete'), tone: 'danger' }))) return;
            try {
                await http.delete(`/attachments/file/${item.id}`);
                this.items = this.items.filter((i) => i.id !== item.id);
                this.$dispatch('attachments-changed', { type, id, count: this.items.length });
            } catch (error) {
                toast.error(error);
            }
        },
    };
}
