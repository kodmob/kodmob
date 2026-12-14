/**
 * Belgeler sitesinin teması: VitePress'in varsayılanı + ana sayfa (docs/index.md `layout: home`, hero'suz).
 *   home-hero-before     Giris: başlık ve Jarvis'le örnek konuşma
 *   home-hero-after      YapayZeka (site, panel, kod) ve Sahne (büyük panel görüntüsü, açık / koyu temaya göre)
 *   home-features-before özellik kartlarının başlığı
 *   home-features-after  Vitrin: panelin yüzü, ekranlar, telefon, Keşfet, 1.0 sözü, teknoloji
 * Yazı tipi Kodmob'un paneliyle aynı (Google Sans Flex, public/fonts/). Görüntüler docs/public/ekran/ (tanıtım
 * senaryosu üretir: E2E_TANITIM=1 npm run e2e -- tanitim).
 */
import DefaultTheme from 'vitepress/theme';
import { h } from 'vue';
import Giris from './Giris.vue';
import Sahne from './Sahne.vue';
import Vitrin from './Vitrin.vue';
import YapayZeka from './YapayZeka.vue';
import './vitrin.css';

export default {
    extends: DefaultTheme,
    Layout: () => h(DefaultTheme.Layout, null, {
        'home-hero-before': () => h(Giris),
        'home-hero-after': () => [h(YapayZeka), h(Sahne)],
        // Özellik kartlarının başlığı (VitePress kartları başlıksız).
        'home-features-before': () => h('div', { class: 'km-ozellik-baslik' }, [
            h('h2', 'Kurumsal bir projenin istediği her şey hazır'),
            h('p', 'Siz yalnızca projenize özgü kodu yazın; gerisi her kurulumda gelir.'),
        ]),
        'home-features-after': () => h(Vitrin),
    }),
};
