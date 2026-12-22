import assert from 'node:assert/strict'
import { after, test } from 'node:test'
import { createElement } from 'react'
import { renderToStaticMarkup } from 'react-dom/server'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { createServer } from 'vite'

// Use the project's TSX compiler without opening a port or fetching any customer data.
const server = await createServer({
  cacheDir: 'node_modules/.vite-tests',
  server: { middlewareMode: true, hmr: false, watch: null },
  optimizeDeps: { noDiscovery: true },
})
after(() => server.close())
const { Purchases } = await server.ssrLoadModule('/src/features/Purchases.tsx')
const { PurchaseDrawer } = await server.ssrLoadModule('/src/features/Details.tsx')
const { Rankings } = await server.ssrLoadModule('/src/features/Rankings.tsx')

function render(view, props, key, data) {
  const client = new QueryClient()
  if (key) client.setQueryData(key, data)
  return renderToStaticMarkup(createElement(QueryClientProvider, { client }, createElement(view, props)))
}

test('keeps purchase screens unmounted until the operator signs in', async () => {
  const { Access } = await server.ssrLoadModule('/src/Access.tsx')
  const html = render(Access, {})
  assert.match(html, /type="password"/)
  assert.match(html, /Entrar/)
  assert.doesNotMatch(html, /Compras recentes|Detalhes da compra|<table/)
})

const options = { page: 1, per_page: 10, sort: '-purchased_at' }
const empty = { data: [], meta: { page: 1, per_page: 10, total: 0, total_pages: 0 } }

test('distinguishes loading, a new store and no matches for active filters', () => {
  const search = { customer_name: 'Example' }
  assert.match(render(Purchases, { filters: {} }), /Carregando dados/)
  assert.match(render(Purchases, { filters: {} }, ['purchases', {}, options], empty), /Nenhuma compra registrada/)
  const html = render(Purchases, { filters: search }, ['purchases', search, options], empty)
  assert.match(html, /Nenhum resultado/)
  assert.match(html, /Limpar filtros/)
})

test('offers a retry after a failed request without exposing the technical error', async () => {
  // Keep the failed state while the server renderer mounts the view for the first time.
  const client = new QueryClient({ defaultOptions: { queries: { retryOnMount: false } } })
  await client.prefetchQuery({
    queryKey: ['purchases', {}, options],
    queryFn: async () => { throw new Error('technical failure') },
    retry: false,
  })
  const html = renderToStaticMarkup(createElement(QueryClientProvider, { client },
    createElement(Purchases, { filters: {} })))
  assert.match(html, /Tentar novamente/)
  assert.doesNotMatch(html, /technical failure/)
})

test('renders the first page with only the next page enabled', () => {
  const page = {
    data: [{ id: 1, reference: 'ABC', purchased_at: '2026-01-02T00:10:00Z',
      total_amount: '18.50', discount_amount: '1.50', customer_name: 'Test Customer' }],
    meta: { page: 1, per_page: 10, total: 11, total_pages: 2 },
  }
  const html = render(Purchases, { filters: {} }, ['purchases', {}, options], page)
  assert.match(html, /Detalhes de ABC/)
  assert.match(html, /02\/01\/2026, 00:10/)
  assert.match(html, /aria-label="Página anterior"[^>]*disabled/)
  assert.doesNotMatch(html, /aria-label="Próxima página"[^>]*disabled/)
})

test('keeps CPF and email hidden when opening the purchase details', () => {
  const details = {
    reference: 'ABC', purchased_at: '2026-01-02T00:10:00Z', source: 'woocommerce',
    customer: { name: 'Test Customer', email: 'test@example.invalid', cpf: '01234567890' },
    total_amount: '18.50', discount_amount: '1.50', notes: 'Test note',
    items: [{ name: 'Notebook', quantity: 2, unit_price: '10.00', line_total: '20.00' }],
  }
  const html = render(PurchaseDrawer, { id: 1 }, ['purchase', 1], details)
  assert.match(html, /WooCommerce/)
  assert.match(html, /Mostrar dados/)
  assert.match(html, /Notebook/)
  assert.match(html, /18,50/)
  assert.doesNotMatch(html, /@|012\.?345/)
})

test('shows both total and average for customer and product groups', () => {
  for (const view of ['customers', 'products']) {
    const group = view === 'customers'
      ? { customer_id: 1, customer_name: 'Test Customer' }
      : { product_id: 1, product_name: 'Notebook', units_sold: 3 }
    const rows = [{ ...group, purchase_count: 2, total_amount: '20.20', average_amount: '10.10' }]
    const html = render(Rankings, { filters: {}, view }, [view, {}], rows)
    assert.match(html, /20,20/)
    assert.match(html, /10,10/)
  }
})
