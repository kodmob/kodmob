/**
 * Merhaba sayfasının bileşeni (şablon: merhaba.html; tanımdaki `panel`). Hazır ES modülü: derleme gerekmez, panelin
 * araçları SDK'dan (http, toast, confirmAction, href, navigate, fmt, pt, localSource). Uç: GET /api/v1/tools/merhaba.
 * Sayfa büyürse kaynağı panel/src/'ye taşıyıp `npm run module:build` ile derleyin (docs/arac-paketi.md).
 */
import { http, toast } from '/panel/sdk.js';

export function kmMerhaba() {
    return {
        message: '',
        loading: true,

        async init() {
            try {
                this.message = (await http.get('/tools/merhaba')).message;
            } catch (error) {
                toast.error(error);
            } finally {
                this.loading = false;
            }
        },
    };
}
