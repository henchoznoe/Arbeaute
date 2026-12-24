import { Plus } from 'lucide-react'
import { CheckRow } from '@/components/admin/admin-page'
import { PriceField } from '@/components/admin/appointment-price'
import type { AdminServiceOption } from '@/components/admin/service-picker'
import { ReviewList, ReviewRow } from '@/components/reservation/wizard-parts'
import { REALDEALS_NAME } from '@/lib/reservation/realdeals'
import { formatServiceLabel } from '@/lib/reservation/service-label'
import {
  formatDuration,
  formatPrice,
  parsePriceCents,
} from '@/lib/utils/format'

/** Les limites de l'API : `Visit::MAX_SERVICES`. */
export const MAX_SERVICES = 3

/** Un soin de la visite, tel qu'il sera enregistré. */
export interface ServiceChoice {
  service: AdminServiceOption
  hasRealdeals: boolean
  /** Le prix saisi ; `null` garde celui du catalogue. */
  price: string | null
}

export const hasInvalidPrice = (choice: ServiceChoice): boolean =>
  choice.price !== null &&
  !choice.hasRealdeals &&
  parsePriceCents(choice.price) === null

export const toServiceInput = ({
  service,
  hasRealdeals,
  price,
}: ServiceChoice) => ({
  serviceId: service.id,
  hasRealdeals,
  priceCents:
    price === null || hasRealdeals
      ? undefined
      : (parsePriceCents(price) ?? undefined),
})

export const totalMinutes = (choices: ServiceChoice[]): number =>
  choices.reduce((sum, { service }) => sum + service.durationMinutes, 0)

/** Un soin à relire : sa durée, son prix, et le bon Realdeals s'il y en a un. */
export const ServiceLine = ({
  choice,
  label,
  packageName,
  onEdit,
  onRemove,
  onChange,
}: Readonly<{
  choice: ServiceChoice
  label: string
  /** Séance d'un forfait : ni prix à elle, ni bon. */
  packageName?: string
  onEdit: () => void
  onRemove?: () => void
  onChange: (choice: ServiceChoice) => void
}>) => {
  const { service, hasRealdeals, price } = choice
  return (
    <div className="mt-6">
      <ReviewList>
        <ReviewRow label={label} onEdit={onEdit}>
          <span className="font-medium">
            {formatServiceLabel(service.name, service.category?.name)}
          </span>
          <span className="block text-base text-muted-foreground">
            {[
              formatDuration(service.durationMinutes),
              packageName
                ? `compris dans ${packageName}`
                : hasRealdeals && REALDEALS_NAME,
            ]
              .filter(Boolean)
              .join(', ')}
          </span>
        </ReviewRow>
        {packageName || hasRealdeals || price !== null ? null : (
          <ReviewRow
            label="Prix"
            onEdit={() =>
              onChange({ ...choice, price: String(service.priceCents / 100) })
            }
          >
            <span className="font-medium">
              {formatPrice(service.priceCents)}
            </span>
          </ReviewRow>
        )}
      </ReviewList>
      {packageName ? null : (
        <>
          {price !== null && !hasRealdeals ? (
            <div className="mt-4">
              <PriceField
                id={`price-${service.id}`}
                value={price}
                onChange={value => onChange({ ...choice, price: value })}
                help="Seulement pour cette personne. Mettez 0 pour l’offrir."
              />
            </div>
          ) : null}
          <CheckRow
            label="Payé avec un bon Realdeals"
            checked={hasRealdeals}
            onChange={event =>
              onChange({ ...choice, hasRealdeals: event.target.checked })
            }
          />
        </>
      )}
      {onRemove ? (
        <button
          type="button"
          onClick={onRemove}
          className="inline-flex min-h-11 items-center font-medium text-destructive underline underline-offset-5"
        >
          Retirer ce soin
        </button>
      ) : null}
    </div>
  )
}

export const AddServiceButton = ({
  onClick,
}: Readonly<{ onClick: () => void }>) => (
  <button
    type="button"
    onClick={onClick}
    className="inline-flex min-h-12 items-center gap-2 font-medium text-primary underline decoration-primary/35 underline-offset-5 hover:decoration-primary"
  >
    <Plus className="size-5" aria-hidden="true" /> Ajouter un autre soin
  </button>
)
