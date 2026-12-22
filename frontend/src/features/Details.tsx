import { useState } from 'react'
import { Eye, EyeOff } from 'lucide-react'
import { Drawer } from '../components/Drawer'
import { Failure, Loading } from '../components/Feedback'
import { count, currency, dateTime } from '../format'
import { usePurchase } from '../hooks/usePurchases'
import type { PurchaseDetails } from '../services/purchases'

function Details({ purchase }: { purchase: PurchaseDetails }) {
  const [reveal, setReveal] = useState(false)
  const { customer, source } = purchase
  const origin = source === 'woocommerce' ? 'WooCommerce' : source === 'manual' ? 'Manual' : source
  return (
    <div className="drawer-body">
      <section>
        <h3>{purchase.reference}</h3>
        <p className="text-muted">{dateTime(purchase.purchased_at)} UTC · {origin}</p>
      </section>
      <section>
        <div className="flex items-center justify-between gap-2">
          <h3>Cliente</h3>
          <button className="text-link" aria-pressed={reveal} onClick={() => setReveal(!reveal)}>
            {reveal ? <EyeOff /> : <Eye />}{reveal ? 'Ocultar dados' : 'Mostrar dados'}
          </button>
        </div>
        <p>{customer.name}</p>
        {reveal && (
          <div className="mt-1 text-muted">
            <p>{customer.email}</p>
            <p>CPF {customer.cpf.replace(/(\d{3})(\d{3})(\d{3})(\d{2})/, '$1.$2.$3-$4')}</p>
          </div>
        )}
      </section>
      <section>
        <h3>Produtos</h3>
        {purchase.items.map((item, i) => (
          <div key={i} className="item-line">
            <div>{item.name}<p className="text-muted">{count(item.quantity)} × {currency(item.unit_price)}</p></div>
            <b>{currency(item.line_total)}</b>
          </div>
        ))}
        <div className="item-line text-muted"><span>Desconto</span><span>{currency(purchase.discount_amount)}</span></div>
        <div className="item-line text-lg"><strong>Valor total</strong><strong>{currency(purchase.total_amount)}</strong></div>
      </section>
      <section>
        <h3>Observações</h3>
        <p className="whitespace-pre-wrap text-muted">{purchase.notes || 'Sem observações.'}</p>
      </section>
    </div>
  )
}

export function PurchaseDrawer({ id, close }: { id: number; close: () => void }) {
  const purchase = usePurchase(id)
  return (
    <Drawer title="Detalhes da compra" close={close}>
      {purchase.isPending && <Loading />}
      {purchase.error && <Failure error={purchase.error} retry={purchase.refetch} />}
      {purchase.data && <Details purchase={purchase.data} />}
    </Drawer>
  )
}
