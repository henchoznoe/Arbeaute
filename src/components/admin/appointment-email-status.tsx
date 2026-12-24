import { EmailRow } from '@/components/admin/email-row'
import type { EmailDelivery } from '@/lib/admin/emails'

/** Les e-mails d'un rendez-vous, avec de quoi renvoyer ceux qui ne sont pas partis. */
export const AppointmentEmailStatus = ({
  deliveries,
}: Readonly<{ deliveries: EmailDelivery[] }>) =>
  deliveries.length ? (
    <ul className="divide-y pb-3 pl-8">
      {deliveries.map(delivery => (
        <EmailRow key={delivery.id} delivery={delivery} on="appointment" />
      ))}
    </ul>
  ) : (
    <p className="pb-4 pl-8 text-muted-foreground">Aucun e-mail envoyé</p>
  )
