import { X } from 'lucide-react'
import { useState } from 'react'
import { Button } from '@/components/ui/button'
import { isSilenced, rememberDismissal } from '@/lib/pwa/install'

const DISMISS_KEY = 'arbeaute-annonce-plusieurs-rendez-vous'

/**
 * Annonce temporaire de décembre 2026, à retirer après quelques semaines :
 * supprimer ce fichier et ses deux emplois dans `reservation-wizard.tsx`.
 */
export const SeveralVisitsNotice = () => {
  // Le tunnel ne se rend que dans le navigateur : la mémoire y est lisible.
  const [hidden, setHidden] = useState(() => isSilenced(DISMISS_KEY, 90))
  if (hidden) return null

  return (
    <aside
      aria-label="Nouveauté"
      className="mb-8 flex items-start gap-2 rounded-xl bg-brand-soft py-4 pr-2 pl-5"
    >
      <div className="min-w-0 flex-1 py-1">
        <p className="text-lg leading-snug font-medium">
          Nouveau : prenez plusieurs rendez-vous en une fois
        </p>
        <details>
          <summary className="inline-flex min-h-11 cursor-pointer list-none items-center font-medium text-primary underline decoration-primary/35 underline-offset-5 hover:decoration-primary [&::-webkit-details-marker]:hidden">
            Comment faire ?
          </summary>
          <ol className="list-decimal space-y-2 pt-1 pb-2 pl-5 leading-relaxed">
            <li>Choisissez un premier soin.</li>
            <li>
              Un autre soin le même jour ? Appuyez sur{' '}
              <strong className="font-medium">Ajouter un autre soin</strong>.
            </li>
            <li>
              Choisissez l’heure. Pour revenir un autre jour, appuyez ensuite
              sur{' '}
              <strong className="font-medium">Ajouter une autre date</strong>.
            </li>
            <li>
              Donnez vos coordonnées et confirmez le tout, une seule fois.
            </li>
          </ol>
        </details>
      </div>
      <Button
        type="button"
        variant="ghost"
        size="icon"
        onClick={() => {
          rememberDismissal(DISMISS_KEY)
          setHidden(true)
        }}
        aria-label="Masquer cette annonce"
        className="shrink-0 text-muted-foreground"
      >
        <X className="size-4" />
      </Button>
    </aside>
  )
}
