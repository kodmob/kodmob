import { test } from 'node:test';
import assert from 'node:assert/strict';
import { formatAddress } from '../src/ui/address/format.js';

test('adres tek satır: mahalle "Mah." alır, boş parça düşer (sunucunun Addresses::format\'ı gibi)', () => {
    assert.equal(
        formatAddress({ neighborhood: ' Maden ', street: 'Çınar  Sokağı', number: '12' }, { districtName: 'Adalar', provinceName: 'İstanbul' }),
        'Maden Mah. Çınar Sokağı No: 12, Adalar / İstanbul',
    );
    assert.equal(formatAddress({ neighborhood: 'Merkez Mahallesi', street: 'Merkez Caddesi' }, { districtName: 'Adalar' }), 'Merkez Mahallesi Merkez Caddesi, Adalar');
    assert.equal(formatAddress({ neighborhood: 'Yeni Mah.' }), 'Yeni Mah.');
    assert.equal(formatAddress({}, { provinceName: 'Adana' }), 'Adana');
    assert.equal(formatAddress(), '');
});
