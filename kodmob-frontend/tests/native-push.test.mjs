/**
 * Telefon uygulamasında anlık bildirim (src/services/native-push.js): eklenti yalnızca uygulamanın içinde, izin ve
 * kayıt olayıyla jeton, bildirime dokununca yalnızca sitenin kendi adresi.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { listenNativeTaps, nativePush, permissionName, subscribeNative, tapTarget } from '../src/services/native-push.js';

/** Capacitor eklentisinin taklidi: izin, kayıt olayları. */
function fakePlugin({ permission = 'prompt', grant = 'granted', event = { name: 'registration', data: { value: 'jeton-123' } } } = {}) {
    const listeners = {};
    const removed = [];
    return {
        removed,
        checkPermissions: async () => ({ receive: permission }),
        requestPermissions: async () => ({ receive: grant }),
        addListener: async (name, fn) => {
            listeners[name] = fn;
            return { remove: () => removed.push(name) };
        },
        register: async () => {
            await Promise.resolve();
            if (event) listeners[event.name]?.(event.data);
        },
    };
}

test('eklenti yalnızca uygulamanın içinde', () => {
    const plugin = {};
    assert.equal(nativePush({}), null);
    assert.equal(nativePush({ Capacitor: { isNativePlatform: () => false, Plugins: { PushNotifications: plugin } } }), null);
    assert.equal(nativePush({ Capacitor: { isNativePlatform: () => true, Plugins: { PushNotifications: plugin } } }), plugin);
    assert.equal(nativePush({ Capacitor: { isNativePlatform: () => true, Plugins: {} } }), null);
    assert.equal(permissionName('prompt'), 'default');
    assert.equal(permissionName('denied'), 'denied');
});

test('izin verilince jeton sunucunun beklediği gövdeyle döner, dinleyiciler kaldırılır', async () => {
    const plugin = fakePlugin();
    assert.deepEqual(await subscribeNative(plugin), { kind: 'fcm', token: 'jeton-123' });
    await new Promise((r) => setTimeout(r, 0));
    assert.deepEqual(plugin.removed.sort(), ['registration', 'registrationError']);
});

test('izin yoksa ya da kayıt hata verirse hata', async () => {
    await assert.rejects(subscribeNative(fakePlugin({ grant: 'denied' })), (e) => e.code === 'denied');
    await assert.rejects(subscribeNative(fakePlugin({ permission: 'denied' })), (e) => e.code === 'denied');
    await assert.rejects(subscribeNative(fakePlugin({ event: { name: 'registrationError', data: { error: 'SERVICE_NOT_AVAILABLE' } } })), /SERVICE_NOT_AVAILABLE/);
    await assert.rejects(subscribeNative(fakePlugin({ event: null }), 20), /zaman aşımı/);
});

test('dokununca açılan adres yalnızca sitenin kendi yolu', () => {
    assert.equal(tapTarget({ notification: { data: { url: '/hesap/?sayfa=messages' } } }), '/hesap/?sayfa=messages');
    assert.equal(tapTarget({ notification: { data: { url: 'https://kotu.example/' } } }), '');
    assert.equal(tapTarget({ notification: { data: { url: '//kotu.example/' } } }), '');
    assert.equal(tapTarget({}), '');
});

/** FirebaseMessaging taklidi (çatının mobil kabuğu): jeton getToken()'dan, kayıt olayı yok. */
function fakeFirebase({ permission = 'granted', token = 'fcm-456', fail = null } = {}) {
    const listeners = {};
    return {
        listeners,
        checkPermissions: async () => ({ receive: permission }),
        requestPermissions: async () => ({ receive: permission }),
        getToken: async () => {
            if (fail) throw new Error(fail);
            return { token };
        },
        addListener: async (name, fn) => {
            listeners[name] = fn;
            return { remove() {} };
        },
    };
}

test('FirebaseMessaging varsa o seçilir ve jeton getToken() ile gelir', async () => {
    const firebase = fakeFirebase();
    const scope = { Capacitor: { isNativePlatform: () => true, Plugins: { PushNotifications: fakePlugin(), FirebaseMessaging: firebase } } };
    assert.equal(nativePush(scope), firebase);
    assert.deepEqual(await subscribeNative(firebase), { kind: 'fcm', token: 'fcm-456' });
    await assert.rejects(subscribeNative(fakeFirebase({ permission: 'denied' })), (e) => e.code === 'denied');
    await assert.rejects(subscribeNative(fakeFirebase({ token: '' })), /kaydolunamadı/);
    await assert.rejects(subscribeNative(fakeFirebase({ fail: 'SERVICE_NOT_AVAILABLE' })), /SERVICE_NOT_AVAILABLE/);
});

test('FirebaseMessaging: bildirime dokununca sitenin adresi açılır', async () => {
    const firebase = fakeFirebase();
    const opened = [];
    listenNativeTaps({ Capacitor: { isNativePlatform: () => true, Plugins: { FirebaseMessaging: firebase } }, location: { assign: (u) => opened.push(u) } });
    await new Promise((r) => setTimeout(r, 0));
    firebase.listeners.notificationActionPerformed({ notification: { data: { url: '/hesap/' } } });
    assert.deepEqual(opened, ['/hesap/']);
});
