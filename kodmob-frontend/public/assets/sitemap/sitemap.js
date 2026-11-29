/*
 * Site haritasının tarayıcıda okunabilir görünümü (kodmob-core Site\Render\Renderer::sitemapViewer). XML'in içindeki
 * XHTML <script> bu dosyayı yükler; XML okunur, yerine tablo çizilir: parçalar (dizin) ya da adresler, diller, görsel
 * sayısı, son güncelleme; arama kutusu. XSLT kullanılmaz (Chrome Kasım 2026'da kaldırdı). Arama motorları betiği
 * çalıştırmaz, ham XML'i okur. CSP: yalnızca aynı siteden betik ve stil; satır içi stil yok (sınıflar sitemap.css'te).
 */
(function () {
    var SM = 'http://www.sitemaps.org/schemas/sitemap/0.9';
    var XH = 'http://www.w3.org/1999/xhtml';
    var IMG = 'http://www.google.com/schemas/sitemap-image/1.1';
    var me = document.currentScript;
    var site = (me && me.getAttribute('data-site')) || location.host;
    var base = me ? me.getAttribute('src').replace(/sitemap\.js.*$/, '') : '/assets/sitemap/';

    function el(tag, attrs, children) {
        var node = document.createElementNS(XH, tag);
        Object.keys(attrs || {}).forEach(function (k) { node.setAttribute(k, attrs[k]); });
        (children || []).forEach(function (c) { if (c != null) node.appendChild(typeof c === 'string' ? document.createTextNode(c) : c); });
        return node;
    }
    function text(parent, ns, name) {
        var n = parent.getElementsByTagNameNS(ns, name)[0];
        return n ? n.textContent.trim() : '';
    }
    function when(iso) {
        if (!iso) return '';
        var m = iso.match(/^(\d{4}-\d{2}-\d{2})(?:T(\d{2}:\d{2}))?/);
        return m ? m[1] + (m[2] ? ' ' + m[2] : '') : iso;
    }
    function link(href) {
        return el('a', { href: href }, [decodeURI(href)]);
    }

    function render() {
        var root = document.documentElement;
        if (!root || root.namespaceURI !== SM) return;
        var index = root.localName === 'sitemapindex';
        var rows = [];
        var head;
        if (index) {
            head = ['Harita parçası', 'Son güncelleme'];
            Array.prototype.forEach.call(root.getElementsByTagNameNS(SM, 'sitemap'), function (s) {
                var loc = text(s, SM, 'loc');
                rows.push({ search: loc, cells: [link(loc), el('span', { class: 'time' }, [when(text(s, SM, 'lastmod'))])] });
            });
        } else {
            head = ['Adres', 'Diller', 'Görsel', 'Son güncelleme'];
            Array.prototype.forEach.call(root.getElementsByTagNameNS(SM, 'url'), function (u) {
                var loc = text(u, SM, 'loc');
                var langs = Array.prototype.map.call(u.getElementsByTagNameNS(XH, 'link'), function (l) {
                    return el('a', { class: 'lang', href: l.getAttribute('href'), title: l.getAttribute('href') }, [l.getAttribute('hreflang')]);
                });
                var images = u.getElementsByTagNameNS(IMG, 'image').length;
                rows.push({ search: loc, cells: [link(loc), el('span', {}, langs), images ? String(images) : '', el('span', { class: 'time' }, [when(text(u, SM, 'lastmod'))])] });
            });
        }

        var tbody = el('tbody', {}, rows.map(function (r) {
            var tr = el('tr', {}, r.cells.map(function (c) { return el('td', {}, [c]); }));
            r.tr = tr;
            return tr;
        }));
        var count = el('span', { class: 'count' }, [rows.length + (index ? ' parça' : ' adres')]);
        var search = el('input', { type: 'search', placeholder: 'Adreste ara…', 'aria-label': 'Adreste ara' });
        search.addEventListener('input', function () {
            var q = search.value.trim().toLocaleLowerCase('tr');
            var shown = 0;
            rows.forEach(function (r) {
                var on = !q || decodeURI(r.search).toLocaleLowerCase('tr').indexOf(q) !== -1;
                r.tr.classList.toggle('hidden', !on);
                if (on) shown++;
            });
            count.textContent = (q ? shown + ' / ' : '') + rows.length + (index ? ' parça' : ' adres');
        });

        var html = el('html', { lang: 'tr' }, [
            el('head', {}, [
                el('meta', { charset: 'utf-8' }),
                el('meta', { name: 'viewport', content: 'width=device-width, initial-scale=1' }),
                el('title', {}, ['Site haritası · ' + site]),
                el('link', { rel: 'stylesheet', href: base + 'sitemap.css' }),
            ]),
            el('body', {}, [
                el('header', {}, [
                    el('h1', {}, [site + ' — Site haritası']),
                    el('p', {}, [index
                        ? 'Bu dosya site haritasının dizinidir: her satır ayrı bir harita parçası. Parçaya tıklayınca adresleri görünür.'
                        : 'Arama motorlarına bildirilen sayfalar. Bu görünüm insanlar içindir; arama motorları arkadaki XML\'i okur.']),
                    // Parçanın içindeyken dizine dönüş (tek dosyalı haritada dizin yok).
                    el('div', { class: 'tools' }, [count, search, /^\/sitemap-.+\.xml$/.test(location.pathname) ? el('a', { href: '/sitemap.xml' }, ['← Dizin']) : null]),
                ]),
                el('main', {}, [el('table', {}, [el('thead', {}, [el('tr', {}, head.map(function (h) { return el('th', {}, [h]); }))]), tbody])]),
            ]),
        ]);
        document.replaceChild(html, root);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', render);
    } else {
        render();
    }
})();
