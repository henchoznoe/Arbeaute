import { Button } from '@/components/ui/button'
import { ErrorScreen } from '@/components/ui/error-screen'
import { Link } from '@/components/ui/link'

/** Un identifiant inconnu : le rendez-vous ou la fiche a pu être supprimé. */
const AdminNotFound = () => (
  <ErrorScreen
    title="Cette page n’existe plus"
    description="Le rendez-vous, le client ou la prestation a peut-être été supprimé."
    actions={
      <>
        <Button asChild>
          <Link href="/admin">Revenir à l’agenda</Link>
        </Button>
        <Button asChild variant="outline">
          <Link href="/admin/customers">Chercher un client</Link>
        </Button>
      </>
    }
  />
)

export default AdminNotFound
