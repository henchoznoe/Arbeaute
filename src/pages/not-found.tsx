import { Button } from '@/components/ui/button'
import { Link } from '@/components/ui/link'
import { PublicMessage } from '@/components/ui/public-message'

export const meta = () => [
  { title: 'Page introuvable | Arbeauté' },
  { name: 'robots', content: 'noindex, nofollow' },
]

/** Une adresse qui ne mène à rien : on nomme les deux pages qui servent. */
const PublicNotFound = () => (
  <PublicMessage
    title="Cette page n’existe pas"
    description="L’adresse est peut-être ancienne ou mal recopiée."
    actions={
      <>
        <Button asChild size="lg">
          <Link href="/reservation">Prendre rendez-vous</Link>
        </Button>
        <Button asChild size="lg" variant="outline">
          <Link href="/">Aller à l’accueil</Link>
        </Button>
      </>
    }
  />
)

export default PublicNotFound
