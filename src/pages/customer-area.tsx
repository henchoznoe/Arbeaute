import { Check, ChevronDown } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import {
  type ClientLoaderFunctionArgs,
  useLoaderData,
  useRevalidator,
  useSearchParams,
} from 'react-router'
import { SiteHeader } from '@/components/layout/site-header'
import { CustomerAppointmentCard } from '@/components/reservation/customer-appointment-card'
import { CustomerAppointmentHistoryCard } from '@/components/reservation/customer-appointment-history-card'
import { CustomerDetails } from '@/components/reservation/customer-details'
import { PendingRequestCard } from '@/components/reservation/pending-request-card'
import { SignInForm } from '@/components/reservation/sign-in-form'
import { ErrorNote } from '@/components/reservation/wizard-parts'
import { SessionBeads } from '@/components/sections/session-beads'
import { Button } from '@/components/ui/button'
import { Link } from '@/components/ui/link'
import { Skeleton } from '@/components/ui/skeleton'
import { MAIN_CONTENT_ID } from '@/components/ui/skip-link'
import { logoutCustomer } from '@/lib/actions/reservation'
import { apiRead } from '@/lib/api/client'
import { useRefresh } from '@/lib/api/refresh'
import { createPageMetadata } from '@/lib/config/seo'
import { contact } from '@/lib/constants/contact'
import type { CustomerAppointmentState } from '@/lib/reservation/customer-appointments'
import { groupByVisit } from '@/lib/reservation/visits'
import { cn } from '@/lib/utils/cn'

export const meta = () =>
  createPageMetadata({
    title: 'Mes rendez-vous',
    description:
      'Gérez vos rendez-vous Arbeauté, consultez votre historique et réservez à nouveau.',
    path: '/mes-rendez-vous',
    index: false,
  })

/** Ce que renvoie `GET /api/me` : tout l'écran, libellés compris. */
interface AppointmentView {
  id: string
  /** Absent d'une API pas encore à jour, pendant le déploiement. */
  visitId?: string | null
  serviceLabel: string
  dateLabel: string
  dateKey: string
  startsAt: string
  endsAt: string
  canTighten?: boolean
  priceLabel: string
  state: CustomerAppointmentState
  canChange: boolean
  changeDeadlineLabel: string
  bookingPath: string | null
  calendar: string | null
}

interface Dashboard {
  customer: {
    firstName: string | null
    lastName: string
    email: string
    phone: string
    remindersEnabled: boolean
  }
  booking: { min: string; max: string; customerChangeCutoffLabel: string }
  packages: {
    id: string
    name: string
    sessionCount: number
    remainingCredits: number
    pendingDecisions: number
    priceLabel: string
    installmentLabel: string
    validityLabel: string
    canBook: boolean
    bookingPath: string
  }[]
  pendingRequests: {
    id: string
    serviceLabel: string
    dateLabel: string
    priceLabel: string
    answerByLabel: string
  }[]
  upcoming: AppointmentView[]
  history: AppointmentView[]
}

/**
 * Lu dans le navigateur à chaque visite : l'écran dépend de la session. Seul un
 * 401 affiche le formulaire : une panne ne déconnecte personne.
 * Les cartes relancent ce chargement après un déplacement ou une annulation.
 */
export const clientLoader = async (_: ClientLoaderFunctionArgs) =>
  apiRead<Dashboard>('/api/me')

const mainClass =
  'ph-no-capture min-h-screen px-5 pt-26 pb-16 sm:px-8 md:pt-36 md:pb-24'
const headerLinkClass =
  'inline-flex min-h-11 items-center text-right font-medium underline-offset-4 hover:underline'

/** Le titre et deux rendez-vous : la forme de la page la plus fréquente. */
const CustomerAppointmentsSkeleton = () => (
  <>
    <SiteHeader />
    <main id={MAIN_CONTENT_ID} className={mainClass}>
      <section className="mx-auto max-w-2xl">
        <p role="status" className="sr-only">
          Chargement de vos rendez-vous…
        </p>
        <Skeleton className="h-12 w-72 max-w-full" />
        <Skeleton className="mt-8 h-64 rounded-xl" />
        <Skeleton className="mt-4 h-64 rounded-xl" />
      </section>
    </main>
  </>
)

export const HydrateFallback = CustomerAppointmentsSkeleton

const IdentifyForm = ({ message }: Readonly<{ message: string | null }>) => (
  <>
    <SiteHeader
      actions={
        <Link href="/reservation" className={headerLinkClass}>
          Prendre rendez-vous
        </Link>
      }
    />
    <main id={MAIN_CONTENT_ID} className={mainClass}>
      <section className="mx-auto max-w-md">
        <h1 className="mb-8 font-heading text-display">Mes rendez-vous</h1>
        <SignInForm
          notice={message}
          onSignedIn={() => window.location.assign('/mes-rendez-vous')}
        />
        <p className="mt-8 leading-relaxed text-muted-foreground">
          Le bouton « Déplacer ou annuler » de vos e-mails ouvre aussi cette
          page, sans code. Un souci ? Appelez le{' '}
          <a
            href={`tel:${contact.phoneRaw}`}
            className="font-medium whitespace-nowrap underline underline-offset-4"
          >
            {contact.phone}
          </a>
          .
        </p>
      </section>
    </main>
  </>
)

