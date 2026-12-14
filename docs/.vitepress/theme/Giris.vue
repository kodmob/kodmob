<script setup>
// Ana sayfanın girişi: başlık ve yanında Jarvis'le örnek bir konuşma (okuma hemen, yazma onay kartıyla).
// Konuşma sayfa açılırken bir kez sırayla belirir; hareket azaltılmışsa hepsi baştan görünür.
import { withBase } from 'vitepress';
</script>

<template>
  <section class="km-acilis">
    <div class="km-giris-metin">
      <p class="km-giris-once">Gelecek burada.</p>
      <h1 class="km-giris-baslik">Yapay zekâ ile konuşabilen sistemler inşa edeceğiz.</h1>
      <p class="km-giris-ozet">
        Kodmob, kurumsal site ve çok kullanıcılı yönetim paneli çatısı. Siteniz yapay zekâ ajanlarına kendi araçlarını
        açar, panelde Jarvis sizinle konuşarak iş görür, kodu da yapay zekâyla birlikte yazarsınız. Açık kaynak;
        paylaşımlı hostinge sunucuda derleme gerekmeden kurulur.
      </p>
      <div class="km-giris-dugmeler">
        <a class="km-dugme km-dugme-ana" :href="withBase('/rehber/ilk-proje')">15 dakikada ilk proje</a>
        <a class="km-dugme" href="https://kodmob.github.io/kodmob-explore/">Keşfet: modüller ve bloklar</a>
        <a class="km-dugme km-dugme-sade" :href="withBase('/rehber/')">Ne yapmak istiyorsun?</a>
      </div>
    </div>

    <figure class="km-sohbet" aria-label="Yönetim panelinde Jarvis ile örnek bir konuşma">
      <div class="km-sohbet-ust">
        <span class="km-sohbet-simge" aria-hidden="true">
          <svg viewBox="0 0 24 24"><path d="M9.94 15.5A2 2 0 0 0 8.5 14.06l-6.14-1.58a.5.5 0 0 1 0-.96L8.5 9.94A2 2 0 0 0 9.94 8.5l1.58-6.14a.5.5 0 0 1 .96 0L14.06 8.5A2 2 0 0 0 15.5 9.94l6.14 1.58a.5.5 0 0 1 0 .96L15.5 14.06a2 2 0 0 0-1.44 1.44l-1.58 6.14a.5.5 0 0 1-.96 0z"/></svg>
        </span>
        <div><strong>Jarvis</strong><span>Yönetim paneli</span></div>
      </div>
      <div class="km-sohbet-akis">
        <p class="km-mesaj km-mesaj-kisi km-adim" style="--sira: 0">Eski /kampanya adresini yeni Fırsatlar sayfasına yönlendir.</p>
        <p class="km-mesaj km-mesaj-jarvis km-adim" style="--sira: 1">Kalıcı bir yönlendirme ekleyeceğim; arama motorları da yeni adrese geçer. Onaylıyor musun?</p>
        <div class="km-onay km-adim" style="--sira: 2">
          <p class="km-onay-ad"><code>redirect_create</code><span>Yazma işlemi, onayınla</span></p>
          <p class="km-onay-yol"><span>/kampanya</span><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg><span>/firsatlar</span><em>301</em></p>
          <div class="km-onay-dugmeler"><span class="km-onay-evet">Onayla</span><span>Vazgeç</span></div>
        </div>
        <p class="km-mesaj km-mesaj-jarvis km-adim" style="--sira: 3">Yapıldı. İstersen geri alabilirim.</p>
      </div>
    </figure>
  </section>
</template>
