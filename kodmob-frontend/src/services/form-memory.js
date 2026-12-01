/**
 * Form belleği (kodmob-core Auth\Services\FormMemory, /me/form-memory/{form}): kişinin bir formda daha önce yazdıkları.
 *
 *   const bellek = formMemory('cad.bilgi');
 *   await bellek.load();
 *   bellek.values.buro              // varsayılan sayılan alanın son değeri (yeni kayıtta doldurmak için)
 *   bellek.history('il')            // ['Adana', 'Mersin'] öneri listesi (en yeni başta)
 *   bellek.remember({ il, buro }, ['buro']);   // gecikmeli (1 sn), art arda yazım tek istek
 *
 * Kişiye özeldir, her cihazda aynıdır; kaydın kendi bilgisi değildir (o kayıtta saklanır). Gizli değer (şifre,
 * anahtar) gönderilmez. Sunucuya ulaşılamazsa bellek boş döner, form yine çalışır.
 */
import { http } from './http.js';

const BOS = () => ({ values: {}, history: {} });
const yuklenen = new Map(); // form → Promise (aynı sayfada bir kez)

export function formMemory(form) {
    let veri = null;
    let saat = null;
    let bekleyen = null;
    const yol = `/me/form-memory/${encodeURIComponent(form)}`;

    return {
        async load() {
            if (!yuklenen.has(form)) yuklenen.set(form, http.get(yol).catch(() => BOS()));
            veri = (await yuklenen.get(form)) || BOS();
            return veri;
        },

        get values() {
            return veri?.values || {};
        },

        history(alan) {
            return veri?.history?.[alan] || [];
        },

        /** Değerleri hatırlar (boş olmayanlar geçmişe; `defaults`'taki alanların son değeri varsayılan). */
        remember(values, defaults = []) {
            bekleyen = { values, defaults };
            clearTimeout(saat);
            saat = setTimeout(async () => {
                const govde = bekleyen;
                bekleyen = null;
                try {
                    veri = await http.put(yol, govde);
                    yuklenen.set(form, Promise.resolve(veri));
                } catch {
                    // bellek bir kolaylık: kaydedilemezse form etkilenmez
                }
            }, 1000);
        },

        async forget() {
            clearTimeout(saat);
            veri = await http.delete(yol).catch(() => BOS());
            yuklenen.set(form, Promise.resolve(veri));
        },
    };
}
