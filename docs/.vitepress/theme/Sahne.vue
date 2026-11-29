<script setup>
// Ana sayfanın büyük görüntüsü: tarayıcı çerçevesinde panelin Genel bakışı, sitenin temasına göre açık ya da koyu.
import { useData, withBase } from 'vitepress';

const { isDark } = useData();
</script>

<template>
  <div class="km-sahne">
    <div class="km-sahne-isik" aria-hidden="true"></div>
    <figure class="km-tarayici km-sahne-kare">
      <div class="km-tarayici-bar" aria-hidden="true"><span></span><span></span><span></span><em>panel · Genel bakış</em></div>
      <img :src="withBase(isDark ? '/ekran/panel-genel-bakis-koyu.jpg' : '/ekran/panel-genel-bakis.jpg')" alt="Kodmob yönetim paneli: Genel bakış (sayı kartları, sıradaki adımlar)" width="1440" height="900" loading="eager" />
    </figure>
  </div>
</template>
