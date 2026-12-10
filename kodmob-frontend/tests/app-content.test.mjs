/**
 * App'te içerik (6.0 aşama 4b, K72): liste ve kayıt düzenleyicisi yönetimle aynı görünümler; adresler app'in
 * (`/app/icerik/<tür>`, `/app/icerik/<tür>/<kimlik>`, yeni kayıt `/app/olustur/<tür>`; İngilizcede `content`, `create`),
 * türün adres parçası yönetimin kuralıyla (Türkçede `slug`, İngilizcede adı). Menüde İçerik bölümü kişinin açabildiği
 * türlerden; kısa formla girdiği türler (`entry_types`, 4b2) Kayıtlarım olarak.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { addPages, hasRoute, href, match, useApp, useTypes } from '../src/app/routes.js';
import { SECTIONS, mediaAllowed, openableTypes } from '../src/app/meta.js';
import { href as navHref, useNav } from '../src/shell/nav.js';

const TYPES = {
    projects: { label: 'Projeler', slug: 'projeler', can: 'km_manage_projects', icon: 'briefcase' },
    posts: { label: 'Blog', slug: 'blog', can: 'km_manage_posts', icon: 'pencil' },
    pages: { label: 'Blok sayfaları', slug: 'blok-sayfalari', can: 'km_manage_pages', menu: false },
};

test('adresler: liste, kayıt, yeni kayıt; sorgu üçüncü değişken; bilinmeyen tür boş adres', () => {
    useApp({ base: '/app/', locale: 'tr' });
    useTypes(TYPES);
    assert.equal(href('list', { type: 'posts' }), '/app/icerik/blog');
    assert.equal(href('editor', { type: 'posts', id: 12 }), '/app/icerik/blog/12');
    assert.equal(href('editor', { type: 'posts', id: 0 }), '/app/olustur/blog');
    assert.equal(href('editor', { type: 'projects' }), '/app/olustur/projeler');
    assert.equal(href('editor', { type: 'posts', id: 12 }, { dil: 'en' }), '/app/icerik/blog/12?dil=en');
    assert.equal(href('list', { type: 'yok' }), '');
    // Parametresiz sayfada ikinci değişken sorgu (paketlerin SDK'sı: href('orgs', { kurum })).
    assert.equal(href('notifications', { durum: 'okunmamis' }), '/app/bildirimler?durum=okunmamis');
    assert.ok(hasRoute('list') && hasRoute('editor'));

    useApp({ base: '/en/app/', locale: 'en' });
    assert.equal(href('list', { type: 'posts' }), '/en/app/content/posts');
    assert.equal(href('editor', { type: 'posts', id: 3 }), '/en/app/content/posts/3');
    assert.equal(href('editor', { type: 'posts', id: 0 }), '/en/app/create/posts');
    // İngilizcede Türkçe parça da tanınır, bu dilinkine çevrilir.
    assert.equal(match('/en/app/content/posts').type, 'posts');
    assert.equal(match('/en/app/content/blog/3').canonical, '/en/app/content/posts/3');
    assert.equal(match('/en/app/icerik/blog').canonical, '/en/app/content/posts');
});

test('eşleme: tür ve kimlik rotada, görünüm yönetimin adıyla; öbür dilin kökü bu dile çevrilir', () => {
    useApp({ base: '/app/', locale: 'tr' });
    useTypes(TYPES);
    const list = match('/app/icerik/blog');
    assert.deepEqual([list.name, list.view, list.type, list.key, list.canonical], ['list', 'list', 'posts', 'list-posts', null]);
    const record = match('/app/icerik/blog/12', '?dil=en');
    assert.deepEqual([record.view, record.type, record.id, record.key, record.canonical], ['editor', 'posts', 12, 'editor-posts-12', null]);
    assert.deepEqual(record.query, { dil: 'en' });
    const blank = match('/app/olustur/projeler');
    assert.deepEqual([blank.view, blank.type, blank.id, blank.key], ['editor', 'projects', 0, 'editor-projects-0']);
    // Menüde olmayan tür adresinden açılır.
    assert.equal(match('/app/icerik/blok-sayfalari/4').type, 'pages');
    // Sondaki / ve İngilizce kök bu dilin yazımına (sorgu korunur).
    assert.equal(match('/app/icerik/blog/').canonical, '/app/icerik/blog');
    assert.equal(match('/app/content/blog/5', '?dil=de').canonical, '/app/icerik/blog/5?dil=de');
    assert.equal(match('/app/create/blog').canonical, '/app/olustur/blog');
    assert.equal(match('/app/icerik/posts').canonical, '/app/icerik/blog', 'türün adı da tanınır');
    // Bilinmeyen tür, geçersiz kimlik, fazla parça: bulunamadı.
    for (const path of ['/app/icerik/yok', '/app/icerik/blog/abc', '/app/icerik/blog/0', '/app/olustur/blog/3', '/app/icerik/blog/1/x', '/app/icerik']) {
        assert.equal(match(path).view, 'notFound', path);
    }
});

test('paketin sayfası içerik sayfalarının adını ve kökünü alamaz', () => {
    useApp({ base: '/app/', locale: 'tr' });
    const added = addPages([
        { key: 'list', path: { tr: 'listem', en: 'my-list' } },
        { key: 'kayitlar', path: { tr: 'icerik/kayitlar', en: 'records' } },
        { key: 'olusturucu', path: { tr: 'olusturucu', en: 'create' } },
        { key: 'ilanlar', path: { tr: 'ilanlarim', en: 'my-ads' } },
    ]);
    assert.deepEqual(added.map((p) => p.name), ['ilanlar']);
});

test('menü: İçerik bölümü Genel bakıştan sonra, kişinin yetkisi olan türlerden (menüde olmayan tür hariç)', () => {
    useApp({ base: '/app/', locale: 'tr' });
    useTypes(TYPES);
    const editor = { capabilities: ['km_manage_posts', 'km_manage_pages'] };
    assert.deepEqual(openableTypes(editor).map((t) => t.name), ['posts', 'pages']);
    const sections = SECTIONS(editor);
    assert.equal(sections[1].key, 'content');
    assert.deepEqual(sections[1].pages.map((p) => [p.key, p.view, p.type, p.href]), [['type:posts', 'list', 'posts', '/app/icerik/blog']]);
    assert.equal(sections[1].href, '/app/icerik/blog');
    // Yetkisi olmayan kişide bölüm yok; `a|b` koşulu herhangi biri.
    assert.equal(SECTIONS({ capabilities: [] }).some((s) => s.key === 'content'), false);
    assert.equal(SECTIONS(null).some((s) => s.key === 'content'), false);
    useTypes({ ...TYPES, ads: { label: 'İlanlar', slug: 'ilanlar', can: 'km_manage_ads|km_moderate_ads' } });
    assert.deepEqual(openableTypes({ capabilities: ['km_moderate_ads'] }).map((t) => t.name), ['ads']);
});

test('Kayıtlarım (4b2): kısa formla girilen tür menüde, `entry` işaretli; yetkisi olan tam düzenleyicide', () => {
    useApp({ base: '/app/', locale: 'tr' });
    useTypes({ ...TYPES, ads: { label: 'İlanlar', slug: 'ilanlar', can: 'km_manage_ads' } });
    const member = { capabilities: ['km_submit_content'], entry_types: ['ads', 'bilinmeyen'] };
    assert.deepEqual(openableTypes(member).map((t) => [t.name, !!t.entry]), [['ads', true]]);
    const content = SECTIONS(member).find((s) => s.key === 'content');
    assert.deepEqual(content.pages.map((p) => [p.type || p.key, p.href]), [['ads', '/app/icerik/ilanlar'], ['media', '/app/medya']]);
    const editor = { capabilities: ['km_manage_ads', 'km_submit_content'], entry_types: [] };
    assert.deepEqual(openableTypes(editor).map((t) => [t.name, !!t.entry]), [['ads', false]]);
});

test('ortak görünümlerin adresi yüzeyden (shell/nav.js): verilmeden boş', () => {
    assert.equal(navHref('list', { type: 'posts' }), '');
    useNav({ href: (name, params, query) => `${name}:${params.type}:${query.dil || ''}` });
    assert.equal(navHref('editor', { type: 'posts' }, { dil: 'en' }), 'editor:posts:en');
});

test('Kayıtlarım formu: sunucunun değeri forma, formdaki değer sunucuya (görsel kimlik, para metin, liste satır)', async () => {
    const { toApi, toForm } = await import('../src/app/entry-values.js');
    const image = { id: 7, src: '/m/7.jpg' };
    assert.equal(toForm({ type: 'image' }, image), image);
    assert.equal(toForm({ type: 'image' }, null), null);
    assert.equal(toApi({ type: 'image' }, image), 7);
    assert.equal(toApi({ type: 'image' }, null), 0);
    assert.deepEqual(toApi({ type: 'gallery' }, [image, { id: 9 }]), [7, 9]);
    assert.deepEqual(toForm({ type: 'terms' }, [3, 4]), ['3', '4']);
    assert.deepEqual(toApi({ type: 'terms' }, ['3', '4']), [3, 4]);
    assert.equal(toForm({ type: 'list' }, ['a', 'b']), 'a\nb');
    assert.deepEqual(toApi({ type: 'list' }, 'a\n\n b \n'), ['a', 'b']);
    assert.equal(toForm({ type: 'money' }, 0), '');
    assert.equal(typeof toForm({ type: 'money' }, 15050), 'string');
    assert.equal(toApi({ type: 'money' }, '150,50'), '150,50');
    assert.equal(toForm({ type: 'bool' }, undefined), false);
    assert.equal(toForm({ type: 'text' }, undefined), '');
});

test('Medya (4c, K78): adresi /app/medya, İçerik bölümünde türlerden sonra; görsel yetkisi ya da kısa form', () => {
    useApp({ base: '/app/', locale: 'tr' });
    useTypes({ ...TYPES, ads: { label: 'İlanlar', slug: 'ilanlar', can: 'km_manage_ads' } });
    assert.equal(href('media'), '/app/medya');
    assert.equal(match('/app/medya').view, 'media');
    assert.deepEqual(addPages([{ key: 'medyam', path: { tr: 'medya', en: 'my-media' } }]), []);
    const author = { capabilities: ['km_manage_posts', 'km_manage_media'], entry_types: [] };
    const member = { capabilities: ['km_submit_content'], entry_types: ['ads'] };
    const plain = { capabilities: ['km_submit_content'], entry_types: [] };
    assert.deepEqual([author, member, plain].map(mediaAllowed), [true, true, false]);
    assert.deepEqual(SECTIONS(member).find((s) => s.key === 'content').pages.map((p) => p.key), ['type:ads', 'media']);
    assert.equal(SECTIONS(plain).find((s) => s.key === 'content'), undefined);
    useApp({ base: '/en/app/', locale: 'en' });
    assert.equal(href('media'), '/en/app/media');
});
