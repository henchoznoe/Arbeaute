import { useEffect, useLayoutEffect } from 'react'
import { useLocation } from 'react-router'
import { followPage, startAnalytics } from '@/lib/analytics'

export const Analytics = () => {
  const { pathname, search } = useLocation()

  // Avant l'affichage : plus tard, l'enregistreur aurait déjà vu la page privée.
  // biome-ignore lint/correctness/useExhaustiveDependencies: c'est le changement d'adresse qui compte.
  useLayoutEffect(followPage, [pathname, search])

  useEffect(() => {
    void startAnalytics()
  }, [])

  return null
}
