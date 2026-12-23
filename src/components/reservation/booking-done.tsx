import type { ReactNode, Ref } from 'react'
import { ConfirmationActions } from '@/components/reservation/confirmation-actions'
import { ConsentFormNotice } from '@/components/reservation/consent-form-notice'
import { Link } from '@/components/ui/link'
import type { BookingResult } from '@/lib/actions/reservation'
import { contact } from '@/lib/constants/contact'
import { describeConfirmationDelivery } from '@/lib/reservation/confirmation-wording'
import type { ConsentForm } from '@/lib/reservation/visits'
import { capitalizeFirst } from '@/lib/utils/format'

/** Le fil se noue : la réservation est faite. */
const Knot = () => (
  <svg
    viewBox="0 0 220 56"
    aria-hidden="true"
    fill="none"
    className="h-14 w-55 text-primary"
  >
    <path
      d="M2 46H88C132 46 140 8 110 8S88 46 132 46H218"
      pathLength={1}
      stroke="currentColor"
      strokeWidth={2.5}
      strokeLinecap="round"
      className="fil-trace"
    />
  </svg>
)

/** La première séance d'un forfait, toujours un seul soin. */
interface PackageAppointment {
  serviceLabel: string
  dateLabel: string
  priceLabel: string
  startsAt: string
  endsAt: string
  calendar: string
  confirmationEmailTo: string | null
}

export const BookingDone = ({
  sectionRef,
  headingRef,
  booking,
  appointment,
  consentForms = [],
  children,
}: Readonly<
  {
    sectionRef?: Ref<HTMLElement>
    headingRef?: Ref<HTMLHeadingElement>
    consentForms?: ConsentForm[]
    children?: ReactNode
  } & (
    | { booking: NonNullable<BookingResult['booking']>; appointment?: never }
    | { booking?: never; appointment: PackageAppointment }
  )
>) => {
  const { calendar, confirmationEmailTo } = booking ?? appointment
  const visit = booking
    ? booking.visits[0]
    : {
        ...appointment,
        services: [
          { serviceLabel: appointment.serviceLabel, timeLabel: undefined },
        ],
      }
  if (!visit) return null
  const delivery = describeConfirmationDelivery(confirmationEmailTo)
  return (
    <section ref={sectionRef} data-print-receipt className="mx-auto max-w-2xl">
      <Knot />
      <h2
        ref={headingRef}
        tabIndex={-1}
        className="mt-4 font-heading text-title focus:outline-none"
      >
        C’est réservé
      </h2>
      <div className="mt-5 rounded-xl bg-brand-soft p-5 sm:p-7">
        <p className="font-heading text-2xl leading-snug text-balance sm:text-3xl">
          {capitalizeFirst(visit.dateLabel)}
        </p>
        {visit.services.length > 1 ? (
          <ul className="mt-3 text-lg">
            {visit.services.map(service => (
              <li key={service.timeLabel}>
                {service.timeLabel} {service.serviceLabel}
              </li>
            ))}
          </ul>
        ) : (
          <p className="mt-3 text-lg">{visit.services[0]?.serviceLabel}</p>
        )}
        <p>{visit.priceLabel}</p>
        <p className="mt-3">{contact.address}</p>
      </div>
      {children}
      {delivery ? (
        <div className="mt-6 leading-relaxed">
          <p className="font-medium wrap-anywhere">{delivery.title}</p>
          <p className="text-muted-foreground">{delivery.detail}</p>
        </div>
      ) : null}
      {consentForms.map(form => (
        <div key={form.url} className="mt-6">
          <ConsentFormNotice {...form} />
        </div>
      ))}
      <ConfirmationActions appointment={{ ...visit, calendar }} />
      <p className="mt-8 border-t pt-6 leading-relaxed" data-no-print>
        Un empêchement ? Déplacez ou annulez dans{' '}
        <Link
          href="/mes-rendez-vous"
          className="font-medium underline underline-offset-4"
        >
          Mes rendez-vous
        </Link>
        , avec votre adresse e-mail.
      </p>
    </section>
  )
}
