/**
 * Telefon uygulamasında anlık bildirim (Capacitor; kodmob-core Core\Push\Fcm). İki eklentiden hangisi varsa:
 * - `@capacitor-firebase/messaging` (`FirebaseMessaging`; çatının mobil kabuğu, mobile/): `getToken()` iki platformda da
 *   FCM jetonu verir (iOS'ta APNs'i Firebase çevirir);
 * - `@capacitor/push-notifications` (`PushNotifications`): `register()` + `registration` olayı (iOS'ta APNs jetonu döner;
 *   FCM'le göndermek için Android'de kullanın).
 * Uygulamanın WebView'unda tarayıcı aboneliği (Web Push) yoktur: site SDK'sının `push.subscribe()`'ı burada eklentiden
 * FCM jetonu alır ve sunucuya `{ kind: 'fcm', token }` gider. Modülün kodu iki ortamda da aynıdır:
 *
 *   await http.post('/members/push/subscribe', await push.subscribe(pushKey));
 *
 * Bildirime dokununca `data.url` açılır (yalnızca sitenin kendi adresi).
 */

/** Uygulamanın içindeysek push eklentisi (FirebaseMessaging önce); değilse null. */
export function nativePush(scope = globalThis) {
    const cap = scope.Capacitor;
    return cap?.isNativePlatform?.() ? cap.Plugins?.FirebaseMessaging || cap.Plugins?.PushNotifications || null : null;
}

/** FirebaseMessaging mi (jetonu `getToken()` verir, kayıt olayı yok)? */
const isFirebase = (plugin) => typeof plugin?.getToken === 'function' && typeof plugin?.register !== 'function';

/** Eklentinin izin durumu → tarayıcınınkiyle aynı adlar ('granted' | 'denied' | 'default'). */
export function permissionName(state) {
    return state === 'granted' ? 'granted' : state === 'denied' ? 'denied' : 'default';
}

/**
 * İzin ister, cihazı FCM'e kaydeder, jetonu döner. Kayıt olayı gelmezse `timeout` sonunda hata.
 *
 * @returns {Promise<{kind: 'fcm', token: string}>}
 */
export async function subscribeNative(plugin, timeout = 15000) {
    let permission = await plugin.checkPermissions();
    if (permission.receive !== 'granted' && permission.receive !== 'denied') permission = await plugin.requestPermissions();
    if (permission.receive !== 'granted') {
        throw Object.assign(new Error('Bildirim izni verilmedi. Telefonun ayarlarından uygulamaya bildirim izni verebilirsiniz.'), { code: 'denied' });
    }
    if (isFirebase(plugin)) {
        const result = await Promise.race([
            Promise.resolve(plugin.getToken()),
            new Promise((_, reject) => setTimeout(() => reject(new Error('Telefon bildirim servisine kaydolunamadı (zaman aşımı).')), timeout)),
        ]);
        if (!result?.token) throw new Error('Telefon bildirim servisine kaydolunamadı.');
        return { kind: 'fcm', token: result.token };
    }
    const token = await new Promise((resolve, reject) => {
        const handles = [];
        let timer = null;
        const finish = (fn, value) => {
            if (!timer) return;
            clearTimeout(timer);
            timer = null;
            handles.forEach((h) => Promise.resolve(h).then((x) => x?.remove?.()).catch(() => {}));
            fn(value);
        };
        timer = setTimeout(() => finish(reject, new Error('Telefon bildirim servisine kaydolunamadı (zaman aşımı).')), timeout);
        handles.push(plugin.addListener('registration', (t) => finish(resolve, t?.value || '')));
        handles.push(plugin.addListener('registrationError', (e) => finish(reject, new Error(e?.error || 'Telefon bildirim servisine kaydolunamadı.'))));
        Promise.resolve(plugin.register()).catch((e) => finish(reject, e));
    });
    if (!token) throw new Error('Telefon bildirim servisine kaydolunamadı.');
    return { kind: 'fcm', token };
}

/** Bildirime dokununca açılacak adres: yalnızca sitenin kendi yolu (`/…`, `//` değil). */
export function tapTarget(action) {
    const url = action?.notification?.data?.url;
    return typeof url === 'string' && url.startsWith('/') && !url.startsWith('//') ? url : '';
}

let listening = false;

/** Uygulamanın içinde: bildirime dokununca adresine git (bir kez kurulur). */
export function listenNativeTaps(scope = globalThis) {
    const plugin = nativePush(scope);
    if (!plugin || listening) return;
    listening = true;
    plugin.addListener(isFirebase(plugin) ? 'notificationActionPerformed' : 'pushNotificationActionPerformed', (action) => {
        const url = tapTarget(action);
        if (url) scope.location.assign(url);
    });
}
