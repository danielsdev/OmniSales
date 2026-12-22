import react from '@vitejs/plugin-react'
import tailwindcss from '@tailwindcss/vite'
import { defineConfig } from 'vite'

export default defineConfig({
  plugins: [react(), tailwindcss()],
  server: {
    strictPort: true,
    proxy: {
      '/api/v1/': {
        target: 'http://backend:8000',
        configure(proxy) {
          // Vite logs the request URL on proxy failures. Remove personal filters first.
          proxy.on('error', (_, request) => {
            request.url = request.url?.split('?')[0]
          })
        },
      },
    },
  },
})
