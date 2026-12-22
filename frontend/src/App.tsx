import { useEffect, useState } from 'react'
import { useIsFetching, useQueryClient } from '@tanstack/react-query'
import { LayoutDashboard, LogOut, Moon, Package, RefreshCw, ShoppingBag, Sun, UsersRound } from 'lucide-react'
import { FilterBar } from './components/Filters'
import { Overview } from './features/Overview'
import { Purchases } from './features/Purchases'
import { Rankings } from './features/Rankings'
import type { Filters } from './filters'

const pages = [
  { hash: '#visao-geral', title: 'Visão geral', icon: LayoutDashboard },
  { hash: '#compras', title: 'Compras', icon: ShoppingBag },
  { hash: '#clientes', title: 'Clientes', icon: UsersRound },
  { hash: '#produtos', title: 'Produtos', icon: Package },
] as const

function currentPage() {
  return pages.find(page => page.hash === window.location.hash) ?? pages[0]
}

function Navigation({ active, logout }: { active: string; logout: () => void }) {
  const [dark, setDark] = useState(() => localStorage.getItem('theme') === 'dark')
  const client = useQueryClient()
  const fetching = useIsFetching() > 0

  useEffect(() => {
    document.documentElement.classList.toggle('dark', dark)
    localStorage.setItem('theme', dark ? 'dark' : 'light')
  }, [dark])

  return (
    <header className="top-bar">
      <div className="container-main navigation">
        <a className="brand" href="#visao-geral"><img src="/arctron.svg" width="34" height="34" alt="" />Arctron</a>
        <nav aria-label="Navegação principal">
          {pages.map(({ hash, title, icon: Icon }) => (
            <a key={hash} href={hash} aria-current={hash === active ? 'page' : undefined}>
              <Icon size={17} />{title}
            </a>
          ))}
        </nav>
        <div className="tools">
          <button className="refresh" aria-label="Atualizar dados" title="Atualizar dados"
            disabled={fetching} onClick={() => void client.invalidateQueries()}>
            <RefreshCw size={16} className={fetching ? 'animate-spin' : ''} /><span>Atualizar</span>
          </button>
          <button className="icon-button" aria-label={dark ? 'Ativar tema claro' : 'Ativar tema escuro'}
            title={dark ? 'Tema claro' : 'Tema escuro'} onClick={() => setDark(!dark)}>
            {dark ? <Sun /> : <Moon />}
          </button>
          <button className="icon-button" aria-label="Sair" title="Sair" onClick={logout}><LogOut /></button>
        </div>
      </div>
    </header>
  )
}

export function App({ logout }: { logout: () => void }) {
  const [page, setPage] = useState(currentPage)
  const [filters, apply] = useState<Filters>({})

  useEffect(() => {
    document.title = page.title + ' · Arctron'
  }, [page])

  useEffect(() => {
    function navigate() {
      setPage(currentPage())
      window.scrollTo(0, 0)
    }
    window.addEventListener('hashchange', navigate)
    return () => window.removeEventListener('hashchange', navigate)
  }, [])

  return (
    <>
      <Navigation active={page.hash} logout={logout} />
      <main className="container-main">
        <FilterBar title={page.title} filters={filters} apply={apply} />
        {page.hash === '#visao-geral' && <Overview filters={filters} />}
        {page.hash === '#compras' || page.hash === '#visao-geral'
          ? <Purchases key={page.hash} preview={page.hash === '#visao-geral'} filters={filters} apply={apply} />
          : <Rankings view={page.hash === '#produtos' ? 'products' : 'customers'} filters={filters} clear={() => apply({})} />}
      </main>
    </>
  )
}
