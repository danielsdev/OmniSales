const integers = new Intl.NumberFormat('pt-BR')
const dates = new Intl.DateTimeFormat('pt-BR', {
  day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit', timeZone: 'UTC',
})

export const count = (value: number) => integers.format(value)
export const dateTime = (value: string) => dates.format(new Date(value))

// The API always returns two decimal places, including amounts larger than Number.MAX_SAFE_INTEGER.
export function currency(value: string) {
  return 'R$\u00a0' + integers.format(BigInt(value.slice(0, -3))) + ',' + value.slice(-2)
}

function cents(value: string) {
  return BigInt(value.replace('.', ''))
}

function decimal(amount: bigint) {
  return String(amount / 100n) + '.' + String(amount % 100n).padStart(2, '0')
}

// Only the visual proportions become floating point numbers.
export function proportion(value: string, total: string) {
  const denominator = cents(total)
  return denominator === 0n ? 0 : Number(cents(value) * 1_000_000n / denominator) / 10_000
}

export function productShares(products: { product_name: string; total_amount: string }[]) {
  const rows = products.map(({ product_name, total_amount }) => ({ name: product_name, amount: total_amount }))
  const total = rows.reduce((sum, row) => sum + cents(row.amount), 0n)
  if (rows.length > 5) {
    const others = rows.splice(4).reduce((sum, row) => sum + cents(row.amount), 0n)
    rows.push({ name: 'Outros', amount: decimal(others) })
  }
  return rows.map(row => ({ ...row, share: proportion(row.amount, decimal(total)) }))
}

export function initials(name: string) {
  const words = name.split(/\s+/)
  return (name.charAt(0) + (words.length > 1 ? words.at(-1)!.charAt(0) : '')).toLocaleUpperCase('pt-BR')
}
