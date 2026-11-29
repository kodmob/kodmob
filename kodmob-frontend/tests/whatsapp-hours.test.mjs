// WhatsApp düğmesinin "çevrimiçi" hesabı (ui/whatsapp): hafta içi saatleri, hafta sonu günün kendi saati (byDay).
import test from 'node:test';
import assert from 'node:assert/strict';
import { isOpen } from '../src/ui/whatsapp/whatsapp.js';

// Türkiye saati UTC+3: 2026-11-21 Cumartesi, 2026-11-23 Pazartesi, 2026-11-22 Pazar.
const at = (iso) => new Date(iso);
const hours = { start: 9, end: 18, days: [1, 2, 3, 4, 5, 6], byDay: { 6: { start: 10, end: 16 } }, timezone: 'Europe/Istanbul' };

test('hafta içi start–end, cumartesi kendi saati, pazar kapalı', () => {
    assert.equal(isOpen(hours, at('2026-11-23T06:30:00Z')), true, 'Pzt 09:30');
    assert.equal(isOpen(hours, at('2026-11-23T15:30:00Z')), false, 'Pzt 18:30');
    assert.equal(isOpen(hours, at('2026-11-21T06:30:00Z')), false, 'Cmt 09:30 (10\'da açılır)');
    assert.equal(isOpen(hours, at('2026-11-21T10:00:00Z')), true, 'Cmt 13:00');
    assert.equal(isOpen(hours, at('2026-11-21T13:30:00Z')), false, 'Cmt 16:30');
    assert.equal(isOpen(hours, at('2026-11-22T10:00:00Z')), false, 'Pazar');
    // Eski biçim (byDay yok): yalnızca hafta içi.
    assert.equal(isOpen({ start: 9, end: 18, days: [1, 2, 3, 4, 5] }, at('2026-11-21T10:00:00Z')), false);
});
