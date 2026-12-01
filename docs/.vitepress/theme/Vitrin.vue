<script setup>
// Ana sayfa vitrini (özellik kartlarının altı): yenilikler, ekranlar, telefon, sürüm çizelgesi, teknoloji yığını.
import { useData, withBase } from 'vitepress';

const { isDark } = useData();
const ekran = (ad) => withBase(`/ekran/${ad}.jpg`);

const yeni = [
    ['Uygulama başlatıcı', 'Sabit yan menü yok: logonun solundaki noktalı düğme menüyü yüzen, oval bir kart olarak açar. İçerik ekranın tamamını kullanır.'],
    ['Temaya uyan panel', 'Menü, kartlar ve grafikler açık ve koyu temada kendi renkleriyle; sistem tercihini izler.'],
    ['Sade üst bar', 'Geniş arama (Ctrl K), tek satır tarih ve saat, Hızlı işlem, bildirimler; sayfa adı geniş ekranda.'],
    ['Telefonda yüzen menü', 'Altta oval, boşluklu çubuk; Menü düğmesi aynı başlatıcıyı açar.'],
];

const ekranlar = [
    ['panel-gorev-panosu', 'Görev panosu', 'Atama, teslim tarihi, öncelik ve onay; liste ya da pano.'],
    ['panel-takvim', 'Takvim', 'Görevlerin teslim tarihleri ay görünümünde.'],
    ['panel-baslatici', 'Başlatıcı menü', 'Bölümler açılır kapanır, sayfalar döşeme; rozetler bekleyen işi gösterir.'],
];

const surumler = [
    ['4.3', 'Aralık 2026', 'Tek komut, işe yarayan belgeler', 'npm run new kurulu projede menü açar: mobil uygulama ya da masaüstü programı ekle. "Ne yapmak istiyorsun?" rehberleri.'],
    ['4.2', 'Aralık 2026', 'Form belleği', 'Panelin formları kişinin son değerlerini hatırlar; çatı güncellemesi .gitignore kurallarını da getirir.'],
    ['4.1', 'Kasım 2026', 'Birlikte çalışma', 'Aynı ekrandaki personeli görmek, kayıtta çakışma koruması, yerel siteyi aynı ağdaki telefona açmak.'],
    ['4.0', 'Kasım 2026', 'Dile göre panel adresleri', 'Panel adresleri panel diline göre; komut ve betik adları İngilizce.'],
    ['3.7', 'Kasım 2026', 'Masaüstü, mobil ve AGPL', 'Başlangıç tarifleri, çevrim dışı masaüstü programı, Android ve iOS uygulama kabuğu; GNU AGPL-3.0 lisansı.'],
    ['3.6', 'Kasım 2026', 'Şifresiz giriş', 'Geçiş anahtarı (passkey) ile giriş, panelde şifremi unuttum.'],
    ['3.5', 'Kasım 2026', 'Panelin yeni yüzü', 'Uygulama başlatıcı menü, temaya uyan menü, sade üst bar, telefonda yüzen alt menü.'],
    ['3.4', 'Kasım 2026', 'Güvenlik ve yapay zekâ ajanları', 'WebMCP ile sitenin araçları ajanlara; rol yükseltme koruması, sınırlı 404 önbelleği, paket kurma yalnızca Yönetici.'],
    ['3.3', 'Kasım 2026', 'Sitede üye deneyimi', 'Sağ üstte kullanıcı menüsü, telefonda yüzen alt menü, üye paneli.'],
    ['3.2', 'Kasım 2026', 'İş yönetimi ve harita', 'Görevler, Takvim, Onaylar; yeni Genel bakış ve grafik bileşenleri; dosya ekleri; harita ve koordinat dönüşümleri.'],
    ['3.0', 'Ekim 2026', 'Açık kaynak', 'Başlangıç profili, geliştirici belgeleri ve araç paketleri; 3.1 ile Keşfet kataloğu.'],
];

const yigin = ['Laravel 12', 'PHP 8.4', 'Vite 7', 'Alpine.js 3', 'Tailwind CSS 4', 'Nunjucks', 'SQLite', 'MySQL / MariaDB', 'PostgreSQL', 'Web Push', 'PWA'];
</script>

