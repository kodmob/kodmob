/**
 * Geçiş anahtarı yardımcıları (src/services/webauthn.js): base64url, adres / tarayıcı uygunluğu, seçeneklerin
 * tarayıcıya ve sonucun sunucuya çevrilmesi.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { assertionJSON, creationOptions, fromBase64Url, passkeyError, passkeySupport, toBase64Url } from '../src/services/webauthn.js';

const bytes = (...b) => new Uint8Array(b).buffer;

test('base64url gidiş-dönüş, dolgusuz ve URL güvenli', () => {
    const raw = bytes(0xfb, 0xff, 0x00, 0x10, 0x3e);
    const text = toBase64Url(raw);
    assert.equal(text, '-_8AED4');
    assert.deepEqual(new Uint8Array(fromBase64Url(text)), new Uint8Array(raw));
});

test('geçiş anahtarı: IP adresinde, güvensiz bağlantıda ve desteksiz tarayıcıda nedeniyle kapalı', () => {
    const win = (host, secure = true) => ({ PublicKeyCredential: function () {}, navigator: { credentials: {} }, isSecureContext: secure, location: { hostname: host, port: '8090', pathname: '/panel/' } });
    assert.equal(passkeySupport(win('localhost')).ok, true);
    assert.equal(passkeySupport(win('panel.ornek.com')).ok, true);
    const ip = passkeySupport(win('127.0.0.1'));
    assert.equal(ip.ok, false);
    assert.match(ip.reason, /localhost:8090\/panel\//);
    assert.equal(ip.local, 'http://localhost:8090/panel/', 'bilgisayarın kendi adresinde tıklanabilir localhost bağlantısı');
    assert.equal(passkeySupport(win('192.168.1.20')).local, undefined, 'ağdaki IP\'de localhost önerilmez (telefonda başka cihaz)');
    assert.equal(passkeySupport(win('ornek.com', false)).ok, false);
    assert.equal(passkeySupport({ navigator: {} }).ok, false);
});

test('seçenekler ArrayBuffer\'a, sonuç base64url JSON\'a; vazgeçme sessiz', () => {
    const o = creationOptions({ challenge: 'AAEC', user: { id: 'AwQ', name: 'a', displayName: 'A' }, excludeCredentials: [{ type: 'public-key', id: 'BQY' }], rp: { id: 'localhost' } });
    assert.deepEqual([...new Uint8Array(o.challenge)], [0, 1, 2]);
    assert.deepEqual([...new Uint8Array(o.user.id)], [3, 4]);
    assert.deepEqual([...new Uint8Array(o.excludeCredentials[0].id)], [5, 6]);
    const json = assertionJSON({ rawId: bytes(1, 2), response: { clientDataJSON: bytes(3), authenticatorData: bytes(4), signature: bytes(5), userHandle: bytes() } });
    assert.deepEqual(json, { id: 'AQI', clientDataJSON: 'Aw', authenticatorData: 'BA', signature: 'BQ' });
    assert.equal(passkeyError({ name: 'NotAllowedError' }), '');
    assert.match(passkeyError({ name: 'InvalidStateError' }), /zaten kayıtlı/);
});
