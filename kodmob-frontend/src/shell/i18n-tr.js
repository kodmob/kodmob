/**
 * Türkçe sözlüğü eşzamanlı kurar: sözlüğü açılıştan önce indiremeyen sayfalar için (bileşen vitrini /_ui/panel/).
 * Adları yüklenirken kuran modüllerden (panel/meta.js) önce içe aktarılmalı.
 */
import tr from './lang/tr.json';
import { useDictionary } from './i18n.js';

useDictionary('tr', tr);
