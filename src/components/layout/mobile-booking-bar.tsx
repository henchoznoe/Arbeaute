import { useEffect, useState } from 'react'
import { Link } from '@/components/ui/link'
import { navigationItemBaseClass } from '@/components/ui/navigation'

export const MobileBookingBar = () => {
  const [primaryActionVisible, setPrimaryActionVisible] = useState(true)
  const [installPromptVisible, setInstallPromptVisible] = useState(false)

  useEffect(() => {
    const actions = Array.from(
      document.querySelectorAll('[data-primary-booking-cta]'),
    )
    const visibility = new Map<Element, boolean>()
    const updateVisibility = () =>
      setPrimaryActionVisible([...visibility.values()].some(Boolean))
    const observer = new IntersectionObserver(
      entries => {
        for (const entry of entries)
          visibility.set(entry.target, entry.isIntersecting)
        updateVisibility()
      },
      { threshold: 0.35 },
    )

    for (const action of actions) {
      visibility.set(action, false)
      observer.observe(action)
    }
    updateVisibility()

    return () => observer.disconnect()
  }, [])

  useEffect(() => {
    const updateVisibility = () =>
      setInstallPromptVisible(
        document.querySelector('[data-install-prompt]') !== null,
      )
    const observer = new MutationObserver(updateVisibility)
    observer.observe(document.body, { childList: true, subtree: true })
    updateVisibility()

    return () => observer.disconnect()
  }, [])

  const hidden = primaryActionVisible || installPromptVisible

  return (
    <nav
      data-mobile-booking-bar
      aria-label="Actions de réservation"
      aria-hidden={hidden}
      className={`fixed inset-x-0 bottom-[var(--bandeau,0px)] z-40 border-t bg-card px-3 pt-2 pb-[max(0.5rem,env(safe-area-inset-bottom))] transition duration-200 lg:hidden ${
        hidden
          ? 'pointer-events-none translate-y-full opacity-0'
          : 'translate-y-0 opacity-100'
      }`}
    >
      <div className="mx-auto grid max-w-md grid-cols-2 gap-2">
        <Link
          href="/mes-rendez-vous"
          tabIndex={hidden ? -1 : undefined}
          className={`${navigationItemBaseClass} h-12 border border-input px-3 text-center`}
        >
          Mes rendez-vous
        </Link>
        <Link
          href="/reservation"
          data-attr="reserver-barre-mobile"
          tabIndex={hidden ? -1 : undefined}
          className={`${navigationItemBaseClass} h-12 bg-primary px-4 text-primary-foreground`}
        >
          Réserver
        </Link>
      </div>
    </nav>
  )
}
