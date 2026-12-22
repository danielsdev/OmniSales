import { queryString, type Filters, type Pagination } from '../filters'

export type Summary = {
  purchase_count: number
  total_amount: string
  average_amount: string
  total_discount: string
  average_discount: string
  total_product_amount: string
  average_unit_price: string
  units_sold: number
}

type Metrics = Pick<Summary, 'purchase_count' | 'total_amount' | 'average_amount'>
export type Customer = Metrics & { customer_id: number; customer_name: string }
export type Product = Metrics & { product_id: number; product_name: string; units_sold: number }

export type Purchase = {
  id: number
  reference: string
  purchased_at: string
  discount_amount: string
  total_amount: string
}

export type PurchaseList = {
  data: (Purchase & { customer_name: string })[]
  meta: { page: number; per_page: number; total: number; total_pages: number }
}

export type PurchaseDetails = Purchase & {
  customer: { id: number; name: string; cpf: string; email: string }
  items: { product_id: number; name: string; unit_price: string; quantity: number; line_total: string }[]
  notes: string | null
  source: string
}

async function get<T>(path: string, token: string, signal: AbortSignal): Promise<T> {
  const response = await fetch('/api/v1/' + path, {
    signal: AbortSignal.any([signal, AbortSignal.timeout(15_000)]),
    headers: { Accept: 'application/json', Authorization: 'Bearer ' + token },
    redirect: 'error',
    cache: 'no-store',
  })
  if (response.status === 401 || response.status === 403) throw new Error('unauthorized')
  if (response.status === 422) throw new Error('invalid_query')
  if (response.status === 404) throw new Error('purchase_not_found')
  if (!response.ok) throw new Error('request_failed')
  return response.json()
}

export function listPurchases(filters: Filters, pagination: Pagination, token: string, signal: AbortSignal) {
  return get<PurchaseList>('purchases' + queryString(filters, pagination), token, signal)
}

export async function getPurchase(id: number, token: string, signal: AbortSignal) {
  const result = await get<{ data: PurchaseDetails }>('purchases/' + id, token, signal)
  return result.data
}

type Analytics = { summary: Summary; customers: Customer[]; products: Product[] }

export async function getAnalytics<K extends keyof Analytics>(view: K, filters: Filters, token: string, signal: AbortSignal) {
  const result = await get<{ data: Analytics[K] }>('analytics/' + view + queryString(filters), token, signal)
  return result.data
}
