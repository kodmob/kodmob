/**
 * Kişinin baş harfleri (fotoğrafı yokken; sitenin kullanıcı menüsü ve alt menüsü, $store.member).
 */

/** "Ayşe Yılmaz" → "AY" */
export function initials(name) {
    const parts = String(name || '').trim().split(/\s+/).filter(Boolean);
    return (parts.length > 1 ? parts[0][0] + parts[parts.length - 1][0] : (parts[0] || '').slice(0, 2)).toLocaleUpperCase('tr');
}
