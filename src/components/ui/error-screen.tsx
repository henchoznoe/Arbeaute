import type { ReactNode } from 'react'
import { MAIN_CONTENT_ID } from '@/components/ui/skip-link'

/**
 * L'écran des pages d'erreur et d'introuvable de l'administration : ce qui
 * s'est passé, puis quoi faire (`docs/vocabulaire.md`).
 */
export const ErrorScreen = ({
  title,
  description,
  actions,
}: Readonly<{
  title: string
  description: string
  actions: ReactNode
}>) => (
  <main
    id={MAIN_CONTENT_ID}
    className="ph-no-capture mx-auto flex min-h-[80vh] max-w-xl flex-col justify-center px-5 py-16"
  >
    <h1 className="font-heading text-title text-balance">{title}</h1>
    <p className="mt-3 text-lg leading-relaxed text-muted-foreground">
      {description}
    </p>
    <div className="mt-8 flex flex-col gap-3 sm:flex-row sm:flex-wrap">
      {actions}
    </div>
  </main>
)
