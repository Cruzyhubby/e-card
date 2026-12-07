import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

const baseHeaders = {
  'X-Content-Type-Options': 'nosniff',
  'X-Frame-Options': 'SAMEORIGIN',
  'Referrer-Policy': 'strict-origin-when-cross-origin',
  'Permissions-Policy': 'camera=(), microphone=(), geolocation=()',
};

// Dev needs the React refresh preamble and HMR styles; both are nonce-tagged.
const devNonce = 'eclat-dev-nonce-2026';
const devHeaders = {
  ...baseHeaders,
  'Content-Security-Policy': `default-src 'self'; base-uri 'self'; object-src 'none'; frame-ancestors 'self'; form-action 'self'; script-src 'self' 'nonce-${devNonce}'; style-src 'self' 'nonce-${devNonce}' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com data:; img-src 'self' data: blob:; connect-src 'self' ws://127.0.0.1:5200 ws://localhost:5200 http://127.0.0.1:8000 http://localhost:8000; manifest-src 'self'; worker-src 'self' blob:`,
};

const previewHeaders = {
  ...baseHeaders,
  'Content-Security-Policy': "default-src 'self'; base-uri 'self'; object-src 'none'; frame-ancestors 'self'; form-action 'self'; script-src 'self'; style-src 'self' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com data:; img-src 'self' data: blob:; connect-src 'self'; manifest-src 'self'; worker-src 'self' blob:",
};

export default defineConfig({
  plugins: [react()],
  html: {
    cspNonce: devNonce,
  },
  server: {
    port: 5173,
    host: true,
    headers: devHeaders,
    proxy: {
      '/api': {
        target: 'http://127.0.0.1:8000',
        changeOrigin: true,
      },
      '/i': {
        target: 'http://127.0.0.1:8000',
        changeOrigin: true,
      },
    },
  },
  preview: {
    port: 4173,
    host: true,
    headers: previewHeaders,
    proxy: {
      '/api': {
        target: 'http://127.0.0.1:8000',
        changeOrigin: true,
      },
      '/i': {
        target: 'http://127.0.0.1:8000',
        changeOrigin: true,
      },
    },
  },
});
