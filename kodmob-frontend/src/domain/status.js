/**
 * Durum sözlüğü: sunucudan gelen durum kodu → ekranda etiket,
 * ton, ikon. Renk tek başına anlam taşımaz: rozet her zaman metin ve ikonla
 * basılır. Tonlar `badge-<ton>` sınıflarına karşılık gelir.
 *
 *     <span class="badge" :class="status('content', row.status).cls"> …
 */
import { iconHref } from '../ui/icon.js';
import { t } from '../shell/i18n.js';

/** Etiket sözlük anahtarıyla, okunurken çevrilir (sitede tablo bileşeninin sözlüğü modül açıldıktan sonra iner). */
const S = (key, tone, icon) => ({ get label() { return t(key); }, tone, icon });

export const STATUS = {
    // İçerik (proje, hizmet, referans, blog)
    content: {
        publish: S('status.content.publish', 'success', 'check-circle'),
        future: S('status.content.future', 'primary', 'clock'),
        draft: S('status.content.draft', 'neutral', 'pencil'),
        // Üyenin girdiği türler (kodmob-core ContentType::memberEntry)
        pending: S('status.content.pending', 'warning', 'clock'),
        rejected: S('status.content.rejected', 'danger', 'ban'),
        expired: S('status.content.expired', 'neutral', 'clock'),
    },
    // Panel kullanıcıları
    user: {
        active: S('status.user.active', 'success', 'check-circle'),
        passive: S('status.user.passive', 'neutral', 'ban'),
        // Kaydı onay bekliyor (Üyelik › kayıt "onaylı"): Etkinleştir onaylar.
        pending: S('status.user.pending', 'warning', 'clock'),
    },
    // Güvenlik kayıtları (kodmob-core Security\SecurityLog)
    security: {
        login_failed: S('status.security.loginFailed', 'warning', 'alert-circle'),
        login_locked: S('status.security.loginLocked', 'danger', 'lock'),
        ip_login_limited: S('status.security.ipLoginLimited', 'danger', 'ban'),
        login_disabled: S('status.security.loginDisabled', 'warning', 'user'),
        waf_blocked: S('status.security.wafBlocked', 'danger', 'shield-check'),
        ip_denied: S('status.security.ipDenied', 'neutral', 'ban'),
        ip_auto_blocked: S('status.security.ipAutoBlocked', 'danger', 'ban'),
        token_reused: S('status.security.tokenReused', 'warning', 'alert-circle'),
        key_rotated: S('status.security.keyRotated', 'warning', 'refresh'),
    },
    // IP engeli kaynağı
    block: {
        manual: S('status.block.manual', 'primary', 'user'),
        auto: S('status.block.auto', 'danger', 'zap'),
    },
    // SEO
    redirect: {
        301: S('status.redirect.r301', 'primary', 'arrow-right'),
        302: S('status.redirect.r302', 'info', 'arrow-right'),
        307: S('status.redirect.r307', 'info', 'arrow-right'),
        410: S('status.redirect.r410', 'danger', 'ban'),
    },
    notFound: {
        new: S('status.notFound.new', 'warning', 'alert-circle'),
        redirected: S('status.notFound.redirected', 'success', 'check-circle'),
        ignored: S('status.notFound.ignored', 'neutral', 'eye-off'),
    },
    seoGrade: {
        good: S('status.seoGrade.good', 'success', 'check-circle'),
        ok: S('status.seoGrade.ok', 'warning', 'alert-circle'),
        bad: S('status.seoGrade.bad', 'danger', 'alert'),
    },
};

const UNKNOWN = S('status.unknown', 'neutral', 'help');

/**
 * Modülün durum sözlüğü (panel SDK'sı `defineStatus`): `defineStatus('stock', { low: { label: 'Az', tone: 'warning',
 * icon: 'alert-circle' } })`; sonra `status('stock', row.status)`. Çatının sözlüğündeki ad değiştirilemez.
 */
export function defineStatus(kind, map) {
    if (typeof kind !== 'string' || !map || typeof map !== 'object') throw new TypeError('defineStatus(ad, { değer: { label, tone, icon } })');
    if (BUILTIN.has(kind)) throw new Error(`"${kind}" çatının durum sözlüğü`);
    STATUS[kind] = Object.fromEntries(Object.entries(map).map(([value, d]) => [value, { label: String(d.label ?? value), tone: d.tone || 'neutral', icon: d.icon || 'help' }]));
}

const BUILTIN = new Set(Object.keys(STATUS));

/** @returns {{label:string, tone:string, icon:string, cls:string, href:string}} */
export function status(kind, value) {
    const def = STATUS[kind]?.[value] || (value ? { ...UNKNOWN, label: String(value) } : UNKNOWN);
    return { ...def, cls: `badge-${def.tone}`, href: iconHref(def.icon) };
}

/** Sekme ve filtre seçenekleri: [{ value, label }] */
export function statusOptions(kind) {
    return Object.entries(STATUS[kind] || {}).map(([value, def]) => ({ value, label: def.label }));
}
