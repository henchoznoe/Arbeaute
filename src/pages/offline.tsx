import { Button } from '@/components/ui/button'
import { Link } from '@/components/ui/link'
import { PublicMessage } from '@/components/ui/public-message'

export const meta = () => [
  { title: 'Hors ligne | Arbeauté' },
  { name: 'robots', content: 'noindex, nofollow' },
]

/** Page de repli mise en cache par `public/sw.js` quand le réseau manque. */
const OfflinePage = () => (
  <PublicMessage
    title="Pas de connexion"
    description="Vérifiez votre connexion internet, puis réessayez."
    actions={
      <Button asChild size="lg">
        <Link href="/">Réessayer</Link>
      </Button>
    }
  />
)

export default OfflinePage
