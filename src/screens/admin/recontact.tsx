import { Phone } from 'lucide-react'
import { type ReactNode, useState, useTransition } from 'react'
import { useLoaderData } from 'react-router'
import {
  AdminPage,
  AdminPageHeader,
  AdminSection,
  Notice,
  rowListClass,
} from '@/components/admin/admin-page'
import { Button } from '@/components/ui/button'
import { EmptyState } from '@/components/ui/empty-state'
import { Link } from '@/components/ui/link'
import { markCustomerRecontacted } from '@/lib/actions/admin-customers'
import { formatDayDate } from '@/lib/reservation/time'
import type { RecontactResponse } from '@/pages/admin/recontact'

const RecontactScreen = () => {
  const { packages, away } = useLoaderData<RecontactResponse>()
  /** Gardés à l'écran jusqu'au prochain passage, pour pouvoir revenir en arrière. */
  const [done, setDone] = useState<ReadonlySet<string>>(new Set())
  const [error, setError] = useState<string | null>(null)
  const [pending, startTransition] = useTransition()

  const mark = (customerId: string, value: boolean) =>
    startTransition(async () => {
      const result = await markCustomerRecontacted(customerId, value)
      setError(result.ok ? null : result.message)
      if (!result.ok) return
      setDone(current => {
        const next = new Set(current)
        if (value) next.add(customerId)
        else next.delete(customerId)
        return next
      })
    })

  const row = (
    key: string,
    person: { id: string; name: string; phone: string },
    detail: ReactNode,
  ) => {
    const isDone = done.has(person.id)
    return (
      <li key={key} className="py-3.5">
        <div className="flex items-start gap-2">
          <Link
            href={`/admin/customers/${person.id}`}
            className="group min-w-0 flex-1"
          >
            <span className="block text-lg leading-snug font-medium wrap-anywhere decoration-primary/50 underline-offset-4 group-hover:underline">
              {person.name}
            </span>
            <span className="mt-0.5 block leading-snug text-muted-foreground">
              {detail}
            </span>
          </Link>
          <a
            href={`tel:${person.phone.replace(/\s/g, '')}`}
            aria-label={`Appeler ${person.name}`}
            className="grid size-12 shrink-0 place-items-center rounded-lg text-primary transition-colors hover:bg-brand-soft"
          >
            <Phone className="size-5" />
          </a>
        </div>
        <Button
          type="button"
          variant="outline"
          disabled={pending}
          onClick={() => mark(person.id, !isDone)}
          className="mt-2"
        >
          {isDone ? 'Noté, revenir en arrière' : 'C’est fait'}
          <span className="sr-only"> pour {person.name}</span>
        </Button>
      </li>
    )
  }

  return (
    <AdminPage>
      <AdminPageHeader
        backHref="/admin/customers"
        backLabel="Clients"
        title="Clients à recontacter"
        description="Le site n’écrit à personne : c’est vous qui appelez. « C’est fait » retire la personne de la liste pour trois mois."
      />
      {error ? (
        <Notice tone="danger" className="mt-5">
          {error}
        </Notice>
      ) : null}
      {packages.length ? (
        <AdminSection
          title="Leur forfait se termine"
          description="Moins de deux mois, et des séances pas encore prises"
        >
          <ul className={rowListClass}>
            {packages.map(item =>
              row(
                item.customerPackageId,
                { id: item.customerId, name: item.name, phone: item.phone },
                `${item.packageName}, encore ${item.remaining} séance${item.remaining > 1 ? 's' : ''} jusqu’au ${formatDayDate(new Date(item.expiresAt))}`,
              ),
            )}
          </ul>
        </AdminSection>
      ) : null}
      {away.length ? (
        <AdminSection
          title="Pas revenus depuis trois mois"
          description={
            away.length === 100
              ? 'Et rien de prévu. Les cent plus récents.'
              : 'Et rien de prévu'
          }
        >
          <ul className={rowListClass}>
            {away.map(item =>
              row(
                item.id,
                item,
                `${item.serviceLabel}, le ${formatDayDate(new Date(item.lastVisitAt))} (${item.visitCount} visite${item.visitCount > 1 ? 's' : ''} en tout)`,
              ),
            )}
          </ul>
        </AdminSection>
      ) : null}
      {packages.length || away.length ? null : (
        <EmptyState
          className="mt-6"
          title="Personne à rappeler"
          description="Tout le monde est venu récemment, ou a déjà un rendez-vous."
        />
      )}
    </AdminPage>
  )
}

export default RecontactScreen
