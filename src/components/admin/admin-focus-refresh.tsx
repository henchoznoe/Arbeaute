import { useEffect } from 'react'
import { useRefresh } from '@/lib/api/refresh'

/** Relit l'écran quand Arzu revient sur l'onglet, au plus toutes les 30 secondes. */

export const AdminFocusRefresh = () => {
  const router = useRefresh()
  useEffect(() => {
    let lastRefresh = Date.now()
    const refresh = () => {
      if (
        document.visibilityState !== 'visible' ||
        Date.now() - lastRefresh < 30_000
      )
        return
      lastRefresh = Date.now()
      router.refresh()
    }
    window.addEventListener('focus', refresh)
    document.addEventListener('visibilitychange', refresh)
    return () => {
      window.removeEventListener('focus', refresh)
      document.removeEventListener('visibilitychange', refresh)
    }
  }, [router])
  return null
}
