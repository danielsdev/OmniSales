import { useState, type FormEvent } from 'react'
import { QueryCache, QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { ArrowRight } from 'lucide-react'
import { App } from './App'
import { ReadToken } from './hooks/usePurchases'
import { getAnalytics } from './services/purchases'

export function Access() {
  const [token, setToken] = useState('')
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [client] = useState(() => new QueryClient({
    defaultOptions: { queries: { retry: false, gcTime: 0, refetchInterval: 60_000 } },
    queryCache: new QueryCache({
      onError: error => {
        if (error.message === 'unauthorized') {
          logout()
          setError('O acesso não é mais válido. Entre novamente.')
        }
      },
    }),
  }))

  function logout() {
    client.clear()
    setToken('')
    setError('')
    document.title = 'Compras · Arctron'
  }

  async function login(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const form = event.currentTarget
    const credential = String(new FormData(form).get('token')).trim()
    form.reset()
    setBusy(true)
    setError('')
    try {
      await getAnalytics('summary', {}, credential, new AbortController().signal)
      setToken(credential)
    } catch (failure) {
      setError(failure instanceof Error && failure.message === 'unauthorized'
        ? 'Chave de leitura inválida.'
        : 'Não foi possível conectar ao serviço. Tente novamente.')
    } finally {
      setBusy(false)
    }
  }

  if (!token) {
    return (
      <main className="access">
        <form className="panel" method="post" onSubmit={login} autoComplete="off">
          <div className="brand"><img src="/arctron.svg" width="34" height="34" alt="" />Arctron</div>
          <h1>Acessar o painel</h1>
          <p>Use a chave de leitura para consultar as compras. Ao recarregar a página, você precisará entrar novamente.</p>
          <label htmlFor="token">Chave de leitura</label>
          <input id="token" name="token" type="password" required disabled={busy} autoComplete="off" />
          {error && <p role="alert">{error}</p>}
          <button type="submit" className="button primary" disabled={busy}>
            {busy ? 'Verificando…' : 'Entrar'} <ArrowRight size={17} />
          </button>
        </form>
      </main>
    )
  }

  return (
    <QueryClientProvider client={client}>
      <ReadToken value={token}>
        <App logout={logout} />
      </ReadToken>
    </QueryClientProvider>
  )
}
