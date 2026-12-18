import { fileURLToPath } from 'node:url'
import { defineConfig } from 'vitest/config'

// Config séparée : le plugin React Router ne doit pas tourner pendant les tests.
export default defineConfig({
  resolve: {
    alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) },
  },
  test: { include: ['src/**/*.test.ts', 'scripts/**/*.test.ts'] },
})
