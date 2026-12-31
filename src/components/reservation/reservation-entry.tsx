import { useState, useTransition } from 'react'
import { useLocation, useSearchParams } from 'react-router'
import { Button } from '@/components/ui/button'
import { Link } from '@/components/ui/link'
import type { BookingPath } from '@/lib/analytics/events'
import type { PublicPackage } from '@/lib/catalog/types'
import type { BookableCustomerPackage } from '@/lib/packages/customer-packages'
import { readStepEntry } from '@/lib/reservation/step-history'
import type { CustomerAccount } from './customer-fields'
import { CustomerPackageReservationWizard } from './customer-package-reservation-wizard'
import { PackageReservationWizard } from './package-reservation-wizard'
import {
  ReservationWizard,
  type ReservationWizardProps,
} from './reservation-wizard'
import { ErrorNote, StepHeading } from './wizard-parts'

const linkClass =
  'inline-flex min-h-11 items-center font-medium underline decoration-foreground/30 underline-offset-6 hover:decoration-foreground'

/** `offline` : réseau coupé ; `down` : l'API ne répond pas comme prévu. */
export type CustomerAccess = 'open' | 'signed-out' | 'offline' | 'down'

const PackagesUnreachable = ({
  offline,
  onRetry,
}: Readonly<{ offline: boolean; onRetry: () => Promise<void> }>) => {
  const [retrying, startRetry] = useTransition()
  return (
    <section className="mx-auto max-w-2xl">
      <StepHeading>Réserver une séance de mon forfait</StepHeading>
      <ErrorNote>
        {offline
          ? 'Pas de connexion internet. Vérifiez-la, puis réessayez.'
          : 'Votre forfait ne s’affiche pas pour le moment. Réessayez dans un instant.'}
      </ErrorNote>
      <Button
        type="button"
        size="lg"
        aria-disabled={retrying}
        onClick={() => {
          if (!retrying) startRetry(onRetry)
        }}
      >
        {retrying ? 'Un instant…' : 'Réessayer'}
      </Button>
    </section>
  )
}

/** Sans ce rappel, on paierait le soin au lieu d'utiliser une séance. */
const ActivePackageNotice = () => (
  <div className="ph-no-capture mb-8 rounded-xl bg-brand-soft p-5 sm:flex sm:items-center sm:justify-between sm:gap-8">
    <p className="text-lg leading-snug">
      Il vous reste des séances de forfait à utiliser
    </p>
    <Button asChild className="mt-4 shrink-0 sm:mt-0">
      <Link href="/reservation?type=mon-forfait">Réserver une séance</Link>
    </Button>
  </div>
)

/** « Utiliser un forfait » l'emporte sur l'achat, comme à l'affichage. */
const pathOf = (params: URLSearchParams): BookingPath =>
  params.has('utiliserForfait') || params.get('type') === 'mon-forfait'
    ? 'mon-forfait'
    : params.has('forfait') || params.get('type') === 'forfait'
      ? 'forfait'
      : 'soin'

/**
 * L'adresse par laquelle on est arrivé. Le parcours change la sienne à mesure
 * des choix : la relire à chaque retour en arrière le recommencerait.
 */
const useArrivalParams = (): URLSearchParams => {
  const params = useSearchParams()[0]
  const entry = readStepEntry(useLocation().state)
  const [arrival, setArrival] = useState(params)
  if (params === arrival || entry?.parcours === pathOf(arrival)) return arrival
  setArrival(params)
  return params
}

export const ReservationEntry = ({
  services,
  categories,
  packages,
  customerPackages,
  account,
  customerAccess,
  onRetryPackages,
  minDate,
  maxDate,
  customerChangeCutoffLabel,
}: Readonly<
  Omit<
    ReservationWizardProps,
    'packageLinks' | 'notice' | 'requestedSlug' | 'onDeclineAccount'
  > & {
    packages: PublicPackage[]
    customerPackages: BookableCustomerPackage[]
    account: CustomerAccount | null
    customerAccess: CustomerAccess
    onRetryPackages: () => Promise<void>
  }
>) => {
  const params = useArrivalParams()
  const [declined, setDeclined] = useState(false)
  const bookingAccount = declined ? null : account
  const declineAccount = () => setDeclined(true)
  const requestedPackage = params.get('forfait')
  const parcours = pathOf(params)
  const requestedCustomerPackage = params.get('utiliserForfait')

  if (parcours === 'soin')
    return (
      <ReservationWizard
        key={params.get('service')}
        requestedSlug={params.get('service')}
        account={bookingAccount}
        onDeclineAccount={declineAccount}
        services={services}
        categories={categories}
        minDate={minDate}
        maxDate={maxDate}
        customerChangeCutoffLabel={customerChangeCutoffLabel}
        notice={
          customerPackages.length > 0 ? <ActivePackageNotice /> : undefined
        }
        packageLinks={
          <div className="mt-8 flex flex-wrap gap-x-8 border-t pt-4">
            <Link href="/reservation?type=mon-forfait" className={linkClass}>
              J’ai déjà un forfait
            </Link>
            {packages.length > 0 ? (
              <Link href="/reservation?type=forfait" className={linkClass}>
                Acheter un forfait
              </Link>
            ) : null}
          </div>
        }
      />
    )

  return (
    <>
      {parcours === 'mon-forfait' &&
      (customerAccess === 'offline' || customerAccess === 'down') ? (
        <PackagesUnreachable
          offline={customerAccess === 'offline'}
          onRetry={onRetryPackages}
        />
      ) : parcours === 'mon-forfait' ? (
        <div className="ph-no-capture">
          <CustomerPackageReservationWizard
            key={`${requestedCustomerPackage ?? ''}:${params.get('serviceId') ?? ''}:${params.get('startsAt') ?? ''}`}
            packages={customerPackages}
            requestedId={requestedCustomerPackage}
            requestedServiceId={params.get('serviceId')}
            requestedStartsAt={params.get('startsAt')}
            authenticated={customerAccess === 'open'}
            minDate={minDate}
            maxDate={maxDate}
            customerChangeCutoffLabel={customerChangeCutoffLabel}
          />
        </div>
      ) : (
        <PackageReservationWizard
          packages={packages}
          requestedSlug={requestedPackage}
          account={bookingAccount}
          onDeclineAccount={declineAccount}
          minDate={minDate}
          maxDate={maxDate}
          customerChangeCutoffLabel={customerChangeCutoffLabel}
        />
      )}
      <p className="mx-auto mt-10 max-w-2xl">
        <Link href="/reservation" className={linkClass}>
          Réserver un soin sans forfait
        </Link>
      </p>
    </>
  )
}
