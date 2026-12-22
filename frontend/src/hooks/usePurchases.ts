import { createContext, useContext } from 'react'
import { useQuery } from '@tanstack/react-query'
import type { Filters, Pagination } from '../filters'
import { getAnalytics, getPurchase, listPurchases } from '../services/purchases'

export const ReadToken = createContext('')

export function useAnalytics<K extends 'summary' | 'products' | 'customers'>(view: K, filters: Filters) {
  const token = useContext(ReadToken)
  return useQuery({
    queryKey: [view, filters],
    queryFn: ({ signal }) => getAnalytics(view, filters, token, signal),
  })
}

export function usePurchases(filters: Filters, pagination: Pagination) {
  const token = useContext(ReadToken)
  return useQuery({
    queryKey: ['purchases', filters, pagination],
    queryFn: ({ signal }) => listPurchases(filters, pagination, token, signal),
  })
}

export function usePurchase(id: number) {
  const token = useContext(ReadToken)
  return useQuery({
    queryKey: ['purchase', id],
    queryFn: ({ signal }) => getPurchase(id, token, signal),
    refetchInterval: false,
  })
}
