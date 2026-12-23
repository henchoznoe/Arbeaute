import type { ReservationService } from '@/components/reservation/reservation-wizard'
import {
  chosenServices,
  RowAction,
  VisitServicesReview,
  visitPrice,
} from '@/components/reservation/visit-services'
import { formatServiceLabel } from '@/lib/reservation/service-label'
import { formatAppointmentDate } from '@/lib/reservation/time'
import { serviceStarts, type VisitDraft } from '@/lib/reservation/visits'
import { capitalizeFirst } from '@/lib/utils/format'

/**
 * Les dates déjà choisies, dans l'ordre. Au-dessus du calendrier, un rappel ; à
 * la relecture, quand `onEdit` est donné, tout ce qui sera réservé.
 */
export const ChosenVisits = ({
  visits,
  services,
  minDate,
  onEdit,
  onRemove,
}: Readonly<{
  /** Triées par heure. */
  visits: VisitDraft[]
  services: ReservationService[]
  minDate: string
  onEdit?: (visit: VisitDraft) => void
  onRemove: (visit: VisitDraft) => void
}>) => (
  <>
    <ul className="divide-y border-y">
      {visits.map(visit => {
        const chosen = chosenServices(visit, services, minDate)
        const several = chosen.length > 1
        const moment = capitalizeFirst(
          formatAppointmentDate(new Date(visit.startsAt)),
        )
        return (
          <li key={visit.startsAt} className="py-4">
            <div className="flex flex-wrap items-start justify-between gap-x-4">
              <p className="min-w-48 flex-1 text-lg leading-snug font-medium">
                {moment}
              </p>
              <div className="flex shrink-0 gap-x-4">
                {onEdit ? (
                  <RowAction
                    label={`Modifier : ${moment}`}
                    onClick={() => onEdit(visit)}
                  >
                    Modifier
                  </RowAction>
                ) : null}
                <RowAction
                  label={`Retirer : ${moment}`}
                  onClick={() => onRemove(visit)}
                >
                  Retirer
                </RowAction>
              </div>
            </div>
            {onEdit ? (
              <div className="mt-2">
                <VisitServicesReview
                  chosen={chosen}
                  starts={several ? serviceStarts(visit) : []}
                />
                {several ? (
                  <p className="mt-3">{capitalizeFirst(visitPrice(chosen))}</p>
                ) : null}
              </div>
            ) : (
              <p className="mt-0.5 text-muted-foreground wrap-anywhere">
                {chosen
                  .map(({ service }) =>
                    formatServiceLabel(service.name, service.categoryName),
                  )
                  .join(', ')}
              </p>
            )}
          </li>
        )
      })}
    </ul>
    <p className="mt-4">Rien n’est réservé avant la confirmation.</p>
  </>
)
