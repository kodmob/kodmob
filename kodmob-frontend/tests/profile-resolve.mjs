/**
 * Node çözümleme kancası (profile-hook.mjs kaydeder): `@profile/x` → <etkin profil>/x; modül sayfalarının `kodmob`'u →
 * panel SDK'sı (public/panel/sdk.js; testte `globalThis.kodmob` önceden kurulur); modül bloklarının `/sdk/site.js`'i →
 * site SDK'sı (public/sdk/site.js; araçları `globalThis.kodmobSite`'tan, kullanılınca).
 */
import path from 'node:path';
import { pathToFileURL } from 'node:url';
import { PROFILE_DIR } from '../profile.js';

export async function resolve(specifier, context, next) {
    if (specifier.startsWith('@profile/')) {
        return next(pathToFileURL(path.join(PROFILE_DIR, specifier.slice('@profile/'.length))).href, context);
    }
    if (specifier === 'kodmob') {
        return next(new URL('../public/panel/sdk.js', import.meta.url).href, context);
    }
    if (specifier === '/sdk/site.js') {
        return next(new URL('../public/sdk/site.js', import.meta.url).href, context);
    }
    return next(specifier, context);
}
