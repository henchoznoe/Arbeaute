import { useEffect, useRef, useState, useTransition } from 'react'
import { searchAdminCustomerPage } from '@/lib/actions/admin-customers'
import type { AdminCustomerSearchPage } from '@/lib/admin/search'

/**
 * La recherche de clients, lancée pendant la frappe : la page « Clients » et
 * l'ajout d'un rendez-vous trouvent ainsi exactement les mêmes personnes. Une
 * recherche vide rend les derniers à avoir réservé.
 */
export const useCustomerSearch = (initial: AdminCustomerSearchPage | null) => {
  const [query, setQueryValue] = useState('')
  const [page, setPage] = useState(1)
  const [result, setResult] = useState(initial)
  const [error, setError] = useState<string | null>(null)
  const [pending, startTransition] = useTransition()
  const lastRequest = useRef(
    initial ? JSON.stringify({ query: '', page: 1 }) : null,
  )
  const requestId = useRef(0)

  useEffect(() => {
    const signature = JSON.stringify({ query, page })
    if (lastRequest.current === signature) return
    const timeout = window.setTimeout(
      () => {
        lastRequest.current = signature
        const currentRequest = requestId.current + 1
        requestId.current = currentRequest
        startTransition(async () => {
          const response = await searchAdminCustomerPage({ query, page })
          // Une réponse dépassée ne doit pas écraser la suivante.
          if (requestId.current !== currentRequest) return
          setError(response.ok ? null : response.message)
          if (response.result) setResult(response.result)
        })
      },
      lastRequest.current === null ? 0 : 250,
    )
    return () => window.clearTimeout(timeout)
  }, [query, page])

  const setQuery = (value: string) => {
    setQueryValue(value)
    setPage(1)
  }

  return { query, setQuery, setPage, result, error, pending }
}
