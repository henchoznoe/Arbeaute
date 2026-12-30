import { Plus } from 'lucide-react'
import type { ReactNode } from 'react'
import type { ReservationService } from '@/components/reservation/reservation-wizard'
import { Button } from '@/components/ui/button'
import {
  acceptsRealdealsOn,
  formatVisitPrice,
  REALDEALS_INSTRUCTION,
} from '@/lib/reservation/realdeals'
import { formatServiceLabel } from '@/lib/reservation/service-label'
import { formatSlotTime } from '@/lib/reservation/time'
import type { VisitDraft } from '@/lib/reservation/visits'
import { formatDuration, formatPrice } from '@/lib/utils/format'

/** Un soin de la date en cours, avec son bon tel qu'il vaut aujourd'hui. */
export interface ChosenService {
  service: ReservationService
  hasRealdeals: boolean
}

export const chosenServices = (
  visit: VisitDraft,
  services: ReservationService[],
  minDate: string,
): ChosenService[] =>
  visit.services.flatMap(choice => {
    const service = services.find(({ id }) => id === choice.serviceId)
    if (!service) return []
    const accepted = acceptsRealdealsOn(service.realdealsValidUntil, minDate)
    return [{ service, hasRealdeals: accepted && choice.hasRealdeals }]
  })

/** À imprimer et apporter : mieux vaut le savoir avant de choisir l'heure. */
const ConsentFormLink = ({ url }: Readonly<{ url: string | null }>) =>
  url ? (
    <a
      href={url}
      target="_blank"
      rel="noopener noreferrer"
      className="mb-3 inline-flex min-h-11 items-center underline underline-offset-4"
    >
      Formulaire à apporter signé (PDF)
    </a>
  ) : null

export const visitPrice = (chosen: ChosenService[]): string =>
  formatVisitPrice(
    chosen.map(({ service, hasRealdeals }) => ({
      priceCents: service.priceCents,
      hasRealdeals: hasRealdeals || service.realdealsOnly,
    })),
  )

const labelOf = ({ service }: ChosenService): string =>
  formatServiceLabel(service.name, service.categoryName)

const describeChosen = ({ service, hasRealdeals }: ChosenService): string =>
  `${formatDuration(service.durationMinutes)}, ${
    hasRealdeals || service.realdealsOnly
      ? REALDEALS_INSTRUCTION
      : formatPrice(service.priceCents)
  }`

/** Le lien au bout d'une ligne ; `label` la nomme quand le texte ne suffit pas. */
export const RowAction = ({
  label,
  onClick,
  children,
}: Readonly<{
  label?: string
  onClick: () => void
  children: ReactNode
}>) => (
  <button
    type="button"
    onClick={onClick}
    aria-label={label}
    className="-my-1 inline-flex min-h-11 shrink-0 items-center font-medium text-primary underline decoration-primary/35 underline-offset-5 hover:decoration-primary"
  >
    {children}
  </button>
)

/** Un soin, ce qu'il dure et coûte, et de quoi le changer ou le retirer. */
const ServiceRow = ({
  item,
  children,
}: Readonly<{ item: ChosenService; children: ReactNode }>) => (
  <div className="flex items-start justify-between gap-4 py-4">
    <div className="min-w-0">
      <p className="text-lg leading-snug font-medium wrap-anywhere">
        {labelOf(item)}
      </p>
      <p className="mt-0.5 text-muted-foreground">{describeChosen(item)}</p>
    </div>
    {children}
  </div>
)

const RealdealsCheckbox = ({
  serviceLabel,
  checked,
  onChange,
}: Readonly<{
  /** Nommé dès qu'il y a plusieurs cases. */
  serviceLabel?: string
  checked: boolean
  onChange: (checked: boolean) => void
}>) => (
  <label className="mb-5 flex min-h-12 cursor-pointer items-center gap-3 rounded-lg bg-brand-subtle px-4 font-medium">
    <input
      name="hasRealdeals"
      type="checkbox"
      className="size-6 accent-primary"
      checked={checked}
      onChange={event => onChange(event.target.checked)}
    />
    <span>
      J’ai un bon Realdeals
      {serviceLabel ? (
        <span className="sr-only"> pour {serviceLabel}</span>
      ) : null}
    </span>
  </label>
)