/** Panne ou réseau coupé : la session tient toujours, il suffit de relire. */
const UnreachableNotice = ({
  offline,
  confirmation,
}: Readonly<{
  offline: boolean
  /** Le geste d'avant a abouti ; seule la relecture a échoué. */
  confirmation: string | null
}>) => {
  const { refresh } = useRefresh()
  const retrying = useRevalidator().state === 'loading'
  return (
    <>
      <SiteHeader />
      <main id={MAIN_CONTENT_ID} className={mainClass}>
        <section className="mx-auto max-w-md">
          <h1 className="font-heading text-display">Mes rendez-vous</h1>
          {confirmation ? (
            <p
              role="status"
              className="mt-6 rounded-xl bg-success-soft p-4 text-lg leading-relaxed text-success-strong wrap-anywhere"
            >
              {confirmation}
            </p>
          ) : null}
          <ErrorNote>
            {offline
              ? 'Pas de connexion internet. Vérifiez-la, puis réessayez.'
              : 'Vos rendez-vous ne s’affichent pas pour le moment. Réessayez dans un instant.'}
          </ErrorNote>
          <Button
            type="button"
            size="lg"
            aria-disabled={retrying}
            onClick={() => {
              if (!retrying) refresh()
            }}
          >
            {retrying ? 'Un instant…' : 'Réessayer'}
          </Button>
          <p className="mt-8 leading-relaxed text-muted-foreground">
            C’est urgent ? Appelez le{' '}
            <a
              href={`tel:${contact.phoneRaw}`}
              className="font-medium whitespace-nowrap underline underline-offset-4"
            >
              {contact.phone}
            </a>
            .
          </p>
        </section>
      </main>
    </>
  )
}

