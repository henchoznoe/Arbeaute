import { execSync } from 'node:child_process'
import { readFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'
import { reactRouter } from '@react-router/dev/vite'
import tailwindcss from '@tailwindcss/vite'
import { defineConfig } from 'vite'

const { version } = JSON.parse(readFileSync('package.json', 'utf8')) as {
  version: string
}

/** Le commit publié, affiché discrètement dans le pied de page. */
const commit = (() => {
  if (process.env.GITHUB_SHA) return process.env.GITHUB_SHA.slice(0, 7)
  try {
    return execSync('git rev-parse --short HEAD').toString().trim()
  } catch {
    return ''
  }
})()

export default defineConfig({
  plugins: [tailwindcss(), reactRouter()],
  define: {
    __APP_VERSION__: JSON.stringify(version),
    __COMMIT_HASH__: JSON.stringify(commit),
  },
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
