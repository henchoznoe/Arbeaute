import { useEffect } from 'react'
import { isRouteErrorResponse, useRouteError } from 'react-router'
import { reportError } from '@/lib/analytics'

/**
 * L'erreur de l'écran, signalée : React l'a rattrapée, PostHog ne la verrait
 * pas. Une réponse de l'API (404, panne) est déjà comptée à part ou attendue.
 */
export const useReportedRouteError = (): unknown => {
  const error = useRouteError()
  useEffect(() => {
    if (!isRouteErrorResponse(error)) reportError(error)
  }, [error])
  return error
}
