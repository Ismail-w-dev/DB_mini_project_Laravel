import process from 'node:process'
import react from '@vitejs/plugin-react'
import { defineConfig } from 'vite'

// React and Laravel share one origin in development, so Sanctum's session cookie works without CORS.
const laravel = process.env.LARAVEL_URL ?? 'http://127.0.0.1:8000'

// https://vite.dev/config/
export default defineConfig(({ command }) => ({
  plugins: [react()],
  // In production Laravel serves the built app from public/spa, on the same origin as the API.
  base: command === 'build' ? '/spa/' : '/',
  build: {
    outDir: '../public/spa',
    emptyOutDir: true,
  },
  server: {
    port: 5173,
    strictPort: true,
    proxy: {
      '/api': laravel,
      '/sanctum': laravel,
    },
  },
}))