<template>
  <div class="km-vitrin">
    <!-- panelin yüzü (sürüme bağlı değil; yenilikler sürüm çizelgesinde) -->
    <section class="km-bolum km-iki" id="yenilikler">
      <div class="km-metin">
        <p class="km-rozet">Panel</p>
        <h2>Yüzen menü, sade bir panel</h2>
        <p class="km-giris">Panel, ekranın her pikselini işinize ayırıyor. Menü ihtiyaç duyduğunuzda açılan bir kart; kapandığında yerini içeriğe bırakıyor.</p>
        <ul class="km-liste">
          <li v-for="[baslik, aciklama] in yeni" :key="baslik"><strong>{{ baslik }}</strong><span>{{ aciklama }}</span></li>
        </ul>
      </div>
      <figure class="km-tarayici km-egik">
        <div class="km-tarayici-bar" aria-hidden="true"><span></span><span></span><span></span><em>Menü</em></div>
        <img :src="ekran(isDark ? 'panel-baslatici-koyu' : 'panel-baslatici')" alt="Uygulama başlatıcı menü açık: proje seçici, bölümler ve sayfa döşemeleri" width="1440" height="900" loading="lazy" />
      </figure>
    </section>

    <!-- ekranlar -->
    <section class="km-bolum">
      <p class="km-rozet">Her işin ekranı</p>
      <h2>Ekibiniz için hazır çalışma alanı</h2>
      <p class="km-giris km-orta">İçerik, gelen talepler ve ekibin işleri aynı panelde. Kartlar ve grafikler gerçek veriden; her sayfa yetkiye göre süzülür.</p>
      <div class="km-izgara">
        <figure v-for="[ad, baslik, aciklama] in ekranlar" :key="ad" class="km-kart">
          <div class="km-kart-gorsel"><img :src="ekran(ad)" :alt="baslik" width="1440" height="900" loading="lazy" /></div>
          <figcaption><strong>{{ baslik }}</strong><span>{{ aciklama }}</span></figcaption>
        </figure>
      </div>
    </section>

    <!-- telefon -->
    <section class="km-bolum km-iki km-ters">
      <div class="km-telefonlar">
        <figure class="km-telefon"><img :src="ekran('panel-telefon')" alt="Telefonda Genel bakış ve yüzen alt menü" width="390" height="844" loading="lazy" /></figure>
        <figure class="km-telefon km-telefon-arka"><img :src="ekran('panel-telefon-menu')" alt="Telefonda başlatıcı menü" width="390" height="844" loading="lazy" /></figure>
      </div>
      <div class="km-metin">
        <p class="km-rozet">Her ekranda</p>
        <h2>Telefonda da aynı panel</h2>
        <p class="km-giris">Panel bir PWA: ana ekrana eklenir, anlık bildirim alır. Alttaki yüzen çubuk en sık işleri, Menü düğmesi bütün sayfaları açar.</p>
        <ul class="km-liste km-liste-kisa">
          <li><strong>Anlık bildirim</strong><span>Web Push; telefon uygulamasına FCM.</span></li>
          <li><strong>Dokunmaya göre</strong><span>Büyük dokunma hedefleri, tek elle kullanılan alt çubuk.</span></li>
        </ul>
      </div>
    </section>

    <!-- sürüm çizelgesi -->
    <section class="km-bolum">
      <p class="km-rozet">Sürüm sürüm</p>
      <h2>Sürekli gelişen bir çatı</h2>
      <p class="km-giris km-orta">Projeler yeni sürümü tek komutla alır: <code>php artisan kodmob:upgrade --from=kodmob-x.y.z.zip</code>. Projenin kendi dosyalarına dokunulmaz.</p>
      <ol class="km-cizelge">
        <li v-for="[no, tarih, baslik, aciklama] in surumler" :key="no">
          <span class="km-surum">{{ no }}</span>
          <div><strong>{{ baslik }}</strong> <em>{{ tarih }}</em><p>{{ aciklama }}</p></div>
        </li>
      </ol>
      <p class="km-giris km-orta"><a href="degisiklikler">Bütün sürümler ve ayrıntıları: Sürüm geçmişi →</a></p>
    </section>

    <!-- teknoloji -->
    <section class="km-bolum km-yigin">
      <p class="km-rozet">Altyapı</p>
      <h2>Tanıdık, sade bir yığın</h2>
      <ul><li v-for="t in yigin" :key="t">{{ t }}</li></ul>
      <p class="km-giris km-orta">Paylaşımlı hostinge sunucuda derleme gerekmeden kurulur; tek kurulumdan birden çok proje.</p>
    </section>
  </div>
</template>
