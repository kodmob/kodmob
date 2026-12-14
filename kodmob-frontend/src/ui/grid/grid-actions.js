/**
 * Satır işlemlerinin satırdaki düğmeleri (ui/grid; saf, tarayıcısız sınanır: tests/grid.test.mjs). Kalanı "⋮" menüsünde.
 *
 * İkiye kadar işlem satırda; fazlasında birincil (`primary`, yoksa ilk) ve `inline: true` verilenler, `inline` yoksa
 * ilk vurgulu (`tone: 'primary'`). Tehlikeli (`tone: 'danger'`) işlem `inline` değilse, `menu: true` verilen hiç
 * satıra çıkmaz. Aynı işlem iki kez girmez: x-for'da yinelenen anahtar satırın düğmelerini hiç çizdirmez.
 *
 * @param {Array<{ key: string, tone?: string, primary?: boolean, inline?: boolean, menu?: boolean }>} actions satıra uyan işlemler
 * @param {string} hideKey genel "Sil"in anahtarı (daima menüde)
 */
export function inlineActions(actions, hideKey) {
    const list = actions.filter((a) => a.key !== hideKey && !a.menu && (a.tone !== 'danger' || a.inline));
    if (list.length <= 2) return list;
    const pinned = list.filter((a) => !a.primary && a.inline);
    const first = list.find((a) => a.primary) || list[0];
    const rest = pinned.length ? pinned.filter((a) => a.key !== first.key) : [list.find((a) => a.key !== first.key && a.tone === 'primary')];
    return [first, ...rest].filter(Boolean);
}
