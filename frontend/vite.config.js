import { defineConfig } from 'vite';
import vue from '@vitejs/plugin-vue';

export default defineConfig({
  base: './',
  plugins: [vue()],
  build: {
    outDir: '../backend/public',
    emptyOutDir: false,
  },
  server: {
    port: 5180,
    proxy: {
      '/api': {
        target: 'http://127.0.0.1:8010',
        changeOrigin: true,
      },
      '/img': {
        target: 'http://127.0.0.1:8010',
        changeOrigin: true,
      },
    },
  },
});
