/**
 * Renk seçici (kmColor): hazır renkler ve özel renk. Kayda kimlik rengi vermek için (eczane, etiket, takvim kaynağı…);
 * takvimin noktası ve ısı haritasının hücresi bu rengi kullanır. Değer `#rrggbb` (boş: renk yok). Modül sayfasında:
 *
 *   <div x-data="kmColor()" x-modelable="value" x-model="form.color"><!--km:color--></div>
 *
 * `palette` verilmezse ayırt edilebilir 12 renk. `allowEmpty: true` "renk yok" seçeneği ekler.
 */
export const PALETTE = ['#2563EB', '#0891B2', '#0D9488', '#16A34A', '#65A30D', '#CA8A04', '#EA580C', '#DC2626', '#DB2777', '#9333EA', '#4F46E5', '#475569'];

const HEX = /^#[0-9a-f]{6}$/i;

export const normalizeColor = (value) => (HEX.test(String(value || '').trim()) ? String(value).trim().toUpperCase() : '');

export function kmColor(cfg = {}) {
    return {
        value: normalizeColor(cfg.value),
        palette: Array.isArray(cfg.palette) && cfg.palette.length ? cfg.palette.map(normalizeColor).filter(Boolean) : PALETTE,
        allowEmpty: !!cfg.allowEmpty,

        get custom() {
            return !!this.value && !this.palette.includes(this.value);
        },

        pick(color) {
            this.value = normalizeColor(color);
        },

        swatchStyle(color) {
            return { '--sw': color };
        },
    };
}
