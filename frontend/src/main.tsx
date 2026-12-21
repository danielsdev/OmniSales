import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import './style.css'

const root = document.getElementById('root')
if (!root) throw new Error('Missing application root.')

createRoot(root).render(
  <StrictMode>
    <main>
      <p>Arctron</p>
      <h1>Purchase Analytics</h1>
      <span>Ambiente de desenvolvimento</span>
    </main>
  </StrictMode>,
)
