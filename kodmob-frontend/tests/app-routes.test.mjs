/**
 * App'in adres tablosu (src/app/routes.js; 6.0, K23, K52): kök her dilde `app`, dil öneki sitenin; sayfa adları Türkçe
 * ve İngilizce, öbür dillerde İngilizce; öbür dilin adı ve sondaki `/` bu dilin adresine çevrilir. Hesabım'ın kökü
 * (`/app/hesabim`) ilk sekmesine, Profil'e döner (3f3). Bildirimler'in adresi sunucudaki AppUrl ile aynı (3f3b).
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { addPages, appUrl, href, isAppPath, match, pageName, useApp, appBase } from '../src/app/routes.js';

test('Türkçe kökte: Genel bakış kök, Hesabım\'ın sekmeleri /app/hesabim/…', () => {
    useApp({ base: '/app/', locale: 'tr' });
    assert.equal(appBase(), '/app/');
    assert.equal(href('overview'), '/app/');
    assert.equal(href('accountProfile'), '/app/hesabim/profil');
    assert.equal(href('accountSignIn'), '/app/hesabim/giris-yontemleri');
    assert.equal(href('accountSignIn', { sekme: 'x', bos: '' }), '/app/hesabim/giris-yontemleri?sekme=x');
    assert.equal(href('accountPrivacy'), '/app/hesabim/gizlilik');
    assert.equal(href('accountContact'), '/app/hesabim/iletisim');
    assert.deepEqual(
        [match('/app/').view, match('/app/hesabim/profil').view, match('/app/hesabim/giris-yontemleri').view, match('/app/yok').view],
        ['overview', 'accountProfile', 'accountSignIn', 'notFound'],
    );
    assert.equal(match('/app/hesabim/profil').canonical, null);
});

test('İngilizce önekli kökte İngilizce adlar; Almanca gibi öbür dillerde de İngilizce', () => {
    useApp({ base: '/en/app/', locale: 'en' });
    assert.equal(href('accountProfile'), '/en/app/account/profile');
    assert.equal(href('accountSignIn'), '/en/app/account/sign-in');
    assert.equal(href('accountPrivacy'), '/en/app/account/privacy');
    assert.equal(href('accountContact'), '/en/app/account/communication');
    assert.equal(match('/en/app/hesabim/iletisim').canonical, '/en/app/account/communication');
    assert.equal(match('/en/app/account/sign-in').view, 'accountSignIn');
    useApp({ base: '/de/app/', locale: 'de' });
    assert.equal(href('accountProfile'), '/de/app/account/profile');
    assert.ok(isAppPath('/de/app/account'));
    assert.ok(!isAppPath('/app/account'), 'başka dilin kökü bu sayfanın değil');
    assert.ok(!isAppPath('/de/apple'));
});

test('kanonik yazım: sondaki /, kök /app, Hesabım\'ın kökü, öbür dilin sayfa adı (sorgu korunur)', () => {
    useApp({ base: '/app/', locale: 'tr' });
    assert.equal(match('/app').canonical, '/app/');
    assert.equal(match('/app/hesabim/profil/').canonical, '/app/hesabim/profil');
    assert.equal(match('/app/hesabim').view, 'accountProfile');
    assert.equal(match('/app/hesabim').canonical, '/app/hesabim/profil');
    assert.equal(match('/app/account/sign-in', '?x=1').canonical, '/app/hesabim/giris-yontemleri?x=1');
    useApp({ base: '/en/app/', locale: 'en' });
    assert.equal(match('/en/app/hesabim/giris-yontemleri').canonical, '/en/app/account/sign-in');
    assert.equal(match('/en/app/account').canonical, '/en/app/account/profile');
});

test('appUrl: yönetim app\'in adresini kendi sayfasının durumuna dokunmadan kurar', () => {
    useApp({ base: '/en/app/', locale: 'en' });
    assert.equal(appUrl('accountSignIn', { base: '/app/', locale: 'tr' }), '/app/hesabim/giris-yontemleri');
    assert.equal(appUrl('accountProfile', { base: '/manage-site/app', locale: 'fr' }), '/manage-site/app/account/profile');
    assert.equal(href('accountSignIn'), '/en/app/account/sign-in', 'sayfanın kendi kökü değişmez');
});

test('Bildirimler (kişisel, K56): /app/bildirimler, /en/app/notifications; süzgeç sorgusu rotada', () => {
    useApp({ base: '/app/', locale: 'tr' });
    assert.equal(href('notifications', { durum: 'okunmamis' }), '/app/bildirimler?durum=okunmamis');
    const route = match('/app/bildirimler', '?durum=okunmamis&tur=task');
    assert.equal(route.view, 'notifications');
    assert.deepEqual(route.query, { durum: 'okunmamis', tur: 'task' });
    assert.deepEqual(match('/app/bildirimler').query, {});
    assert.equal(appUrl('notifications', { base: '/en/app/', locale: 'en' }), '/en/app/notifications');
    assert.equal(match('/app/notifications').canonical, '/app/bildirimler');
});

test('eski Hesabım bağlantısı (K65): kökte ?sayfa= sayfanın adresine, paketin anahtarı adres sayılır', () => {
    useApp({ base: '/app/', locale: 'tr' });
    addPages([{ key: 'orgs', path: { tr: 'kurumlarim', en: 'organizations' } }]);
    assert.equal(pageName('profile'), 'accountProfile');
    assert.equal(pageName('orgs'), 'orgs');
    assert.equal(pageName('yok'), null);
    // Sunucu /hesap/?sayfa=orgs&davet=… → /app/?sayfa=orgs&davet=… (sorgu korunur); app sayfaya çevirir.
    const route = match('/app/', '?sayfa=orgs&davet=ab12');
    assert.equal(route.view, 'orgs');
    assert.equal(route.canonical, '/app/kurumlarim?davet=ab12');
    assert.deepEqual(route.query, { davet: 'ab12' });
    assert.equal(match('/app/', '?sayfa=security').canonical, '/app/hesabim/giris-yontemleri');
    assert.equal(match('/app/', '?sayfa=bilinmeyen').canonical, '/app/', 'bilinmeyen anahtar Genel bakışta');
    assert.equal(match('/app/', '?sayfa=bilinmeyen').view, 'overview');
    // Sitenin menüsü paketin sayfasına anahtarıyla bağlanır.
    assert.equal(match('/app/orgs').canonical, '/app/kurumlarim');
    assert.equal(match('/app/profile').canonical, '/app/hesabim/profil');
    assert.equal(match('/app/').canonical, null);
});
