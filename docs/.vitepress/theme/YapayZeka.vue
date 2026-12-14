<script setup>
// Ana sayfa: Kodmob'da yapay zekânın üç yeri (site, panel, kod). Her madde çatıda bugün olan bir özellik.
import { withBase } from 'vitepress';

const yerler = [
    {
        baslik: 'Siteniz ajanlarla konuşur',
        giris: 'Tarayıcıdaki ve aramadaki yapay zekâ, siteyi bir insan gibi gezmek zorunda kalmaz.',
        maddeler: [
            ['WebMCP', 'Site kendi araçlarını ("ürün ara", "randevu saatleri") tarayıcıdaki ajanlara tek tanımla tanıtır; ajan formu doldurmadan sorar.'],
            ['llms.txt ve yapısal veri', 'Site kendini dil modellerine anlatır; sayfalar, ürünler ve iletişim bilgisi makinenin okuyacağı biçimde.'],
            ['Yapay zekâ botları', 'SEO › Yapay zekâ: hangi bot hangi sayfayı okudu, hangisi robots.txt\'de engelli, site yapay zekâ cevaplarına hazır mı.'],
        ],
        bag: ['Site sayfaları', '/gelistirici/04-sayfalar'],
    },
    {
        baslik: 'Paneliniz sizi dinler',
        giris: 'Jarvis panelin içinde: yazdığınızı anlar, açık modüllerin araçlarıyla işi kendisi yapar.',
        maddeler: [
            ['Panelin bütün işleri', 'Araçlar panelin adreslerinden üretilir; yeni modül açılınca Jarvis onun işlerini de bilir.'],
            ['Önce onay', 'Okuma hemen, yazma onay kartıyla. Ne kadar kendi başına çalışacağını siz seçersiniz.'],
            ['Geri alınabilir', 'Jarvis\'in yaptığı her iş nedeniyle birlikte kayıtlı; yanlış adım geri alınır.'],
        ],
        bag: ['Jarvis aracı eklemek', '/gelistirici/03-modul#modül'],
    },
    {
        baslik: 'Kodunuzu birlikte yazarsınız',
        giris: 'Kodlama asistanı projenin kurallarını ilk günden bilir; tahmin etmez, kayıtlara bakar.',
        maddeler: [
            ['CLAUDE.md ve AGENTS.md', 'Her projede asistan rehberi: nereye ne yazılır, hangi test çalışır.'],
            ['Koddan üretilen sözleşme', 'Uçlar, yetkiler ve ayarlar OpenAPI ile; asistan uydurmaz, okur.'],
            ['Niyetten içerik türü', 'Alanları ve amacı anlatan bir dosyadan içerik türü, panel ekranı ve testi: kodmob:module --intent.'],
        ],
        bag: ['İstem kalıpları', '/ai/istemler'],
    },
];
</script>

<template>
  <section class="km-yz" aria-labelledby="km-yz-baslik">
    <h2 id="km-yz-baslik">Siteniz, paneliniz ve kodunuz yapay zekâyla konuşur</h2>
    <p class="km-yz-giris">Kodmob'da yapay zekâ sonradan eklenen bir sohbet kutusu değil; çatının üç katmanında, her projede hazır.</p>
    <div class="km-yz-izgara">
      <article v-for="yer in yerler" :key="yer.baslik" class="km-yz-kart">
        <h3>{{ yer.baslik }}</h3>
        <p class="km-yz-kart-giris">{{ yer.giris }}</p>
        <dl>
          <div v-for="[ad, aciklama] in yer.maddeler" :key="ad">
            <dt>{{ ad }}</dt>
            <dd>{{ aciklama }}</dd>
          </div>
        </dl>
        <a class="km-yz-bag" :href="withBase(yer.bag[1])">{{ yer.bag[0] }}</a>
      </article>
    </div>
  </section>
</template>
