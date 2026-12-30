import { ChevronDown } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import { useLocation } from 'react-router'
import { Button } from '@/components/ui/button'
import { Link } from '@/components/ui/link'
import { RECORDING_CHOICE_EVENT } from '@/lib/analytics'
import {
  chooseRecording,
  recordingChoice,
  recordsCurrentPage,
} from '@/lib/analytics/client'

/**
 * Demande l'accord pour enregistrer la visite, sans rien bloquer. Sa hauteur
 * est donnée au reste de la page (`--bandeau`) : les barres de réservation se
 * posent au-dessus.
 */
export const RecordingBanner = () => {
  // Relire la règle à chaque changement de page.
  useLocation()
  const [pending, setPending] = useState(() => recordingChoice() === 'pending')
  const [reopened, setReopened] = useState(false)
  const bannerRef = useRef<HTMLElement>(null)
  const visible = reopened || (pending && recordsCurrentPage())

  useEffect(() => {
    const reopen = () => setReopened(true)
    window.addEventListener(RECORDING_CHOICE_EVENT, reopen)
    return () => window.removeEventListener(RECORDING_CHOICE_EVENT, reopen)
  }, [])

  // Demandée depuis le pied de page, elle reçoit le focus ; d'elle-même, jamais.
  useEffect(() => {
    if (reopened) bannerRef.current?.focus()
  }, [reopened])

  useEffect(() => {
    const banner = bannerRef.current
    if (!visible || !banner) return
    const root = document.documentElement
    // À l'image suivante : changer la page pendant la mesure la ferait boucler.
    const observer = new ResizeObserver(() =>
      requestAnimationFrame(() =>
        root.style.setProperty('--bandeau', `${banner.offsetHeight}px`),
      ),
    )
    observer.observe(banner)
    return () => {
      observer.disconnect()
      root.style.removeProperty('--bandeau')
    }
  }, [visible])

  if (!visible) return null

  const answer = (accepted: boolean) => {
    setPending(false)
    setReopened(false)
    chooseRecording(accepted)
  }

  return (
    <section
      ref={bannerRef}
      tabIndex={-1}
      data-recording-banner
      data-no-print
      aria-label="Enregistrement de votre visite"
      className="fixed inset-x-0 bottom-0 z-30 border-t bg-card px-5 pt-2 pb-[max(0.5rem,env(safe-area-inset-bottom))] text-sm focus:outline-none sm:px-8"
    >
      <div className="mx-auto flex max-w-6xl flex-wrap items-center gap-x-4">
        <p className="basis-full pt-1 text-balance sm:basis-auto sm:pt-0">
          Peut-on enregistrer votre visite pour améliorer le site{'\u00a0'}?
        </p>
        {/* Ouvert, il prend sa propre ligne, au-dessus des deux réponses. */}
        <details className="group open:basis-full open:pb-2">
          <summary className="inline-flex min-h-11 cursor-pointer list-none items-center gap-1 underline underline-offset-4 [&::-webkit-details-marker]:hidden">
            Détails
            <ChevronDown
              className="size-4 group-open:rotate-180"
              aria-hidden="true"
            />
          </summary>
          <p className="max-w-xl leading-relaxed text-muted-foreground">
            Nous voyons les pages, les clics et le défilement, jamais ce que
            vous écrivez. Gardé un mois.{' '}
            <Link
              href="/politique-de-confidentialite"
              // Une réservation en cours ne doit pas être perdue.
              target="_blank"
              className="underline underline-offset-4"
            >
              Politique de confidentialité
            </Link>
          </p>
        </details>
        <div className="ml-auto flex gap-2">
          <Button
            type="button"
            variant="outline"
            size="sm"
            onClick={() => answer(false)}
          >
            Refuser
          </Button>
          <Button
            type="button"
            variant="outline"
            size="sm"
            onClick={() => answer(true)}
          >
            Accepter
          </Button>
        </div>
      </div>
    </section>
  )
}
