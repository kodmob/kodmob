/**
 * Kaydırınca belirme: `.reveal` öğesi görünür alana girince aşağıdan yukarı
 * süzülerek belirir. Sıra için `.reveal-delay-1…4`.
 *
 *     <div class="reveal">…</div>
 *     <article class="reveal reveal-delay-2">…</article>
 *
 * - Sayfa açıldığında zaten ekranda olan öğeler hemen görünür (yanıp sönme
 *   olmaz); ilk ekran için CSS'teki `.fade-up` yükleme animasyonu kullanılır.
 * - JavaScript yoksa ya da "hareketi azalt" açıksa içerik doğrudan görünür:
 *   gizleme yalnızca betiğin ekran dışında bulduğu öğede (`is-waiting`).
 * - Sonradan eklenen `.reveal` öğeleri de izlenir.
 */
const REDUCED_MOTION = '(prefers-reduced-motion: reduce)';

export function initReveal() {
    const pending = () => document.querySelectorAll('.reveal:not(.is-visible)');
    if (window.matchMedia(REDUCED_MOTION).matches || !('IntersectionObserver' in window)) {
        pending().forEach((el) => el.classList.add('is-visible'));
        return;
    }

    // Her öğenin ilk bildirimi (eşzamansız, tarayıcının zaten yaptığı yerleşimden sonra) konumunu verir: ekranda
    // olan hemen görünür, ekran dışındaki gizlenir (`is-waiting`) ve görünür alana girince belirir. Konumu
    // getBoundingClientRect ile okumak açılışta zorunlu yerleşim hesabı yaptırırdı (content-visibility ile atlanan
    // bölümler dahil).
    const seen = new WeakSet();
    const observer = new IntersectionObserver((entries) => {
        const height = window.innerHeight;
        for (const entry of entries) {
            const el = entry.target;
            const first = !seen.has(el);
            seen.add(el);
            // İlk bildirimde ekranın kenarına bir parça değen de görünür kalır (eşik ve kenar payı yalnızca kaydırırken).
            const inView = entry.isIntersecting || (first && entry.boundingClientRect.top < height && entry.boundingClientRect.bottom > 0);
            if (inView) {
                el.classList.remove('is-waiting');
                el.classList.add('is-visible');
                observer.unobserve(el);
            } else if (first) {
                el.classList.add('is-waiting');
            }
        }
    }, { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });

    pending().forEach((el) => observer.observe(el));

    new MutationObserver((mutations) => {
        for (const mutation of mutations) {
            for (const node of mutation.addedNodes) {
                if (!(node instanceof Element)) continue;
                if (node.matches('.reveal:not(.is-visible)')) observer.observe(node);
                node.querySelectorAll?.('.reveal:not(.is-visible)').forEach((el) => observer.observe(el));
            }
        }
    }).observe(document.body, { childList: true, subtree: true });
}
