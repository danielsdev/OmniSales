import { Package } from 'lucide-react'
import { Empty, Failure, Loading } from '../components/Feedback'
import type { Filters } from '../filters'
import { count, currency, initials, proportion } from '../format'
import { useAnalytics } from '../hooks/usePurchases'

type Props = { view: 'products' | 'customers'; filters: Filters; clear: () => void }

export function Rankings({ view, filters, clear }: Props) {
  const results = useAnalytics(view, filters)
  const products = view === 'products'
  const title = products ? 'Compras por produto' : 'Compras por cliente'
  const first = results.data?.[0]

  return (
    <section className="panel">
      <div className="panel-heading"><h2>{title}</h2></div>
      <p className="panel-caption">
        {products ? 'Valores brutos, antes dos descontos.' : 'Valores líquidos, após os descontos.'}
        {' '}Médias por compra.
      </p>
      {results.isPending && <Loading />}
      {results.error && <Failure error={results.error} retry={results.refetch} />}
      {results.data?.length === 0 && <Empty filtered={!!Object.keys(filters).length} clear={clear} />}
      {results.data && first && (
        <div className="table-scroll">
          <table className="ranking" aria-label={title}>
            <thead>
              <tr>
                <th>{products ? 'Produto' : 'Cliente'}</th>
                <th>Compras</th>
                {products && <th>Unidades</th>}
                <th>Média por compra</th>
                <th>{products ? 'Total bruto' : 'Total líquido'}</th>
              </tr>
            </thead>
            <tbody>
              {results.data.map(row => {
                const name = 'product_name' in row ? row.product_name : row.customer_name
                const id = 'product_id' in row ? row.product_id : row.customer_id
                return (
                  <tr key={id}>
                    <td>
                      <div className="flex items-center gap-3">
                        <span className="avatar" aria-hidden="true">{products ? <Package size={17} /> : initials(name)}</span>
                        <div className="min-w-0 flex-1">
                          {name}
                          <div className="track"><div style={{ width: proportion(row.total_amount, first.total_amount) + '%' }} /></div>
                        </div>
                      </div>
                    </td>
                    <td><span className="mobile-label">Compras</span>{count(row.purchase_count)}</td>
                    {'units_sold' in row && <td><span className="mobile-label">Unidades</span>{count(row.units_sold)}</td>}
                    <td><span className="mobile-label">Média</span>{currency(row.average_amount)}</td>
                    <td><span className="mobile-label">Total</span><b>{currency(row.total_amount)}</b></td>
                  </tr>
                )
              })}
            </tbody>
          </table>
        </div>
      )}
    </section>
  )
}
