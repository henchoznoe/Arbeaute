import { EmailList } from '@/components/admin/email-list'
import type { EmailDelivery } from '@/lib/admin/emails'

/** Les e-mails d'un rendez-vous, avec de quoi renvoyer ceux qui ne sont pas partis. */
export const AppointmentEmailStatus = ({
  deliveries,
}: Readonly<{ deliveries: EmailDelivery[] }>) =>
  deliveries.length ? (
    <EmailList
      deliveries={deliveries}
      on="appointment"
      className="border-y-0 pb-3 pl-8"
    />
  ) : (
    <p className="pb-4 pl-8 text-muted-foreground">Aucun e-mail envoyé</p>
  )
