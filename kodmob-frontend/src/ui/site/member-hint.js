/**
 * Üye oturumunun ipucu çerezi (kodmob-core Members::HINT_COOKIE): yalnızca "oturum var olabilir" der, kişisel bilgi
 * taşımaz; yoksa üyeye özel istek atılmaz. Ve üyenin baş harfleri (avatar yokken). $store.member (member.js) kullanır.
 */
export const HINT = 'km_member_hint';

export function hasHint(cookie = typeof document !== 'undefined' ? document.cookie : '') {
    return cookie.split(';').some((part) => part.trim().startsWith(`${HINT}=`) && part.trim() !== `${HINT}=`);
}

export function clearHint() {
    document.cookie = `${HINT}=; Path=/; Max-Age=0; SameSite=Lax`;
}

/** "Ayşe Yılmaz" → "AY" */
export function initials(name) {
    const parts = String(name || '').trim().split(/\s+/).filter(Boolean);
    return (parts.length > 1 ? parts[0][0] + parts[parts.length - 1][0] : (parts[0] || '').slice(0, 2)).toLocaleUpperCase('tr');
}
