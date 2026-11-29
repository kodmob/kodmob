/**
 * WebMCP: sayfa, tarayıcıdaki yapay zekâ ajanlarına kendi araçlarını tanıtır ("ürün ara", "randevu
 * saatlerini getir"). W3C topluluk taslağı; Chrome'da deneme aşamasında (`document.modelContext`, eski adı `navigator.modelContext`).
 * Desteklemeyen tarayıcıda hiçbir şey yapmaz: çağıranın ayrıca denetlemesi gerekmez.
 *
 *   registerTool({
 *     name: 'urun_ara',                           // küçük harf, rakam, _ ve -
 *     description: 'Mağazada ürün arar…',          // ajan aracı bununla seçer
 *     inputSchema: { type: 'object', properties: { q: { type: 'string' } }, required: ['q'] },
 *     execute: async ({ q }) => ({ … }),            // dönen değer ajana gider (kişisel veri vermeyin)
 *   });
 *
 * Dönüş: kaydı kaldıran işlev; destek yoksa ya da kayıt başarısızsa null. Tanım hatalıysa (ad, açıklama, execute)
 * her tarayıcıda TypeError: hata geliştirirken görünsün.
 */

const NAME = /^[a-z][a-z0-9_-]{1,63}$/;

/** Tarayıcının WebMCP nesnesi (yoksa null). */
export function modelContext() {
    return globalThis.document?.modelContext || globalThis.navigator?.modelContext || null;
}

export function registerTool(definition) {
    const { name, description, inputSchema, execute, annotations } = definition || {};
    if (typeof name !== 'string' || !NAME.test(name)) throw new TypeError(`webmcp: araç adı küçük harf, rakam, _ ve - olmalı: ${name}`);
    if (typeof description !== 'string' || !description.trim()) throw new TypeError(`webmcp: ${name} için açıklama gerekli`);
    if (typeof execute !== 'function') throw new TypeError(`webmcp: ${name} için execute işlevi gerekli`);
    const context = modelContext();
    if (typeof context?.registerTool !== 'function') return null;
    const tool = {
        name,
        description: description.trim(),
        inputSchema: inputSchema && typeof inputSchema === 'object' ? inputSchema : { type: 'object', properties: {} },
        execute,
        ...(annotations && typeof annotations === 'object' ? { annotations } : {}),
    };
    try {
        const registration = context.registerTool(tool);
        return () => {
            try {
                if (typeof registration?.unregister === 'function') registration.unregister();
                else context.unregisterTool?.(name);
            } catch {
                // Sayfa kapanırken kaldırılamadı: tarayıcı sayfayla birlikte siler.
            }
        };
    } catch (error) {
        // Taslak değişebilir: sayfa çalışmaya devam eder.
        console.warn('[webmcp] araç kaydedilemedi:', name, error);
        return null;
    }
}
