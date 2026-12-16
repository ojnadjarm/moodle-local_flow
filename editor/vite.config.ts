import { svelte } from '@sveltejs/vite-plugin-svelte';
import { defineConfig } from 'vitest/config';

export default defineConfig({
  plugins: [svelte()],
  build: {
    outDir: '../dist',
    emptyOutDir: true,
    target: 'es2022',
    minify: true,
    cssCodeSplit: false,
    rolldownOptions: {
      input: 'src/main.ts',
      preserveEntrySignatures: 'exports-only',
      output: { entryFileNames: 'editor.js', assetFileNames: 'editor[extname]', format: 'es' },
    },
  },
  test: { include: ['test/**/*.test.ts'] },
});
