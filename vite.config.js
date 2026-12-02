import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const projectFolder = path.basename(path.dirname(path.dirname(fileURLToPath(import.meta.url))));
const encodedProjectFolder = encodeURIComponent(projectFolder);

export default defineConfig({
  base: './',
  plugins: [react()],
  server: {
    host: '0.0.0.0',
    proxy: {
      '/backend': {
        target: 'http://localhost',
        changeOrigin: true,
        rewrite: (requestPath) => `/${encodedProjectFolder}/schoolAdmissionWeb${requestPath}`,
      },
    },
  },
});