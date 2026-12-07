/**
 * 3. Arayüz Portalı (`/app/`) yönlendirme ve yetki değerlendirme yardımcıları.
 *
 * PHP tarafındaki `App\Core\Portal\PortalRegistry::allows()` mantığının birebir istemci karşılığıdır
 * (gerçek güvenlik süzmesi her zaman sunucuda yapılır; burası yalnızca arayüzü ve özel proje sayfalarını
 * doğru göstermek içindir).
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

/**
 * Rota kalıbını (`nobetler`, `nobetler/:tab?`, `eczane/:id/duzenle`) derler.
 */
export function compilePortalPath(pattern) {
    const clean = String(pattern || '').replace(/^\/+|\/+$/g, '');
    if (!clean) return { regex: /^$/, params: [] };
    const params = [];
    const parts = clean.split('/');
    let regexStr = '^';
    parts.forEach((seg, idx) => {
        if (seg.startsWith(':') && seg.endsWith('?')) {
            params.push(seg.slice(1, -1));
            regexStr += idx === 0 ? '(?:([^/]+))?' : '(?:/([^/]+))?';
        } else if (seg.startsWith(':')) {
            params.push(seg.slice(1));
            regexStr += idx === 0 ? '([^/]+)' : '/([^/]+)';
        } else {
            const esc = seg.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
            regexStr += idx === 0 ? esc : `/${esc}`;
        }
    });
    regexStr += '$';
    return { regex: new RegExp(regexStr), params };
}

/**
 * Portal adresini eşler:
 *   /app/giris          → { kind: 'login' }
 *   /app/               → { kind: 'root' }
 *   /app/nobetler/ekim  → { kind: 'page', page, params: { tab: 'ekim' } }
 *   /app/yok            → { kind: 'notFound', rest: 'yok' }
 */
export function matchPortalRoute(pathname, pages = [], { basePath = '/app/', loginSegment = 'giris' } = {}) {
    const base = basePath.endsWith('/') ? basePath : `${basePath}/`;
    const cleanUrl = decodeURIComponent(String(pathname || '').split('?')[0]);
    const trimmedBase = base.slice(0, -1);

    let rest = '';
    if (cleanUrl === trimmedBase || cleanUrl === base) {
        return { kind: 'root', rest: '' };
    }
    if (cleanUrl.startsWith(base)) {
        rest = cleanUrl.slice(base.length).replace(/^\/+|\/+$/g, '');
    } else {
        rest = cleanUrl.replace(/^\/+|\/+$/g, '');
    }

    if (!rest) return { kind: 'root', rest: '' };
    if (rest === loginSegment || rest.startsWith(`${loginSegment}/`)) {
        return { kind: 'login', rest };
    }

    for (const page of pages) {
        const pattern = page.path || page.key;
        const { regex, params } = compilePortalPath(pattern);
        const m = rest.match(regex);
        if (m) {
            const matchedParams = {};
            params.forEach((name, i) => {
                if (m[i + 1] !== undefined) matchedParams[name] = m[i + 1];
            });
            return { kind: 'page', page, params: matchedParams, rest };
        }
    }

    return { kind: 'notFound', rest };
}

/** Portal içi temiz bağlantı üretir (varsayılan parametre segmentlerini temizler). */
export function portalHref(path = '', basePath = '/app/') {
    const base = basePath.endsWith('/') ? basePath : `${basePath}/`;
    const clean = String(path || '')
        .replace(/\/:[^/]+\?/g, '')
        .replace(/^\/+|\/+$/g, '');
    return clean ? `${base}${clean}` : base;
}

/**
 * Oturumsuz açılışta giriş sekmesi. Telefonla üyelik açıksa (members.phone_signup, SMS ayarlı) telefon birincil;
 * `?kip=giris` e-posta ve şifre, `?kip=kayit` kayıt (açıksa), `?kip=sifre` şifremi unuttum.
 */
export function authTabFor(kip, { phoneSignup = false, register = false } = {}) {
    if (kip === 'kayit' && register) return 'register';
    if (kip === 'sifre') return 'forgot';
    return kip === 'giris' || !phoneSignup ? 'login' : 'phone';
}
