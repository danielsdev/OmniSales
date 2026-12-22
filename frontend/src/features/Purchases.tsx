import { useEffect, useRef, useState } from 'react'
import { ArrowDown, ArrowRight, ArrowUp, ArrowUpDown, ChevronLeft, ChevronRight, Search } from 'lucide-react'
import { Empty, Failure, Loading } from '../components/Feedback'
import { count, currency, dateTime } from '../format'
import type { Filters, Pagination, SortField } from '../filters'
import { usePurchases } from '../hooks/usePurchases'
import type { PurchaseList } from '../services/purchases'
import { PurchaseDrawer } from './Details'

type Controls = { filters: Filters; apply: (filters: Filters) => void }

function SearchCustomer({ filters, apply }: Controls) {
  const [text, setText] = useState(filters.customer_name ?? '')
  const timer = useRef<number | undefined>(undefined)

  useEffect(() => {
    setText(filters.customer_name ?? '')
    return () => window.clearTimeout(timer.current)
  }, [filters])

  function search(value: string) {
    setText(value)
    window.clearTimeout(timer.current)
    timer.current = window.setTimeout(() => {
      const next = { ...filters }
      if (value.trim()) next.customer_name = value.trim()
      else delete next.customer_name
      apply(next)
    }, 350)
  }

  return (
    <label className="search">
      <Search size={17} />
      <input type="search" autoComplete="off" maxLength={255} aria-label="Buscar por nome do cliente"
        value={text} placeholder="Buscar por cliente" onChange={event => search(event.target.value)} />
    </label>
  )
}

type PagingProps = {
  options: Pagination
  change: (options: Pagination) => void
  meta: PurchaseList['meta']
}

function PaginationBar({ options, change, meta }: PagingProps) {
  const { page, per_page, total, total_pages } = meta
  return (
    <div className="pagination">
      <span>{count((page - 1) * per_page + 1)}–{count(Math.min(page * per_page, total))} de {count(total)}</span>
      <label>
        <select value={per_page} aria-label="Compras por página"
          onChange={event => change({ ...options, page: 1, per_page: Number(event.target.value) })}>
          {[5, 10, 20, 50].map(n => <option value={n} key={n}>{n} por página</option>)}
        </select>
      </label>
      <div className="flex items-center gap-2">
        <button className="icon-button" aria-label="Página anterior" disabled={page <= 1}
          onClick={() => change({ ...options, page: page - 1 })}><ChevronLeft /></button>
        <span aria-live="polite">{count(page)} / {count(total_pages)}</span>
        <button className="icon-button" aria-label="Próxima página" disabled={page >= total_pages}
          onClick={() => change({ ...options, page: page + 1 })}><ChevronRight /></button>
      </div>
    </div>
  )
}

function PurchaseTable({ filters, apply, preview }: Controls & { preview: boolean }) {
  const [options, change] = useState<Pagination>({ page: 1, per_page: preview ? 5 : 10, sort: '-purchased_at' })
  const [selected, select] = useState<number | null>(null)
  const result = usePurchases(filters, options)
  if (result.isPending) return <Loading />
  if (result.error) return <Failure error={result.error} retry={result.refetch} />
  const { data, meta } = result.data
  if (!data.length) return <Empty filtered={!!Object.keys(filters).length} clear={() => apply({})} />

  function sortable(label: string, field: SortField) {
    if (preview) return <th>{label}</th>
    const asc = options.sort === field
    const desc = options.sort === '-' + field
    const Icon = asc ? ArrowUp : desc ? ArrowDown : ArrowUpDown
    const sort = () => change({ ...options, page: 1, sort: asc ? `-${field}` : field })
    return (
      <th aria-sort={asc ? 'ascending' : desc ? 'descending' : 'none'}>
        <button onClick={sort}>{label}<Icon size={14} /></button>
      </th>
    )
  }

  return (
    <>
      {!preview && (
        <label className="mobile-sort">
          Ordenar por
          <select value={options.sort}
            onChange={event => change({ ...options, page: 1, sort: event.target.value as Pagination['sort'] })}>
            <option value="-purchased_at">Mais recentes</option>
            <option value="purchased_at">Mais antigas</option>
            <option value="-total_amount">Maior valor</option>
            <option value="total_amount">Menor valor</option>
            <option value="-discount_amount">Maior desconto</option>
            <option value="discount_amount">Menor desconto</option>
            <option value="reference">Referência A–Z</option>
            <option value="-reference">Referência Z–A</option>
          </select>
        </label>
      )}
      <div className="table-scroll">
        <table className="purchase-table" aria-label={preview ? 'Compras recentes' : 'Compras'}>
          <thead>
            <tr>
              {sortable('Referência', 'reference')}
              <th>Cliente</th>
              {sortable('Data (UTC)', 'purchased_at')}
              {sortable('Desconto', 'discount_amount')}
              {sortable('Valor total', 'total_amount')}
              <th aria-label="Detalhes" />
            </tr>
          </thead>
          <tbody>
            {data.map(row => (
              <tr key={row.id} onClick={event => {
                event.currentTarget.querySelector('button')?.focus({ preventScroll: true })
                select(row.id)
              }}>
                <td><button aria-label={'Detalhes de ' + row.reference}>{row.reference}</button></td>
                <td>{row.customer_name}</td>
                <td>{dateTime(row.purchased_at)}<span className="mobile-label"> UTC</span></td>
                <td><span className="mobile-label">Desconto </span>{currency(row.discount_amount)}</td>
                <td><b>{currency(row.total_amount)}</b></td>
                <td><ChevronRight size={17} aria-hidden="true" /></td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      {!preview && <PaginationBar meta={meta} options={options} change={change} />}
      {selected !== null && <PurchaseDrawer id={selected} close={() => select(null)} />}
    </>
  )
}

export function Purchases({ filters, apply, preview = false }: Controls & { preview?: boolean }) {
  return (
    <section className="panel purchases">
      <div className="panel-heading">
        <h2>{preview ? 'Compras recentes' : 'Todas as compras'}</h2>
        <SearchCustomer filters={filters} apply={apply} />
        {preview && <a className="text-link" href="#compras">Ver todas <ArrowRight /></a>}
      </div>
      <PurchaseTable key={JSON.stringify(filters)} filters={filters} apply={apply} preview={preview} />
    </section>
  )
}
