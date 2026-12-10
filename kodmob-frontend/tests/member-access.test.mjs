/**
 * Üyenin rol ve yetki ifadesi (src/ui/site/member-access.js; `$store.member.can`): sunucudaki PortalRegistry::allows()
 * ile aynı kurallar (6.0'da portalın ön yüzü kalktı, ifade üyelik paketiyle 3g'ye dek yaşar).
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { canAccess } from '../src/ui/site/member-access.js';

test('canAccess: rol, yetki, kurum ve birleşik | ifadelerini değerlendirir', () => {
    assert.equal(canAccess('member', { signedIn: false }), false);
    assert.equal(canAccess('member', { signedIn: true }), true);
    assert.equal(canAccess('verified', { signedIn: true, verified: false }), false);
    assert.equal(canAccess('verified', { signedIn: true, verified: true }), true);

    const state = {
        signedIn: true,
        verified: true,
        roles: ['operator'],
        permissions: ['ops.view'],
        org: { id: 1, role: 'manager' },
    };

    assert.equal(canAccess('org', state), true);
    assert.equal(canAccess('org.manager', state), true);
    assert.equal(canAccess('org.owner', state), false);
    assert.equal(canAccess('role:operator', state), true);
    assert.equal(canAccess('role:supervisor', state), false);
    assert.equal(canAccess('perm:ops.view', state), true);
    assert.equal(canAccess('role:supervisor|org.manager', state), true);
});
