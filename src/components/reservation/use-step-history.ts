import { useEffect, useEffectEvent, useRef } from 'react'
import { useLocation, useNavigate } from 'react-router'
import type { BookingPath } from '@/lib/analytics/events'
import {
  arriveAt,
  followView,
  readStepEntry,
  type StepEntry,
  type StepTrail,
  startTrail,
} from '@/lib/reservation/step-history'

const currentAddress = () => window.location.pathname + window.location.search

/**
 * Une entrée d'historique par écran : le bouton « retour » du téléphone recule
 * d'une étape au lieu de quitter la réservation. Les écrans changent d'étape
 * comme avant ; l'historique suit, et `onShow` fait le chemin inverse.
 */
export const useStepHistory = ({
  parcours,
  view,
  path,
  done,
  canShow,
  onShow,
}: {
  parcours: BookingPath
  /** Nomme l'écran affiché ; deux écrans différents, deux noms. */
  view: string
  /** L'adresse à montrer ; `null` : celle d'arrivée. */
  path: string | null
  /** Réservé : les étapes n'existent plus, « retour » quitte la page. */
  done: boolean
  canShow: (view: string) => boolean
  onShow: (view: string) => void
}): void => {
  const location = useLocation()
  const navigate = useNavigate()
  const trailRef = useRef<StepTrail | null>(null)

  /** Pose le fil sur l'entrée en cours, ou sur une nouvelle. */
  const write = (trail: StepTrail, replace: boolean) => {
    trailRef.current = trail
    void navigate(path ?? currentAddress(), {
      replace,
      state: { parcours, trail: trail.id, rank: trail.position },
      preventScrollReset: true,
    })
  }

  const start = (over: StepEntry | null) =>
    write(startTrail(Math.random().toString(36), view, over), true)

  /** Première arrivée, ou lien suivi vers cette même page. */
  const enter = useEffectEvent(() => {
    const entry = readStepEntry(location.state)
    if (!trailRef.current || !entry) start(entry)
  })

  const pop = useEffectEvent((state: unknown) => {
    const entry = readStepEntry(state)
    const trail = trailRef.current
    // Une autre page, ou un autre parcours : le routeur s'en charge.
    if (!trail || entry?.parcours !== parcours) return
    const arrival = arriveAt(trail, entry, next => !done && canShow(next))
    if (arrival.type === 'return') void navigate(arrival.delta)
    else if (arrival.type === 'leave') {
      // Sans page avant celle-ci, le navigateur ne bouge pas : le fil doit
      // alors tenir ici.
      start(entry)
      void navigate(arrival.delta)
    } else if (arrival.type === 'show') {
      trailRef.current = { ...trail, position: entry.rank }
      onShow(arrival.view)
      // L'entrée d'une étape passée garde l'adresse d'un choix d'avant.
    } else if (path && path !== currentAddress()) write(trail, true)
  })

  const follow = useEffectEvent(() => {
    const trail = trailRef.current
    if (!trail) return
    if (done) {
      trailRef.current = { ...trail, position: 0 }
      if (trail.position > 0) void navigate(-trail.position)
      return
    }
    const { trail: next, delta } = followView(trail, view)
    if (delta < 0) {
      trailRef.current = next
      void navigate(delta)
    } else if (delta > 0) write(next, false)
    else if (path && path !== currentAddress()) write(next, true)
  })

  // biome-ignore lint/correctness/useExhaustiveDependencies: chaque entrée a sa clé.
  useEffect(() => enter(), [location.key])
  // Pas `location` : le routeur la publie dans une transition, que React retient
  // tant qu'un envoi ou un chargement du calendrier est en route.
  useEffect(() => {
    const listen = (event: PopStateEvent) => pop(event.state?.usr)
    window.addEventListener('popstate', listen)
    return () => window.removeEventListener('popstate', listen)
  }, [])
  // biome-ignore lint/correctness/useExhaustiveDependencies: c'est l'écran, ou son adresse, qui change.
  useEffect(() => follow(), [view, path, done])
}
