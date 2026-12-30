import { lazy, Suspense, useEffect, useLayoutEffect, useState } from 'react'
import { useLocation } from 'react-router'
import { followPage, startAnalytics } from '@/lib/analytics'

const RecordingBanner = lazy(async () => ({
  default: (await import('./recording-banner')).RecordingBanner,
}))

export const Analytics = () => {
  const { pathname, search } = useLocation()
  const [running, setRunning] = useState(false)

  // Avant l'affichage : plus tard, l'enregistreur aurait déjà vu la page privée.
  // biome-ignore lint/correctness/useExhaustiveDependencies: c'est le changement d'adresse qui compte.
  useLayoutEffect(followPage, [pathname, search])

  useEffect(() => {
    void startAnalytics().then(setRunning)
  }, [])

  return running ? (
    <Suspense fallback={null}>
      <RecordingBanner />
    </Suspense>
  ) : null
}