const CustomerAppointmentsPage = () => {
  const read = useLoaderData<typeof clientLoader>()
  const error = useSearchParams()[0].get('error')
  // Un objet neuf à chaque fois : deux messages identiques de suite reprennent
  // le focus. Le refus vit ici : la carte, elle, peut repartir neuve.
  const [notice, setNotice] = useState<{ message: string } | null>(null)
  const [failure, setFailure] = useState<{ message: string } | null>(null)
  const noticeRef = useRef<HTMLParagraphElement>(null)
  const failureRef = useRef<HTMLParagraphElement>(null)

  useEffect(() => {
    if (!notice) return
    window.scrollTo({ top: 0 })
    noticeRef.current?.focus({ preventScroll: true })
  }, [notice])

  useEffect(() => {
    if (!failure) return
    window.scrollTo({ top: 0 })
    failureRef.current?.focus({ preventScroll: true })
  }, [failure])

  const succeed = (message: string) => {
    setFailure(null)
    setNotice({ message })
  }
  const fail = (message: string) => {
    setNotice(null)
    setFailure({ message })
  }

  if (!read.ok && read.status !== 401)
    return (
      <UnreachableNotice
        offline={read.status === null}
        confirmation={notice?.message ?? null}
      />
    )

  if (!read.ok)
    return (
      <IdentifyForm
        message={
          failure?.message ??
          (error ? 'Ce lien n’est plus valable. Demandez un code ici.' : null)
        }
      />
    )

  const { customer, upcoming, history, pendingRequests, packages, booking } =
    read.data

  return (
    <>
      <SiteHeader
        actions={
          <form action={logoutCustomer}>
            <button type="submit" className={headerLinkClass}>
              Se déconnecter
            </button>
          </form>
        }
      />
      <main id={MAIN_CONTENT_ID} className={mainClass}>
        <div className="mx-auto max-w-2xl">
          <h1 className="font-heading text-display">Mes rendez-vous</h1>

          {notice ? (
            <p
              ref={noticeRef}
              tabIndex={-1}
              role="status"
              className="mt-6 flex items-start gap-3 rounded-xl bg-success-soft p-4 text-lg leading-relaxed text-success-strong wrap-anywhere focus:outline-none"
            >
              <Check className="mt-1 size-5 shrink-0" aria-hidden="true" />
              {notice.message}
            </p>
          ) : null}
          {failure ? (
            <ErrorNote ref={failureRef}>{failure.message}</ErrorNote>
          ) : null}

          {/* Une demande sans réponse est la question la plus pressante. */}
          {pendingRequests.length > 0 ? (
            <section className="mt-8" aria-labelledby="pending-title">
              <h2 id="pending-title" className="sr-only">
                Demandes en attente
              </h2>
              <div className="space-y-4">
                {pendingRequests.map(request => (
                  <PendingRequestCard
                    key={request.id}
                    requestId={request.id}
                    serviceLabel={request.serviceLabel}
                    dateLabel={request.dateLabel}
                    priceLabel={request.priceLabel}
                    answerByLabel={request.answerByLabel}
                    onChanged={succeed}
                    onFailed={fail}
                  />
                ))}
              </div>
            </section>
          ) : null}

          <section className="mt-8" aria-labelledby="upcoming-title">
            <h2 id="upcoming-title" className="sr-only">
              À venir
            </h2>
            {upcoming.length > 0 ? (
              <div className="space-y-4">
                {groupByVisit(upcoming).map(services => (
                  <CustomerAppointmentCard
                    // Un soin annulé repart d'une carte neuve : les heures
                    // gardées en mémoire valaient pour l'ancienne durée.
                    key={services.map(service => service.id).join()}
                    services={services}
                    minDate={booking.min}
                    maxDate={booking.max}
                    onChanged={succeed}
                    onFailed={fail}
                  />
                ))}
              </div>
            ) : (
              <p className="text-lg text-muted-foreground">
                Aucun rendez-vous à venir
              </p>
            )}
            <Button
              asChild
              size="lg"
              variant={upcoming.length > 0 ? 'outline' : 'default'}
              className="mt-5"
            >
              <Link href="/reservation">
                {upcoming.length > 0
                  ? 'Prendre un autre rendez-vous'
                  : 'Prendre rendez-vous'}
              </Link>
            </Button>
          </section>

          {packages.length > 0 ? (
            <section className="mt-14" aria-labelledby="packages-title">
              <h2 id="packages-title" className="font-heading text-title">
                {packages.length > 1 ? 'Mes forfaits' : 'Mon forfait'}
              </h2>
              <div className="mt-6 space-y-10">
                {packages.map(item => (
                  <article key={item.id}>
                    <SessionBeads
                      count={item.sessionCount}
                      used={item.sessionCount - item.remainingCredits}
                    />
                    <h3 className="mt-4 text-lg font-medium">
                      {item.name.replace(' — ', ' : ')}
                    </h3>
                    <p className="mt-1">
                      {item.remainingCredits > 0
                        ? `Il vous reste ${item.remainingCredits} séance${item.remainingCredits > 1 ? 's' : ''} sur ${item.sessionCount}`
                        : 'Toutes les séances sont utilisées'}
                    </p>
                    <p className="mt-1 text-muted-foreground">
                      {item.priceLabel}. {item.installmentLabel}.{' '}
                      {item.validityLabel}
                    </p>
                    {item.pendingDecisions > 0 ? (
                      <p className="mt-3 rounded-lg bg-brand-subtle p-4 leading-relaxed">
                        Arzu doit encore décider si une séance annulée vous est
                        rendue.
                      </p>
                    ) : null}
                    {item.canBook ? (
                      <Button
                        asChild
                        variant="outline"
                        size="lg"
                        className="mt-4"
                      >
                        <Link href={item.bookingPath}>Réserver une séance</Link>
                      </Button>
                    ) : null}
                  </article>
                ))}
              </div>
            </section>
          ) : null}

          {history.length > 0 ? (
            <details className="group mt-14 border-t pt-2">
              <summary className="flex min-h-14 cursor-pointer list-none items-center justify-between gap-4 text-lg font-medium [&::-webkit-details-marker]:hidden">
                Rendez-vous passés
                <ChevronDown
                  className="size-5 transition-transform group-open:rotate-180"
                  aria-hidden="true"
                />
              </summary>
              <ul className="divide-y">
                {history.map(({ state, ...appointment }) =>
                  state === 'UPCOMING' ? null : (
                    <CustomerAppointmentHistoryCard
                      key={appointment.id}
                      serviceLabel={appointment.serviceLabel}
                      dateLabel={appointment.dateLabel}
                      state={state}
                      bookingPath={appointment.bookingPath}
                    />
                  ),
                )}
              </ul>
            </details>
          ) : null}

          <details
            className={cn(
              'group border-t pt-2',
              history.length > 0 ? 'mt-2' : 'mt-14',
            )}
          >
            <summary className="flex min-h-14 cursor-pointer list-none items-center justify-between gap-4 text-lg font-medium [&::-webkit-details-marker]:hidden">
              Mes coordonnées
              <ChevronDown
                className="size-5 transition-transform group-open:rotate-180"
                aria-hidden="true"
              />
            </summary>
            <CustomerDetails
              // Les champs repartent des valeurs enregistrées.
              key={`${customer.phone}-${customer.remindersEnabled}`}
              customer={customer}
              onChanged={succeed}
            />
          </details>
        </div>
      </main>
    </>
  )
}

export default CustomerAppointmentsPage
