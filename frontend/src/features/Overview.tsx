import { ArrowRight, BadgePercent, Package, ShoppingBag, Wallet } from 'lucide-react'
import { useState } from 'react'
import type { Filters } from '../filters'
import { count, currency, initials, productShares, proportion } from '../format'
import { useAnalytics } from '../hooks/usePurchases'
import type { Customer, Product, Summary } from '../services/purchases'
import { Failure, Loading } from '../components/Feedback'

function Highlights({ summary }: { summary: Summary }) {
  const stats = [
    { label: 'Total em compras', icon: Wallet, value: currency(summary.total_amount),
      caption: 'Ticket médio', secondary: currency(summary.average_amount) },
    { label: 'Compras', icon: ShoppingBag, value: count(summary.purchase_count),
      caption: 'Unidades vendidas', secondary: count(summary.units_sold) },
    { label: 'Descontos', icon: BadgePercent, value: currency(summary.total_discount),
      caption: 'Média por compra', secondary: currency(summary.average_discount) },
    { label: 'Total em produtos', icon: Package, value: currency(summary.total_product_amount),
      caption: 'Média por unidade', secondary: currency(summary.average_unit_price) },
  ]
  return (
    <section className="highlights" aria-label="Indicadores gerais">
      {stats.map(({ label, icon: Icon, value, caption, secondary }, index) => (
        <article className="panel metric" key={label}>
          {index === 0 && (
            <svg viewBox="0 0 230 150" preserveAspectRatio="none" className="waves" aria-hidden="true">
              {Array.from({ length: 19 }, (_, i) => (
                <path key={i} d={'M 0 ' + (160 + i * 5) + ' C 130 ' + (100 - i * 4) + ', 130 ' + (230 - i * 7) + ', 245 ' + (20 - i * 3)} />
              ))}
            </svg>
          )}
          <h2><span><Icon size={18} /></span>{label}</h2>
          <strong className={value.length > 15 ? 'long-value' : ''}>{value}</strong>
          <p>{caption} <b>{secondary}</b></p>
        </article>
      ))}
    </section>
  )
}

const colors = ['#7052ed', '#3eb7c2', '#ffb356', '#f180a0', '#65a1fc']

function ProductChart({ products, units }: { products: Product[]; units: number }) {
  const rows = productShares(products)
  const [highlight, setHighlight] = useState<number | null>(null)
  const active = highlight === null ? undefined : rows[highlight]
  const single = rows.filter(row => row.share > 0).length === 1
  return (
    <div className="product-chart">
      <div className="donut">
        <svg viewBox="0 0 120 120" aria-hidden="true" fill="none" strokeWidth={14}>
          <circle cx="60" cy="60" r="50" stroke="var(--track)" />
          {rows.map(({ share }, i) => {
            const offset = rows.slice(0, i).reduce((sum, item) => sum + item.share, 0)
            const gap = single ? 0 : Math.min(0.7, share / 3)
            return (
              <circle key={i} cx="60" cy="60" r="50" pathLength="100" transform="rotate(-90 60 60)"
                stroke={colors[i]} strokeDasharray={String(share - gap) + ' 100'} strokeDashoffset={-offset - gap / 2}
                opacity={!active || i === highlight ? 1 : 0.4}
                onMouseEnter={() => setHighlight(i)} onMouseLeave={() => setHighlight(null)} />
            )
          })}
        </svg>
        <div aria-hidden="true">
          <strong>{active ? active.share.toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + '%' : count(units)}</strong>
          <span>{active ? 'do total bruto' : units === 1 ? 'unidade' : 'unidades'}</span>
        </div>
      </div>
      <ul className="legend">
        {rows.map(({ name, amount, share }, index) => (
          <li key={index} onMouseEnter={() => setHighlight(index)} onMouseLeave={() => setHighlight(null)}>
            <i style={{ backgroundColor: colors[index] }} />
            <span className="truncate" title={name}>{name}</span>
            <b>{currency(amount)}</b>
            <span className="sr-only">{share.toLocaleString('pt-BR')}%</span>
          </li>
        ))}
      </ul>
    </div>
  )
}

function Customers({ customers }: { customers: Customer[] }) {
  const first = customers[0]
  if (!first) return null
  if (customers.length === 1) {
    return (
      <div className="single-customer">
        <span className="avatar">{initials(first.customer_name)}</span>
        <strong>{first.customer_name}</strong>
        <div className="flex w-full justify-evenly">
          <p>Compras<b>{count(first.purchase_count)}</b></p>
          <p>Total<b>{currency(first.total_amount)}</b></p>
          <p>Média<b>{currency(first.average_amount)}</b></p>
        </div>
      </div>
    )
  }
  return (
    <ol className="customers">
      {customers.slice(0, 5).map(customer => (
        <li key={customer.customer_id}>
          <span className="avatar" aria-hidden="true">{initials(customer.customer_name)}</span>
          <div className="min-w-0 flex-1">
            <div className="flex justify-between gap-3">
              <span className="truncate" title={customer.customer_name}>{customer.customer_name}</span>
              <b>{currency(customer.total_amount)}</b>
            </div>
            <div className="track"><div style={{ width: proportion(customer.total_amount, first.total_amount) + '%' }} /></div>
          </div>
        </li>
      ))}
    </ol>
  )
}

export function Overview({ filters }: { filters: Filters }) {
  const summary = useAnalytics('summary', filters)
  const products = useAnalytics('products', filters)
  const customers = useAnalytics('customers', filters)

  const failed = [summary, products, customers].find(query => query.error)
  if (failed?.error) {
    const retry = () => { void Promise.all([summary.refetch(), products.refetch(), customers.refetch()]) }
    return <section className="panel"><Failure error={failed.error} retry={retry} /></section>
  }

  if (!summary.data || !products.data || !customers.data) return <section className="panel"><Loading /></section>
  return (
    <>
      <Highlights summary={summary.data} />
      {summary.data.purchase_count > 0 && (
        <div className="charts">
          <section className="panel">
            <div className="panel-heading">
              <h2>Valor bruto por produto</h2>
              <a className="text-link" href="#produtos">Ver todos <ArrowRight /></a>
            </div>
            <ProductChart products={products.data} units={summary.data.units_sold} />
          </section>
          <section className="panel">
            <div className="panel-heading">
              <h2>Principais clientes</h2>
              <a className="text-link" href="#clientes">Ver todos <ArrowRight /></a>
            </div>
            <Customers customers={customers.data} />
          </section>
        </div>
      )}
    </>
  )
}
