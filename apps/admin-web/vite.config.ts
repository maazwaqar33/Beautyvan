import { defineConfig, loadEnv } from 'vite'
import vue from '@vitejs/plugin-vue'
import tailwindcss from '@tailwindcss/vite'

export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, '.', 'VITE_LOCAL_API_TARGET')
  const target = env.VITE_LOCAL_API_TARGET || 'http://127.0.0.1:8080'
  return {
    plugins: [vue(), tailwindcss()],
    server: {
      host: '127.0.0.1',
      port: 5173,
      strictPort: true,
      proxy: {
        '/api/v1/health': target,
        '/api/v1/admin/': target,
      },
    },
    preview: { port: 5173, strictPort: true },
  }
})
