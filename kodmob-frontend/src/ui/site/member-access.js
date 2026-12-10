/**
 * Kişinin rol ve yetki ifadesi (`$store.member.can(expr)`; site sayfalarında koşullu gösterim; Site üyeliğinin 5.x
 * portalından kalan ifade dili): asıl denetim her zaman sunucuda, burası yalnızca arayüzü süzer. 6.0'dan (3g5b) çekirdeğin oturumundan: rol kişinin rolü, yetkiler rolünün yetki adları (`/auth/me`);
 * sitede kurum bağlamı yok (`org` ifadeleri tutmaz; kurumun sayfaları app'te).
 */

const ORG_RANK = { member: 1, manager: 2, owner: 3 };

/**
 * `can` ifadesini değerlendirir:
 *   member | verified | org | org.manager | org.owner | role:<slug> | perm:<key> | a|b
 */
export function canAccess(expr, state = {}) {
    const raw = String(expr || '').trim();
    const signedIn = !!state.signedIn;
    if (!signedIn) return false;
    if (!raw || raw === 'member') return true;

    const roles = (state.roles || []).map((r) => String(r).toLowerCase());
    const permissions = (state.permissions || []).map((p) => String(p));
    const orgRole = state.org?.role ? String(state.org.role).toLowerCase() : '';
    const rank = ORG_RANK[orgRole] || 0;
    const verified = !!state.verified;

    const tokens = raw.split('|').map((t) => t.trim()).filter(Boolean);
    for (const token of tokens) {
        if (token === 'member') return true;
        if (token === 'verified' && verified) return true;
        if (token === 'org' && rank >= 1) return true;
        if (token === 'org.manager' && rank >= 2) return true;
        if (token === 'org.owner' && rank >= 3) return true;
        if (token.startsWith('role:') && roles.includes(token.slice(5).toLowerCase())) return true;
        if (token.startsWith('perm:') && permissions.includes(token.slice(5))) return true;
        if (permissions.includes(token) || roles.includes(token.toLowerCase())) return true;
    }
    return false;
}
