import js from '@eslint/js';
import globals from 'globals';

export default [
  js.configs.recommended,
  {
    files: ['Resources/Public/JavaScript/**/*.js'],
    languageOptions: {
      ecmaVersion: 'latest',
      sourceType: 'module',
      // TYPO3 is the backend's global API object.
      globals: { ...globals.browser, TYPO3: 'readonly' },
    },
  },
];
