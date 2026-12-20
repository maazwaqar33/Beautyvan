import { defineConfig, loadEnv } from 'vite'
import vue from '@vitejs/plugin-vue'
import tailwindcss from '@tailwindcss/vite'

export default defineConfig(({ command, isPreview, mode }) => {
  const env = loadEnv(mode, '.', 'VITE_LOCAL_API_TARGET')
  return {
    base: command === 'build' || isPreview ? '/bokning/' : '/',
    plugins: [vue(), tailwindcss()],
    server: {
      host: '127.0.0.1',
      port: 5174,
      strictPort: true,
      proxy: {
        '/api/v1/health': env.VITE_LOCAL_API_TARGET || 'http://127.0.0.1:8080',
      },
    },
  }
})
