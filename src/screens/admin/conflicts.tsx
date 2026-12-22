import { useLoaderData } from 'react-router'
import { AdminPage, AdminPageHeader } from '@/components/admin/admin-page'
import { CustomerCallButton } from '@/components/admin/customer-call-button'
import { Button } from '@/components/ui/button'
import { EmptyState } from '@/components/ui/empty-state'
import { Link } from '@/components/ui/link'
import { formatSlotTime, formatUpcomingMoment } from '@/lib/reservation/time'
import { capitalizeFirst } from '@/lib/utils/format'
import type { ConflictsResponse } from '@/pages/admin/conflicts'

const ConflictsScreen = () => {
  const { conflicts, groups, appointments } = useLoaderData<ConflictsResponse>()
  return (
    <AdminPage>
      <AdminPageHeader
        backHref="/admin"
        backLabel="Agenda"
        title="Rendez-vous en même temps"
        description={
          groups.length
            ? 'Appelez une des personnes, puis déplacez son rendez-vous.'
            : undefined
        }
      />
      {groups.length ? (
        groups.map(group => {
          const together = appointments.filter(appointment =>
            group.includes(appointment.id),
          )
          // Les soins ne se touchent pas, seuls l'installation ou le rangement
          // débordent : sans cette phrase, les heures affichées semblent justes.
          const buffersOnly = conflicts
            .filter(conflict => group.includes(conflict.firstId))
            .every(conflict => conflict.buffersOnly)
          return (
            <section
              key={group[0]}
              className="mt-7 rounded-xl border border-destructive/40 px-5 pt-5 pb-1"
            >
              <h2 className="font-heading text-2xl">
                {together[0]
                  ? capitalizeFirst(
                      formatUpcomingMoment(new Date(together[0].startsAt)),
                    )
                  : 'Plusieurs rendez-vous'}
              </h2>
              {buffersOnly ? (
                <p className="mt-1 leading-relaxed text-muted-foreground">
                  Il manque le temps d’installer ou de ranger entre les deux
                </p>
              ) : null}
              <ul className="mt-2 divide-y">
                {together.map(appointment => {
                  const name =
                    [
                      appointment.customerFirstName,
                      appointment.customerLastName,
                    ]
                      .filter(Boolean)
                      .join(' ') || 'Sans nom'
                  return (
                    <li key={appointment.id} className="py-4">
                      <Link
                        href={`/admin/appointments/${appointment.id}`}
                        className="text-lg font-medium underline-offset-4 hover:underline"
                      >
                        {name}
                      </Link>
                      <p className="text-muted-foreground">
                        {formatSlotTime(new Date(appointment.startsAt))}–
                        {formatSlotTime(new Date(appointment.endsAt))},{' '}
                        {appointment.serviceNameSnapshot}
                      </p>
                      <div className="mt-3 grid gap-2 sm:flex">
                        <Button asChild size="lg" variant="outline">
                          <Link
                            href={`/admin/appointments/${appointment.id}/deplacer`}
                          >
                            Déplacer
                          </Link>
                        </Button>
                        <CustomerCallButton
                          phone={appointment.customerPhone}
                          customerName={name}
                        />
                      </div>
                    </li>
                  )
                })}
              </ul>
            </section>
          )
        })
      ) : (
        <EmptyState
          className="mt-6"
          title="Chaque rendez-vous a sa place"
          action={
            <Button asChild variant="outline">
              <Link href="/admin">Revenir à l’agenda</Link>
            </Button>
          }
        />
      )}
    </AdminPage>
  )
}

export default ConflictsScreen
