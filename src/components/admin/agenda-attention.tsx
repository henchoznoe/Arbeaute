import { ChevronRight } from 'lucide-react'
import { Link } from '@/components/ui/link'
import { formatServiceLabel } from '@/lib/reservation/service-label'
import { formatSlotTime, formatUpcomingMoment } from '@/lib/reservation/time'
import { capitalizeFirst } from '@/lib/utils/format'
import type { AgendaAttention as AgendaAttentionData } from '@/pages/admin/agenda'

const personName = (person: {
  firstName?: string | null
  lastName: string
}): string =>
  [person.firstName, person.lastName].filter(Boolean).join(' ') || 'Sans nom'

const joinNames = (names: string[]): string =>
  names.length < 2
    ? (names[0] ?? '')
    : `${names.slice(0, -1).join(', ')} et ${names.at(-1)}`

interface AttentionItem {
  key: string
  title: string
  detail: string
  action: string
  href: string
}

const listItems = ({
  requests,
  conflicts,
  credits,
}: AgendaAttentionData): AttentionItem[] => {
  const now = new Date(requests.now)
  return [
    ...requests.requests
      .filter(
        request =>
          request.status === 'PENDING' && new Date(request.answerBy) > now,
      )
      .map(request => ({
        key: request.id,
        title: `${personName(request.customer)} demande un rendez-vous`,
        detail: `${capitalizeFirst(formatUpcomingMoment(new Date(request.requestedStartsAt)))} · ${formatServiceLabel(request.serviceNameSnapshot, request.categoryName)} · à répondre avant ${formatSlotTime(new Date(request.answerBy))}`,
        action: 'Répondre',
        href: '/admin/demandes',
      })),
    ...conflicts.groups.map(group => {
      const appointments = conflicts.appointments.filter(appointment =>
        group.includes(appointment.id),
      )
      const names = appointments.map(appointment =>
        personName({
          firstName: appointment.customerFirstName,
          lastName: appointment.customerLastName,
        }),
      )
      return {
        key: group.join(),
        title: `${joinNames(names)} sont en même temps`,
        detail: appointments[0]
          ? capitalizeFirst(
              formatUpcomingMoment(new Date(appointments[0].startsAt)),
            )
          : '',
        action: 'Déplacer',
        href: '/admin/conflits',
      }
    }),
    ...credits.sessions.map(session => ({
      key: session.id,
      title: `${personName({ firstName: session.customerFirstName, lastName: session.customerLastName })} : séance annulée ou manquée`,
      detail: `Faut-il la redonner ? ${session.packageNameSnapshot}`,
      action: 'Décider',
      href: '/admin/packages/credits',
    })),
  ]
}

/**
 * Ce qui attend une décision, au-dessus de la semaine : Arzu n'ouvrait jamais
 * l'onglet qui le rangeait à part. Rien ne s'affiche quand tout est réglé.
 */
export const AgendaAttention = ({
  attention,
}: Readonly<{ attention: AgendaAttentionData | null }>) => {
  const items = attention ? listItems(attention) : []
  if (!items.length) return null
  return (
    <section
      aria-labelledby="attention-title"
      className="mb-6 rounded-xl bg-primary px-4 pt-4 pb-1 text-primary-foreground sm:mb-8 sm:px-6 sm:pt-5"
    >
      <h2 id="attention-title" className="font-heading text-2xl">
        {items.length === 1
          ? 'Une chose à régler'
          : `${items.length} choses à régler`}
      </h2>
      <ul className="mt-2 divide-y divide-primary-foreground/20">
        {items.map(item => (
          <li key={item.key}>
            <Link
              href={item.href}
              className="group flex min-h-16 items-center justify-between gap-4 py-3"
            >
              <span className="min-w-0">
                <span className="block text-lg leading-snug font-medium">
                  {item.title}
                </span>
                <span className="mt-0.5 block leading-snug opacity-85">
                  {item.detail}
                </span>
              </span>
              <span className="inline-flex min-h-11 shrink-0 items-center gap-1 rounded-lg bg-primary-foreground px-3 font-medium text-primary transition-colors group-hover:bg-brand-soft">
                {item.action}
                <ChevronRight
                  className="size-4 max-sm:hidden"
                  aria-hidden="true"
                />
              </span>
            </Link>
          </li>
        ))}
      </ul>
    </section>
  )
}
