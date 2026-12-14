import { nodeResolve } from '@rollup/plugin-node-resolve';
import commonjs from '@rollup/plugin-commonjs';
import typescript from '@rollup/plugin-typescript';

const plugins = [nodeResolve(), commonjs(), typescript({ tsconfig: './tsconfig.json' })];

// CodeViewer.ts loads these from TYPO3 backend's own importmap at runtime
// (see EXT:backend Configuration/JavaScriptModules.php) rather than bundling
// a copy of CodeMirror, so keep the bare imports untouched in the output.
const codeMirrorExternals = [/^@codemirror\//];

// Core modules of the TYPO3 backend (notification, ...) come from its importmap at runtime and are never bundled.
const typo3Externals = [/^@typo3\//];

/** @type {import('rollup').RollupOptions[]} */
export default [
  {
    input: 'Build/TypeScript/src/A11yModule.ts',
    output: {
      file: 'Resources/Public/JavaScript/a11y-module.js',
      format: 'es',
      sourcemap: true,
    },
    external: codeMirrorExternals,
    plugins,
  },
  {
    input: 'Build/TypeScript/src/PageLayoutSummary.ts',
    output: {
      file: 'Resources/Public/JavaScript/page-layout-summary.js',
      format: 'es',
      sourcemap: true,
    },
    plugins,
  },
  // >>> a11y_by_default: image findings in the page module
  {
    input: 'Build/TypeScript/src/imagecheck/ImageFindings.ts',
    output: {
      file: 'Resources/Public/JavaScript/image-findings.js',
      format: 'es',
      sourcemap: true,
    },
    plugins,
  },
  // <<< a11y_by_default: image findings in the page module
  // >>> a11y_by_default: AI alt text
  {
    input: 'Build/TypeScript/src/altText/GenerateAltText.ts',
    output: {
      file: 'Resources/Public/JavaScript/generate-alt-text.js',
      format: 'es',
      sourcemap: true,
    },
    plugins,
  },
  // <<< a11y_by_default: AI alt text
  // >>> a11y_by_default: text contrast
  {
    input: 'Build/TypeScript/src/textContrast/TextContrast.ts',
    output: {
      file: 'Resources/Public/JavaScript/text-contrast.js',
      format: 'es',
      sourcemap: true,
    },
    external: typo3Externals,
    plugins,
  },
  {
    input: 'Build/TypeScript/src/textContrast/TextContrastContextMenu.ts',
    output: {
      file: 'Resources/Public/JavaScript/text-contrast-context-menu.js',
      format: 'es',
      sourcemap: true,
    },
    external: typo3Externals,
    plugins,
  },
  {
    input: 'Build/TypeScript/src/textContrast/TextContrastFileList.ts',
    output: {
      file: 'Resources/Public/JavaScript/text-contrast-file-list.js',
      format: 'es',
      sourcemap: true,
    },
    external: typo3Externals,
    plugins,
  },
  // <<< a11y_by_default: text contrast
];
