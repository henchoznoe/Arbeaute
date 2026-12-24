import {
  formatAppointmentDate,
  getCustomerChangeDeadline,
} from '@/lib/reservation/time'
import { cn } from '@/lib/utils/cn'

type CancellationPolicyProps = { className?: string } & (
  | { deadlineLabel: string; cutoffLabel?: undefined; startsAt?: undefined }
  | {
      cutoffLabel: string
      /** Les dates sur le point d'être réservées. */
      startsAt: string[]
      deadlineLabel?: undefined
    }
)

const describeRule = (cutoffLabel: string, startsAt: string[]): string => {
  const deadlines = startsAt.map(value =>
    getCustomerChangeDeadline(new Date(value)),
  )
  // La limite est déjà passée : le dire avant de réserver, pas après.
  if (deadlines.some(deadline => deadline <= new Date()))
    return `${deadlines.length > 1 ? 'Une de ces dates est proche' : 'Cette date est proche'} : vous aurez 30 minutes après la confirmation pour déplacer ou annuler en ligne.`
  return deadlines.length === 1
    ? `Vous pouvez déplacer ou annuler jusqu’au ${formatAppointmentDate(deadlines[0])}.`
    : `Vous pouvez déplacer ou annuler jusqu’à ${cutoffLabel} avant chaque date, sans compter le week-end.`
}

/** La règle en une ligne calme : elle rassure, elle ne menace pas. */
export const CancellationPolicy = ({
  deadlineLabel,
  className,
  cutoffLabel,
  startsAt,
}: Readonly<CancellationPolicyProps>) => (
  <p className={cn('leading-relaxed text-muted-foreground', className)}>
    {deadlineLabel
      ? `Possible jusqu’au ${deadlineLabel}.`
      : describeRule(cutoffLabel ?? '', startsAt ?? [])}{' '}
    Après, la séance est due à 100 %.
  </p>
)
