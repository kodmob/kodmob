/**
 * Şifre gücü (tahmin; tarayıcıda, sunucuya gitmez): 0 çok zayıf … 4 çok güçlü. Panelde şifre alanının altındaki
 * gösterge (Kullanıcılar). Asıl kural sunucuda (kodmob-core PasswordPolicy); bu yalnızca kişiye yol gösterir.
 *
 * Yaklaşım: karakter çeşidine göre olası tahmin sayısı (uzunluk × log2(küme)); yaygın şifre, kullanıcı adı, tek tür
 * karakter, tekrar ve ardışık dizi puanı düşürür.
 */
const COMMON = ['password', 'parola', 'sifre', 'şifre', 'qwerty', 'asdf', 'kodmob', 'admin', 'yonetici', 'yönetici', 'letmein', 'welcome', 'abc', 'test', 'deneme'];
const SEQUENCES = ['0123456789', 'abcdefghijklmnopqrstuvwxyz', 'qwertyuiop', 'asdfghjkl', 'zxcvbnm'];

export const STRENGTH_LABELS = ['Çok zayıf', 'Zayıf', 'Orta', 'Güçlü', 'Çok güçlü'];
export const STRENGTH_TONES = ['danger', 'danger', 'warning', 'success', 'success'];

/** Ardışık ya da tekrar eden karakter dizilerinin toplam uzunluğu (ör. "1234", "aaaa", "dcba"). */
function patternLength(lower) {
    let total = 0;
    let run = 1;
    for (let i = 1; i <= lower.length; i++) {
        const a = lower[i - 1];
        const b = lower[i];
        const step = b !== undefined && (a === b || SEQUENCES.some((s) => s.includes(a + b) || s.includes(b + a)));
        if (step) {
            run++;
        } else {
            if (run >= 3) total += run;
            run = 1;
        }
    }
    return total;
}

/**
 * @param {string} password
 * @param {{ username?: string }} [context]
 * @returns {{ score: 0|1|2|3|4, label: string, tone: string, bits: number }}
 */
export function passwordStrength(password, { username = '' } = {}) {
    const value = String(password || '');
    if (!value) return { score: 0, label: '', tone: '', bits: 0 };
    const lower = value.toLocaleLowerCase('tr');

    let pool = 0;
    if (/[a-zçğıöşü]/.test(value)) pool += 29;
    if (/[A-ZÇĞİÖŞÜ]/.test(value)) pool += 29;
    if (/\d/.test(value)) pool += 10;
    if (/[^\p{L}\d]/u.test(value)) pool += 33;
    // Tekrar, ardışık dizi, içinde geçen yaygın kelime ve kullanıcı adı neredeyse tahmin edilebilir: o kısım tek
    // karakter gibi sayılır.
    const name = username.length >= 3 ? username.toLocaleLowerCase('tr') : '';
    const words = [...COMMON.filter((w) => w.length >= 4), ...(name ? [name] : [])].filter((w) => lower.includes(w));
    const guessable = patternLength(lower) * 0.75 + words.reduce((n, w) => n + w.length - 1, 0);
    let bits = Math.max(1, value.length - guessable) * Math.log2(Math.max(pool, 2));

    // Harfleri yalnızca yaygın bir kelime ya da kullanıcı adı olan şifre (admin1234, ayse2026): çok zayıf.
    const letters = lower.replace(/[\d\W_]+/gu, '');
    if (COMMON.includes(letters) || (name && letters === name)) bits = Math.min(bits, 20);
    if (/^\d+$/.test(value)) bits = Math.min(bits, 24);
    // Kelime + sayı (Portakal2026, mehmet1975): en çok tahmin edilen kalıp; en fazla "Zayıf".
    if (/^\p{L}+\d{1,4}$/u.test(value)) bits = Math.min(bits, 39);

    const score = bits < 28 ? 0 : bits < 40 ? 1 : bits < 60 ? 2 : bits < 80 ? 3 : 4;
    return { score, label: STRENGTH_LABELS[score], tone: STRENGTH_TONES[score], bits: Math.round(bits) };
}
