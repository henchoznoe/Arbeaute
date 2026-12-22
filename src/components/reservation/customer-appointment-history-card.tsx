import { Link } from '@/components/ui/link'
import {
  type CustomerAppointmentState,
  customerAppointmentStateLabels,
} from '@/lib/reservation/customer-appointments'
import { capitalizeFirst } from '@/lib/utils/format'

interface CustomerAppointmentHistoryCardProps {
  bookingPath: string | null
  dateLabel: string
  serviceLabel: string
  state: Exclude<CustomerAppointmentState, 'UPCOMING'>
}

export const CustomerAppointmentHistoryCard = ({
  bookingPath,
  dateLabel,
  serviceLabel,
  state,
}: Readonly<CustomerAppointmentHistoryCardProps>) => (
  <li className="py-4 sm:flex sm:items-center sm:justify-between sm:gap-8">
    <div>
      <p className="font-medium">{serviceLabel}</p>
      <p className="text-muted-foreground">
        {capitalizeFirst(dateLabel)},{' '}
        {customerAppointmentStateLabels[state].toLowerCase()}
      </p>
    </div>
    {bookingPath ? (
      <Link
        href={bookingPath}
        className="inline-flex min-h-11 shrink-0 items-center font-medium text-primary underline decoration-primary/35 underline-offset-5 hover:decoration-primary"
      >
        Réserver à nouveau
      </Link>
    ) : null}
  </li>
)
