/**
 * Adresler (/yonetim/adresler; 1.7; kodmob-core Modules\Addresses). İl ve ilçe seçilir (adres seçicinin üst iki düzeyi);
 * ilçenin mahalleleri (hazır veri ve sitenin ekledikleri) ve seçilen mahallenin cadde / sokakları. Sitenin eklediği
 * silinir, hazır veri silinmez. CSV ile içe aktarma (`il;ilce;mahalle;sokak`, .csv.gz de) ve dışa aktarma; büyük dosya
 * için `php artisan kodmob:addresses`. Seçilen ilçe tarayıcıda hatırlanır.
 */
import { api } from './api.js';
import { fieldErrors } from '../domain/errors.js';
import { toast } from '../ui/toast.js';
import { confirmAction } from '../ui/confirm/confirm.js';
import { addresses, mountAddress } from '../ui/address/address.js';
import { t } from '../shell/i18n.js';

const MEMORY = 'km.addresses.place';

const fold = (text) => String(text || '').replace(/I/g, 'ı').replace(/İ/g, 'i').toLocaleLowerCase('tr').trim();

function remembered() {
    try {
        return JSON.parse(localStorage.getItem(MEMORY) || '{}') || {};
    } catch {
        return {};
    }
}

export function kmAddresses() {
    let picker = null;
    return {
        place: { province: null, district: null },
        district: null,
        neighborhoods: [],
        loading: false,
        q: '',
        selected: '',
        streets: [],
        streetsLoading: false,
        newNeighborhood: '',
        newStreet: '',
        errors: {},
        busy: false,
        importing: false,
        result: null,

        init() {
            picker = mountAddress(this.$refs.place, {
                value: remembered(),
                levels: 'district',
                labels: { province: t('addresses.province'), district: t('addresses.district'), choose: t('addresses.choose') },
                onChange: (v) => this.choose(v),
            });
        },

        destroy() {
            picker?.destroy();
        },

        async choose(v) {
            if (v.district === this.place.district && v.province === this.place.province) return;
            this.place = { province: v.province, district: v.district };
            localStorage.setItem(MEMORY, JSON.stringify(this.place));
            this.selected = '';
            this.streets = [];
            await this.load();
        },

        async load() {
            if (!this.place.district) {
                this.district = null;
                this.neighborhoods = [];
                return;
            }
            this.loading = true;
            try {
                const body = await api.addressDistrict(this.place.district);
                this.district = body.district;
                this.neighborhoods = body.neighborhoods;
            } catch (error) {
                toast.error(error);
            } finally {
                this.loading = false;
            }
        },

        get filtered() {
            const q = fold(this.q);
            return q ? this.neighborhoods.filter((n) => fold(n.name).includes(q)) : this.neighborhoods;
        },

        get addedCount() {
            return this.neighborhoods.filter((n) => n.added).length;
        },

        async open(name) {
            this.selected = name;
            this.newStreet = '';
            this.errors = {};
            this.streetsLoading = true;
            try {
                this.streets = (await api.addressStreets(this.place.district, name)).items;
            } catch (error) {
                toast.error(error);
            } finally {
                this.streetsLoading = false;
            }
        },

        async addNeighborhood() {
            if (!this.newNeighborhood.trim() || this.busy) return;
            this.busy = true;
            this.errors = {};
            try {
                await api.addNeighborhood({ district: this.place.district, name: this.newNeighborhood });
                toast.success(t('addresses.neighborhoodAdded'));
                const name = this.newNeighborhood.trim();
                this.newNeighborhood = '';
                addresses.forget();
                await this.load();
                await this.open(name);
            } catch (error) {
                this.errors = fieldErrors(error);
                if (!Object.keys(this.errors).length) toast.error(error);
            } finally {
                this.busy = false;
            }
        },

        async addStreet() {
            if (!this.newStreet.trim() || !this.selected || this.busy) return;
            this.busy = true;
            this.errors = {};
            try {
                await api.addStreet({ district: this.place.district, neighborhood: this.selected, name: this.newStreet });
                toast.success(t('addresses.streetAdded'));
                this.newStreet = '';
                addresses.forget();
                await Promise.all([this.open(this.selected), this.load()]);
            } catch (error) {
                this.errors = fieldErrors(error);
                if (!Object.keys(this.errors).length) toast.error(error);
            } finally {
                this.busy = false;
            }
        },

        async removeNeighborhood(n) {
            if (!n.id || !(await confirmAction({ title: t('addresses.deleteNeighborhood'), message: t('addresses.deleteNeighborhoodText', { name: n.name, count: n.streets }), confirmText: t('ui.delete'), tone: 'danger' }))) return;
            try {
                await api.deleteNeighborhood(n.id);
                addresses.forget();
                if (this.selected === n.name) {
                    this.selected = '';
                    this.streets = [];
                }
                await this.load();
            } catch (error) {
                toast.error(error);
            }
        },

        async removeStreet(s) {
            if (!s.id || !(await confirmAction({ title: t('addresses.deleteStreet'), message: s.name, confirmText: t('ui.delete'), tone: 'danger' }))) return;
            try {
                await api.deleteStreet(s.id);
                addresses.forget();
                await Promise.all([this.open(this.selected), this.load()]);
            } catch (error) {
                toast.error(error);
            }
        },

        async importFile(event) {
            const file = event.target.files?.[0];
            event.target.value = '';
            if (!file) return;
            this.importing = true;
            this.result = null;
            try {
                this.result = await api.importAddresses(file);
                toast.success(t('addresses.imported', { neighborhoods: this.result.neighborhoods, streets: this.result.streets }));
                addresses.forget();
                await this.load();
                if (this.selected) await this.open(this.selected);
            } catch (error) {
                toast.error(error);
            } finally {
                this.importing = false;
            }
        },

        async exportFile(all) {
            try {
                const query = all ? { district: this.place.district, all: 1 } : (this.place.district ? { district: this.place.district } : {});
                const response = await api.exportAddresses(query);
                const blob = await response.blob();
                const a = Object.assign(document.createElement('a'), { href: URL.createObjectURL(blob), download: `adresler${query.district ? `-${query.district}` : ''}.csv` });
                a.click();
                URL.revokeObjectURL(a.href);
            } catch (error) {
                toast.error(error);
            }
        },
    };
}
