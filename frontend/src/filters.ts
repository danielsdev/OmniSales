export const labels = {
  reference: 'Referência',
  customer_name: 'Nome do cliente',
  customer_email: 'E-mail',
  customer_cpf: 'CPF',
  date_from: 'Data inicial',
  date_to: 'Data final',
  min_amount: 'Valor mínimo',
  max_amount: 'Valor máximo',
}

export type FilterKey = keyof typeof labels
export type Filters = Partial<Record<FilterKey, string>>
export type SortField = 'purchased_at' | 'reference' | 'total_amount' | 'discount_amount'
export type Pagination = { page: number; per_page: number; sort: SortField | `-${SortField}` }
export type Period = 'all' | 'today' | '7' | '30' | '90'

export function dateRange(period: Period, now = new Date()): Filters {
  if (period === 'all') return {}
  const start = new Date(now)
  const days = period === 'today' ? 1 : Number(period)
  start.setUTCDate(start.getUTCDate() - days + 1)
  return { date_from: start.toISOString().slice(0, 10), date_to: now.toISOString().slice(0, 10) }
}

function amount(input: string) {
  const normalized = /^\d{1,3}(\.\d{3})+(,\d{1,2})?$/.test(input) ? input.replaceAll('.', '') : input
  if (!/^\d{1,17}([,.]\d{1,2})?$/.test(normalized)) {
    throw new Error('Informe valores positivos ou zero, com até 17 dígitos inteiros e duas casas decimais.')
  }
  const [whole, fraction = ''] = normalized.replace(',', '.').split('.')
  return BigInt(whole!) + '.' + fraction.padEnd(2, '0')
}

export function normalizeFilters(input: Filters) {
  const filters: Filters = {}
  for (const key of Object.keys(labels) as FilterKey[]) {
    const value = input[key]?.trim()
    if (value) filters[key] = value
  }

  if (filters.customer_cpf) {
    if (!/^(\d{11}|\d{3}\.\d{3}\.\d{3}-\d{2})$/.test(filters.customer_cpf)) {
      throw new Error('Informe o CPF completo, com ou sem pontuação.')
    }
    filters.customer_cpf = filters.customer_cpf.replace(/\D/g, '')
  }

  if (filters.min_amount) filters.min_amount = amount(filters.min_amount)
  if (filters.max_amount) filters.max_amount = amount(filters.max_amount)
  const { date_from, date_to, min_amount, max_amount } = filters
  if (date_from && date_to && date_from > date_to) throw new Error('A data inicial deve ser anterior ou igual à final.')
  if (min_amount && max_amount && BigInt(min_amount.replace('.', '')) > BigInt(max_amount.replace('.', ''))) {
    throw new Error('O valor mínimo deve ser menor ou igual ao máximo.')
  }
  return filters
}

export function queryString(filters: Filters, pagination?: Pagination) {
  const params = new URLSearchParams(filters)
  if (pagination) {
    params.set('page', String(pagination.page))
    params.set('per_page', String(pagination.per_page))
    params.set('sort', pagination.sort)
  }
  return params.size ? '?' + params.toString() : ''
}
