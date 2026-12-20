import { CircleCheck, Clock3, TriangleAlert } from 'lucide-react'

export interface PublicationStatusValue {
  state: 'up-to-date' | 'pending' | 'stalled'
}

/**
 * Les pages publiques sont prérendues : une modification du catalogue n'y
 * apparaît qu'après la mise en ligne automatique, quelques minutes plus tard.
 * Cette ligne le dit, pour qu'Arzu ne croie pas son changement perdu.
 */
export const PublicationStatus = ({
  status,
}: Readonly<{ status?: PublicationStatusValue }>) => {
  if (!status) return null
  const {
    icon: Icon,
    text,
    tone,
  } = {
    'up-to-date': {
      icon: CircleCheck,
      text: 'Site à jour : vos dernières modifications sont en ligne.',
      tone: 'text-muted-foreground',
    },
    pending: {
      icon: Clock3,
      text: 'Mise en ligne en cours… Vos modifications seront visibles sur le site dans quelques minutes.',
      tone: 'text-foreground',
    },
    stalled: {
      icon: TriangleAlert,
      text: 'La mise en ligne prend plus de temps que prévu. Vos modifications sont enregistrées ; prévenez Noé si le site ne les montre pas d’ici une heure.',
      tone: 'text-destructive',
    },
  }[status.state]
  return (
    <p
      role="status"
      className={`mt-3 flex items-start gap-2 text-sm leading-snug ${tone}`}
    >
      <Icon className="mt-0.5 size-4 shrink-0" />
      {text}
    </p>
  )
}
