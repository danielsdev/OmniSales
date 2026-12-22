import assert from 'node:assert/strict'
import test from 'node:test'
import { currency, dateTime, productShares } from '../src/format.ts'
import { dateRange, normalizeFilters, queryString } from '../src/filters.ts'

test('formats cents without losing precision above the safe integer and single purchase limits', () => {
  assert.equal(currency('0.00'), 'R$\u00a00,00')
  assert.equal(currency('18.50'), 'R$\u00a018,50')
  assert.equal(currency('100000000000000000.01'), 'R$\u00a0100.000.000.000.000.000,01')
})

test('purchase dates follow the same UTC day as the server', () => {
  assert.equal(dateTime('2026-12-21T00:15:12Z'), '21/12/2026, 00:15')
})

test('the last seven days include today and cross year boundaries in UTC', () => {
  const now = new Date('2026-01-02T23:30:00-03:00')
  assert.deepEqual(dateRange('7', now), { date_from: '2025-12-28', date_to: '2026-01-03' })
  assert.deepEqual(dateRange('today', now), { date_from: '2026-01-03', date_to: '2026-01-03' })
  assert.deepEqual(dateRange('all', now), {})
})

test('normalizes all purchase filters and preserves literal search terms', () => {
  const filters = normalizeFilters({
    reference: ' A+B/1 ', customer_name: '  Test %_ ', customer_email: 'a+b@example.invalid',
    customer_cpf: '012.345.678-90', date_from: '2026-12-01', date_to: '2026-12-31',
    min_amount: '0', max_amount: '99.999.999.999.999.999,99',
  })
  assert.deepEqual(Object.fromEntries(new URLSearchParams(queryString(filters))), {
    reference: 'A+B/1', customer_name: 'Test %_', customer_email: 'a+b@example.invalid',
    customer_cpf: '01234567890', date_from: '2026-12-01', date_to: '2026-12-31',
    min_amount: '0.00', max_amount: '99999999999999999.99',
  })
})

test('blank filters are omitted and pagination only applies to the purchase list', () => {
  const filters = normalizeFilters({ customer_name: '  ', min_amount: '5.5', date_from: '' })
  assert.equal(queryString(filters), '?min_amount=5.50')
  assert.equal(queryString(filters, {page: 2, per_page: 10, sort: '-purchased_at'}),
    '?min_amount=5.50&page=2&per_page=10&sort=-purchased_at')
  assert.equal(queryString({}), '')
})

test('prevents inverted ranges, fractional cents, invalid CPFs and malformed amounts', () => {
  for (const invalid of [
    { min_amount: '99999999999999999.99', max_amount: '99999999999999999.98' },
    { date_from: '2026-01-02', date_to: '2026-01-01' },
    { min_amount: '0,001' }, { min_amount: '1e2' }, { max_amount: '-10' },
    { max_amount: '100000000000000000,00' }, { customer_cpf: '123' },
  ]) assert.throws(() => normalizeFilters(invalid))
})

test('product chart groups the remaining products without dropping cents or double-counting', () => {
  const products = ['100000000000000000.08','10.50','5.00','2.01','1.01','0.99']
    .map((total_amount, index) => ({ product_name: 'Item '+ index, total_amount }))
  const shares = productShares(products)
  assert.equal(shares.length, 5)
  assert.equal(shares[4].name, 'Outros')
  assert.equal(shares[4].amount, '2.00')
  assert.equal(shares[0].amount, '100000000000000000.08')
  assert.equal(productShares([{ product_name: 'Gift', total_amount: '0.00' }])[0].share, 0)
  assert.deepEqual(productShares([]), [])
})
