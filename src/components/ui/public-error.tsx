import { Button } from '@/components/ui/button'
import { Link } from '@/components/ui/link'
import { PublicMessage } from '@/components/ui/public-message'

/**
 * Ce que voit quelqu'un quand une page publique échoue. Sans lui, ce serait
 * l'écran par défaut du routeur : en anglais, et sans dire quoi faire.
 */
export const PublicError = ({ reset }: Readonly<{ reset: () => void }>) => (
  <PublicMessage
    title="Cette page n’a pas pu s’afficher"
    description="Le problème vient de notre site. Réessayez, et si cet écran revient, réservez par téléphone."
    actions={
      <>
        <Button type="button" size="lg" onClick={reset}>
          Réessayer
        </Button>
        <Button asChild size="lg" variant="outline">
          <Link href="/">Aller à l’accueil</Link>
        </Button>
      </>
    }
  />
)
