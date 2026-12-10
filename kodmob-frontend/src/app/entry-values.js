/**
 * Kayıtlarım formunun değerleri (app/entries.js; 4b2): sunucunun kısa form değeri (Modules\Content\MemberEntry::item)
 * ile formdaki değer arasında. Bağımlılıksız (Node testleri açar).
 */
import { fromMinor } from '../domain/money.js';

/** Sunucudan gelen değer → formdaki değer. */
export function toForm(field, value) {
    if (field.type === 'money') return value ? fromMinor(value) : '';
    if (field.type === 'multiselect' || field.type === 'terms') return (value || []).map(String);
    if (field.type === 'list') return (value || []).join('\n');
    if (field.type === 'gallery') return value || [];
    if (field.type === 'image') return value || null;
    return value ?? (field.type === 'bool' ? false : '');
}

/** Formdaki değer → sunucuya giden (görseller kimlik; para metin olarak, sunucu kuruşa çevirir). */
export function toApi(field, value) {
    if (field.type === 'image') return value?.id || 0;
    if (field.type === 'gallery') return (value || []).map((v) => v.id);
    if (field.type === 'terms') return (value || []).map(Number);
    if (field.type === 'list') return String(value || '').split('\n').map((s) => s.trim()).filter(Boolean);
    if (field.type === 'money') return String(value ?? '');
    return value;
}
