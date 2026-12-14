/**
 * JS denetimi (`npm run lint`; `npm test` önce bunu çalıştırır, CI da). Az kural: ESLint'in önerilenleri, hata yakalayan
 * türden; biçim kuralı yok. Tarayıcı kodu `src/` ve `sites/`; uçtan uca senaryolar ve önizleme betiği tarayıcıda da
 * çalışan işlev taşır (`page.evaluate`); gerisi Node.
 */
import js from '@eslint/js';
import globals from 'globals';

export default [
    { ignores: ['dist/**', 'dist-sites/**', 'node_modules/**', 'public/**', 'e2e/.e2e/**'] },
    js.configs.recommended,
    {
        languageOptions: { ecmaVersion: 'latest', sourceType: 'module', globals: { ...globals.node } },
        rules: {
            // Kullanılmayan bağımsız değişken, yakalanan hata ve `_` bilerek bırakılabilir (imza okunurluğu, sayaç döngüsü).
            'no-unused-vars': ['error', { args: 'none', caughtErrors: 'none', ignoreRestSiblings: true, varsIgnorePattern: '^_' }],
            'no-empty': ['error', { allowEmptyCatch: true }],
            // Uçbirim renk kodlarını (\x1b) ayıklayan ifadeler bilerek.
            'no-control-regex': 'off',
        },
    },
    { files: ['src/**/*.js', 'sites/**/*.js'], languageOptions: { globals: { ...globals.browser } } },
    { files: ['e2e/**/*.js', 'scripts/block-previews.mjs'], languageOptions: { globals: { ...globals.node, ...globals.browser } } },
];
