/**
 * İçerik türleri (6.0, K72): tek kaynak, iki yüzeyde. Projenin türleri (profilin panel.js `TYPES`) önce, paketlerinki
 * (sunucunun `/extensions` listesi; runtime-pages.js) ardından, çatınınkiler (extension.js) sonda. Yönetimin menüsü ve
 * adresleri (project.js, types.js), app'in menüsü ve adresleri (app/boot.js) ve içerik görünümleri (liste, kayıt
 * düzenleyicisi) buradan okur. Yüzeyin giriş dosyası paketlerin listesini bu modül yüklenmeden indirir.
 */
import * as profile from '@profile/panel.js';
import { panelTypes } from './extension.js';
import { runtimeTypes } from './runtime-pages.js';

const OWN = new Set(Object.keys(panelTypes(profile.TYPES)));

export const TYPES = panelTypes(profile.TYPES, runtimeTypes(OWN));
