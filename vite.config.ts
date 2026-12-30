import { fileURLToPath } from 'node:url'
import { reactRouter } from '@react-router/dev/vite'
import tailwindcss from '@tailwindcss/vite'
import { defineConfig } from 'vite'

export default defineConfig({
  plugins: [tailwindcss(), reactRouter()],
  // Pour que PostHog montre la vraie ligne d'une erreur. La CI les lui envoie
  // puis les supprime : `scripts/package.ts` refuse d'en publier une.
  build: { sourcemap: Boolean(process.env.VITE_POSTHOG_TOKEN) },
  resolve: {
    alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) },
  },
  server: {
    host: '0.0.0.0',
    port: 5173,
    strictPort: true,
    proxy: {
      '/api': {
        target: process.env.API_PROXY_TARGET ?? 'http://localhost:8080',
      },
      // Le lien personnel des e-mails, servi par l'API.
      '/mes-rendez-vous/connexion': {
        target: process.env.API_PROXY_TARGET ?? 'http://localhost:8080',
      },
      // Les photos envoyées depuis l'administration vivent côté Apache.
      '/media/uploads': {
        target: process.env.API_PROXY_TARGET ?? 'http://localhost:8080',
      },
    },
  },
})
