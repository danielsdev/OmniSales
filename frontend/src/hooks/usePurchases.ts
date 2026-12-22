import { useQuery } from '@tanstack/react-query'
import type { Filters, Pagination } from '../filters'
import { getAnalytics, getPurchase, listPurchases } from '../services/purchases'

export function useAnalytics<K extends 'summary' | 'products' | 'customers'>(view: K, filters: Filters) {
  return useQuery({
    queryKey: [view, filters],
    queryFn: ({ signal }) => getAnalytics(view, filters, signal),
  })
}

export function usePurchases(filters: Filters, pagination: Pagination) {
  return useQuery({
    queryKey: ['purchases', filters, pagination],
    queryFn: ({ signal }) => listPurchases(filters, pagination, signal),
  })
}

export function usePurchase(id: number) {
  return useQuery({
    queryKey: ['purchase', id],
    queryFn: ({ signal }) => getPurchase(id, signal),
    refetchInterval: false,
  })
}