/** Les soins de la date en cours, au-dessus de son calendrier. */
export const VisitServices = ({
  chosen,
  minDate,
  durationMinutes,
  onAdd,
  onChange,
  onRemove,
  onRealdealsChange,
}: Readonly<{
  chosen: ChosenService[]
  minDate: string
  /** Du début à la fin, tel que le serveur l'a calculé ; absent avant sa réponse. */
  durationMinutes?: number
  /** Absent quand rien ne peut s'ajouter. */
  onAdd?: () => void
  /** Changer le soin, quand il est seul ; absent, le titre le nomme déjà. */
  onChange?: () => void
  onRemove: (serviceId: string) => void
  onRealdealsChange: (serviceId: string, checked: boolean) => void
}>) => {
  const several = chosen.length > 1
  const rows = chosen.map(item => {
    const { service, hasRealdeals } = item
    const label = labelOf(item)
    const checkbox = acceptsRealdealsOn(
      service.realdealsValidUntil,
      minDate,
    ) ? (
      <RealdealsCheckbox
        serviceLabel={several ? label : undefined}
        checked={hasRealdeals}
        onChange={checked => onRealdealsChange(service.id, checked)}
      />
    ) : null
    if (!several)
      return (
        <div key={service.id}>
          {onChange ? (
            <ServiceRow item={item}>
              <RowAction label={`Changer : ${label}`} onClick={onChange}>
                Changer
              </RowAction>
            </ServiceRow>
          ) : null}
          <ConsentFormLink url={service.consentFormUrl} />
          {checkbox}
        </div>
      )
    return (
      <li key={service.id}>
        <ServiceRow item={item}>
          <RowAction
            label={`Retirer : ${label}`}
            onClick={() => onRemove(service.id)}
          >
            Retirer
          </RowAction>
        </ServiceRow>
        <ConsentFormLink url={service.consentFormUrl} />
        {checkbox}
      </li>
    )
  })
  const total = [
    durationMinutes && `${formatDuration(durationMinutes)} en tout`,
    visitPrice(chosen),
  ]
    .filter(Boolean)
    .join(', ')

  return (
    <div className="mb-6">
      {several ? (
        <>
          <ul className="divide-y border-y">{rows}</ul>
          <p className="mt-4 text-lg font-medium">{total}</p>
        </>
      ) : (
        rows
      )}
      {onAdd ? (
        <Button
          type="button"
          variant="outline"
          onClick={onAdd}
          className={several ? 'mt-4' : undefined}
        >
          <Plus aria-hidden="true" />
          Ajouter un autre soin
        </Button>
      ) : null}
    </div>
  )
}

/** À la relecture : chaque soin avec son heure. */
export const VisitServicesReview = ({
  chosen,
  starts,
}: Readonly<{ chosen: ChosenService[]; starts: Date[] }>) => (
  <ul className="space-y-3">
    {chosen.map((item, index) => {
      const start = starts[index]
      return (
        <li key={item.service.id}>
          {start ? `${formatSlotTime(start)} ` : null}
          {labelOf(item)}
          <span className="block text-base text-muted-foreground">
            {describeChosen(item)}
          </span>
        </li>
      )
    })}
  </ul>
)

/** Un des soins est compris dans un forfait : le retirer, ou aller l'utiliser. */
export const PackageServiceNote = ({
  children,
  redirectPath,
  onRemove,
}: Readonly<{
  children: ReactNode
  redirectPath: string
  onRemove: () => void
}>) => (
  <div
    role="alert"
    className="ph-no-capture my-5 rounded-lg bg-brand-subtle p-4"
  >
    <p>{children}</p>
    <div className="mt-3 flex flex-wrap items-center gap-x-6 gap-y-2">
      <Button type="button" variant="outline" onClick={onRemove}>
        Retirer ce soin
      </Button>
      {/* Page rechargée : la session vient de s'ouvrir, et le forfait se lit
          avec elle. */}
      <a
        href={redirectPath}
        className="inline-flex min-h-11 items-center font-medium underline underline-offset-4"
      >
        Réserver avec mon forfait
      </a>
    </div>
  </div>
)
