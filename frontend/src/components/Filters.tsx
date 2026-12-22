import { useState, type FormEvent } from 'react'
import { CalendarDays, ChevronDown, SlidersHorizontal, X } from 'lucide-react'
import { dateRange, labels, normalizeFilters, type FilterKey, type Filters, type Period } from '../filters'
import { currency } from '../format'
import { Drawer } from './Drawer'

type Controls = { filters: Filters; apply: (filters: Filters) => void }

function FilterForm({ filters, apply, close }: Controls & { close: () => void }) {
  const [error, setError] = useState('')

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    try {
      apply(normalizeFilters(Object.fromEntries(new FormData(event.currentTarget))))
      close()
    } catch (error) {
      if (error instanceof Error) setError(error.message)
    }
  }

  function field(name: FilterKey, placeholder = '', type = 'text') {
    const value = filters[name] ?? ''
    const money = name.endsWith('amount')
    return (
      <label>
        {labels[name]}{money ? ' (R$)' : ''}
        <input
          name={name} type={type} placeholder={placeholder} autoComplete="off"
          inputMode={money ? 'decimal' : name === 'customer_cpf' ? 'numeric' : undefined}
          maxLength={name === 'reference' ? 128 : name === 'customer_cpf' ? 14 : 255}
          defaultValue={money ? value.replace('.', ',') : value}
        />
      </label>
    )
  }

  return (
    <Drawer title="Filtros" close={close}>
      <form className="flex flex-1 flex-col" onSubmit={submit}>
        <div className="drawer-body flex-1">
          <fieldset>
            <legend>Compra</legend>
            {field('reference', 'Código de referência exato')}
            <div className="form-row">{field('min_amount', '0,00')}{field('max_amount', '0,00')}</div>
          </fieldset>
          <fieldset>
            <legend>Período (UTC)</legend>
            <div className="form-row">{field('date_from', '', 'date')}{field('date_to', '', 'date')}</div>
          </fieldset>
          <fieldset>
            <legend>Cliente</legend>
            {field('customer_name', 'Nome ou parte do nome')}
            {field('customer_email', 'E-mail ou parte do e-mail')}
            {field('customer_cpf', '000.000.000-00')}
          </fieldset>
        </div>
        <footer className="drawer-actions">
          {error && <p className="w-full text-danger" role="alert">{error}</p>}
          <button type="button" className="text-link" onClick={() => { apply({}); close() }}>Limpar filtros</button>
          <button type="submit" className="button primary">Aplicar filtros</button>
        </footer>
      </form>
    </Drawer>
  )
}

const periods: Record<Period, string> = {
  all: 'Todo o período', today: 'Hoje', '7': 'Últimos 7 dias', '30': 'Últimos 30 dias', '90': 'Últimos 90 dias',
}

function activePeriod(filters: Filters) {
  return (['all', 'today', '7', '30', '90'] as const).find(period => {
    const range = dateRange(period)
    return filters.date_from === range.date_from && filters.date_to === range.date_to
  }) ?? 'custom'
}

function chipLabel(key: FilterKey, value: string) {
  if (key === 'customer_cpf' || key === 'customer_email') return labels[key]
  if (key.startsWith('date_')) return labels[key] + ' ' + value.split('-').reverse().join('/')
  if (key.endsWith('_amount')) return labels[key] + ' ' + currency(value)
  return labels[key] + ' · ' + value
}

export function FilterBar({ title, filters, apply }: Controls & { title: string }) {
  const [open, setOpen] = useState(false)
  const keys = Object.keys(filters) as FilterKey[]
  const period = activePeriod(filters)

  function selectPeriod(value: string) {
    if (value === 'custom') return setOpen(true)
    const next = { ...filters }
    delete next.date_from
    delete next.date_to
    apply({ ...next, ...dateRange(value as Period) })
  }

  function remove(key: FilterKey) {
    const next = { ...filters }
    delete next[key]
    apply(next)
  }

  return (
    <div>
      <div className="page-heading">
        <h1>{title}</h1>
        <div className="flex gap-3">
          <label className="button select-button">
            <CalendarDays size={17} />
            {period === 'custom' ? 'Personalizado' : periods[period]}
            <ChevronDown size={16} />
            <select aria-label="Período" value={period} onChange={event => selectPeriod(event.target.value)}>
              <option value="all">Todo o período</option>
              <option value="today">Hoje</option>
              <option value="7">Últimos 7 dias</option>
              <option value="30">Últimos 30 dias</option>
              <option value="90">Últimos 90 dias</option>
              <option value="custom">Personalizado</option>
            </select>
          </label>
          <button className="button primary" onClick={() => setOpen(true)}>
            <SlidersHorizontal size={17} />Filtros{keys.length > 0 && ' (' + keys.length + ')'}
          </button>
        </div>
      </div>
      {keys.length > 0 && (
        <div className="mt-4 flex flex-wrap items-center gap-2">
          {keys.map(key => (
            <button key={key} className="chip" onClick={() => remove(key)} aria-label={'Remover filtro de ' + labels[key]}>
              <span className="truncate">{chipLabel(key, filters[key]!)}</span><X size={14} />
            </button>
          ))}
          <button className="text-link px-2" onClick={() => apply({})}>Limpar filtros</button>
        </div>
      )}
      {open && <FilterForm filters={filters} apply={apply} close={() => setOpen(false)} />}
    </div>
  )
}
