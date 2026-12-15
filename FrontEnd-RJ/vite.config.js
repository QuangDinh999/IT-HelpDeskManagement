import react from '@vitejs/plugin-react'
import { defineConfig, loadEnv } from 'vite'

export default defineConfig(({ mode }) => {
  const { HELPDESK_API_TARGET = 'http://127.0.0.1:8000' } = loadEnv(mode, process.cwd(), 'HELPDESK_')
  const proxy = { '/api/v1': { target: HELPDESK_API_TARGET, changeOrigin: true } }
  return { plugins: [react()], server: { proxy }, preview: { proxy } }
})
