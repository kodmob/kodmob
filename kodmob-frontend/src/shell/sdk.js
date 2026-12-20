/**
 * Paketlerin SDK'sı (sürüm 1; /panel/sdk.js `window.kodmob`'u modül olarak dışa açar): yönetimde ve app'te aynı araçlar
 * (6.0 aşama 4d, K82: iş sayfaları app'te de açılır). Yüzeye özgü olan adresler (`href`, `hasRoute`, `navigate`,
 * `replaceUrl`) ve `surface` ('manage' ya da 'app'). Araç eklenebilir; kaldırma ya da imza değişikliği VERSION'u artırır.
 * `pt` (6.0 öncesinin metin çevirisi) uyumluluk için kalır: metni olduğu gibi döndürür. `serverSource` (6.2): sayfalı uçtan
 * tablo verisi (sayfa, arama, süzgeç sunucuda); `localSource` yalnızca sınırlı kümeler için. `t` (1.5): paketin istemci
 * metinleri (sözlüğün `client`'ı, şablona gömülü; shell/module-strings.js). `address` (1.7): il › ilçe › mahalle › sokak
 * seçici (`address.mount(öğe, seçenekler)`), listeler (`provinces`, `districts`, …) ve `format` (ui/address/address.js).
 */
import { http } from '../services/http.js';
import { formMemory } from '../services/form-memory.js';
import { toast } from '../ui/toast.js';
import { confirmAction } from '../ui/confirm/confirm.js';
import { copyText } from '../ui/clipboard.js';
import { deleteRecord } from '../ui/records/records.js';
import { localSource } from '../ui/grid/local-source.js';
import { serverSource } from '../ui/grid/server-source.js';
import { formatValue } from '../ui/chart/chart.js';
import { fmt } from '../domain/format.js';
import { fieldErrors } from '../domain/errors.js';
import { fromMinor, toMinor } from '../domain/money.js';
import { defineStatus, status, statusOptions } from '../domain/status.js';
import { geo } from '../domain/geo.js';
import { addresses, formatAddress, mountAddress } from '../ui/address/address.js';
import { activeLocaleCodes, localeLabels, relative } from '../panel/content-meta.js';
import { whenChanged } from '../panel/pulse.js';
import { t } from './module-strings.js';

const pt = (text) => text;

const address = Object.freeze({ ...addresses, mount: mountAddress, format: formatAddress });

/** Yüzeyin SDK'sı: `{ surface, href, hasRoute, navigate, replaceUrl }` yüzeyden. */
export function createSdk({ surface, href, hasRoute, navigate, replaceUrl }) {
    return Object.freeze({
        VERSION: 1, surface, http, toast, confirmAction, href, hasRoute, navigate, replaceUrl, fmt, pt, localSource, serverSource,
        activeLocales: activeLocaleCodes, localeLabels, status, statusOptions, defineStatus, relative, deleteRecord, formatValue, geo, formMemory,
        copyText, fieldErrors, whenChanged, fromMinor, toMinor, t, address,
    });
}
