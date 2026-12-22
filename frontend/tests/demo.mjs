// Explicit, repeatable development dataset. The purchase API keeps the first accepted version.
import { readFileSync } from 'node:fs'

const token = readFileSync(0, 'utf8').trim()
if (!token) throw new Error('Missing API write token.')

const customers = ['Marina Costa', 'Rafael Martins', 'Beatriz Lima', 'Diego Santos', 'Camila Rocha', 'Pedro Silva']
const products = [
  ['Monitor 27"', 149900], ['Teclado mecânico', 45900], ['Headset sem fio', 59900],
  ['Mouse óptico', 18990], ['Webcam HD', 28990], ['Cabo USB-C', 6990],
]

function amount(cents) {
  return String(cents / 100n) + '.' + String(cents % 100n).padStart(2, '0')
}

function sampleCpf(index) {
  const digits = [...String(index + 1).padStart(9, '0')].map(Number)
  for (const length of [10, 11]) {
    const sum = digits.reduce((total, digit, i) => total + digit * (length - i), 0)
    digits.push((sum * 10 % 11) % 10)
  }
  return digits.join('')
}

const results = { created: 0, duplicate: 0 }
const today = new Date()
for (let i = 0; i < 24; i++) {
  const buyer = (i * 5 + Math.floor(i / 6)) % customers.length
  const [name, price] = products[i % products.length]
  const quantity = 1 + (i % 3)
  const subtotal = BigInt(price) * BigInt(quantity)
  const discount = [0n, 2500n, 4500n, 1000n][i % 4]
  const date = new Date(today)
  date.setUTCDate(date.getUTCDate() - i - 1)
  date.setUTCHours(10 + i % 10, (i * 19 + 12) % 60, 0, 0)
  const response = await fetch('http://backend:8000/api/v1/purchases', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', Authorization: 'Bearer ' + token },
    redirect: 'error',
    body: JSON.stringify({
      reference: 'DEMO-' + (1048 - i),
      customer: { name: customers[buyer], email: 'customer' + buyer + '@example.invalid', cpf: sampleCpf(buyer) },
      items: [{ name, quantity, unit_price: amount(BigInt(price)) }],
      purchased_at: date.toISOString().replace('.000Z', 'Z'),
      notes: 'Compra de demonstração',
      discount_amount: amount(discount),
      total_amount: amount(subtotal - discount),
    }),
  })
  if (!response.ok) throw new Error('Demo purchase failed. HTTP ' + response.status)
  results[(await response.json()).status]++
}
console.log('Demo purchases:', results)
