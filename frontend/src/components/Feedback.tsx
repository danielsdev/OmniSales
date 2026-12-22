import { CircleAlert, Inbox, LoaderCircle, RefreshCw } from 'lucide-react'

export function Loading() {
  return <div role="status" className="feedback"><LoaderCircle className="animate-spin" />Carregando dados…</div>
}

export function Empty({ filtered, clear }: { filtered: boolean; clear: () => void }) {
  return (
    <div className="feedback" role="status">
      <Inbox size={30} />
      <strong>{filtered ? 'Nenhum resultado encontrado' : 'Nenhuma compra registrada'}</strong>
      {filtered
        ? <button className="text-link" onClick={clear}>Limpar filtros</button>
        : <p>As compras aparecerão aqui assim que forem recebidas.</p>}
    </div>
  )
}

export function Failure({ error, retry }: { error: Error; retry: () => void }) {
  let message = 'Não foi possível carregar os dados.'
  if (error.message === 'invalid_query') message = 'Revise os filtros e confira se o CPF é válido.'
  if (error.message === 'purchase_not_found') message = 'Compra não encontrada.'

  return (
    <div className="feedback" role="alert">
      <CircleAlert size={24} className="text-danger" />
      <strong>{message}</strong>
      {error.message !== 'invalid_query' && (
        <button className="text-link" onClick={() => retry()}><RefreshCw size={15} />Tentar novamente</button>
      )}
    </div>
  )
}
