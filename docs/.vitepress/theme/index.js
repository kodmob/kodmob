/**
 * Belgeler sitesinin teması: VitePress'in varsayılanı + ana sayfa vitrini (docs/index.md `layout: home`).
 *   home-hero-after      Sahne: büyük panel görüntüsü (açık / koyu temaya göre)
 *   home-features-after  Vitrin: yenilikler, ekranlar, telefon, sürüm çizelgesi, teknoloji
 * Görüntüler docs/public/ekran/ (tanıtım senaryosu üretir: E2E_TANITIM=1 npm run e2e -- tanitim).
 */
import DefaultTheme from 'vitepress/theme';
import { h } from 'vue';
import Sahne from './Sahne.vue';
import Vitrin from './Vitrin.vue';
import './vitrin.css';

export default {
    extends: DefaultTheme,
    Layout: () => h(DefaultTheme.Layout, null, {
        'home-hero-after': () => h(Sahne),
        'home-features-after': () => h(Vitrin),
    }),
};
