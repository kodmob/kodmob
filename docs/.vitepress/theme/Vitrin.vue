<script setup>
// Ana sayfa vitrini (özellik kartlarının altı): panelin yüzü, ekranlar, telefon, Keşfet, 1.0 sözü, teknoloji yığını.
import { useData, withBase } from 'vitepress';

const { isDark } = useData();
const ekran = (ad) => withBase(`/ekran/${ad}.jpg`);
const KESFET = 'https://kodmob.github.io/kodmob-explore/';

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

// Keşfet'teki modüllerden örnekler (tam liste Keşfet'te).
const moduller = ['Mağaza', 'Rezervasyon', 'Oteller', 'Bülten', 'Mesajlar', 'Kurumlar', 'Görevler', 'Harita', 'Google ile giriş', 'Apple ile giriş', 'SMS ile giriş', 'Sosyal', 'Haber kaynakları', 'Stripe', 'PayTR', 'Lisans kilidi'];

const soz = [
    ['Korunan yüzey', 'Paket tanımı, kancalar, kayıtlar, adresler, bloklar, profil ve komutlar 1.x boyunca bozulmaz.'],
    ['Haberli kaldırma', 'Eskiyen bir şey çalışmayı sürdürür, uyarı verir ve ancak 2.0\'da kalkar.'],
    ['Tek komutla güncelleme', 'php artisan kodmob:upgrade; projenin kendi dosyalarına dokunulmaz.'],
];

const yigin = ['Laravel 12', 'PHP 8.4', 'Vite 7', 'Alpine.js 3', 'Tailwind CSS 4', 'Nunjucks', 'SQLite', 'MySQL / MariaDB', 'PostgreSQL', 'Web Push', 'PWA'];
</script>

<template>
  <div class="km-vitrin">
    <!-- panelin yüzü -->
    <section class="km-bolum km-iki" id="panel">
      <div class="km-metin">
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
        <h2>Telefonda da aynı panel</h2>
        <p class="km-giris">Panel bir PWA: ana ekrana eklenir, anlık bildirim alır. Alttaki yüzen çubuk en sık işleri, Menü düğmesi bütün sayfaları açar.</p>
        <ul class="km-liste km-liste-kisa">
          <li><strong>Anlık bildirim</strong><span>Web Push; telefon uygulamasına FCM.</span></li>
          <li><strong>Dokunmaya göre</strong><span>Büyük dokunma hedefleri, tek elle kullanılan alt çubuk.</span></li>
        </ul>
      </div>
    </section>

    <!-- Keşfet -->
    <section class="km-bolum km-kesfet">
      <div class="km-kesfet-metin">
        <h2>Gerekeni Keşfet'ten ekleyin</h2>
        <p class="km-giris">Mağazadan rezervasyona, mesajlaşmadan SMS ile girişe: modüller ve sayfa blokları yönetim panelinde Araç Pazarı › Keşfet'ten tek tıkla kurulur, proje başına açılıp kapanır.</p>
        <a class="km-dugme km-dugme-ana" :href="KESFET">Keşfet'i aç</a>
      </div>
      <ul class="km-kesfet-liste" aria-label="Keşfet'teki modüllerden bazıları">
        <li v-for="m in moduller" :key="m">{{ m }}</li>
      </ul>
    </section>

    <!-- 1.0 sözü -->
    <section class="km-bolum">
      <h2>1.0 ile verilen söz</h2>
      <p class="km-giris km-orta">Kodmob üstüne kurduğunuz proje ve yazdığınız paket, çatı güncellenince bozulmaz. Paketler <code>&gt;=1.0 &lt;2</code> aralığıyla kurulur.</p>
      <div class="km-soz">
        <div v-for="[baslik, aciklama] in soz" :key="baslik"><strong>{{ baslik }}</strong><p>{{ aciklama }}</p></div>
      </div>
      <p class="km-giris km-orta"><a :href="withBase('/gelistirici/11-kararlilik')">Sürüm sözünün tamamı</a> ve <a :href="withBase('/degisiklikler')">sürüm geçmişi</a>.</p>
    </section>

    <!-- teknoloji -->
    <section class="km-bolum km-yigin">
      <h2>Tanıdık, sade bir yığın</h2>
      <ul><li v-for="t in yigin" :key="t">{{ t }}</li></ul>
      <p class="km-giris km-orta">Paylaşımlı hostinge sunucuda derleme gerekmeden kurulur; tek kurulumdan birden çok proje.</p>
    </section>
  </div>
</template>
