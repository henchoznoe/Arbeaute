import { cn } from '@/lib/utils/cn'

type CancellationPolicyProps = { className?: string } & (
  | { deadlineLabel: string; cutoffLabel?: undefined }
  | { cutoffLabel: string; deadlineLabel?: undefined }
)

/** La règle en une ligne calme : elle rassure, elle ne menace pas. */
export const CancellationPolicy = ({
  deadlineLabel,
  className,
  cutoffLabel,
}: Readonly<CancellationPolicyProps>) => (
  <p className={cn('leading-relaxed text-muted-foreground', className)}>
    {deadlineLabel ? (
      <>Possible jusqu’au {deadlineLabel}.</>
    ) : (
      <>
        Vous pouvez déplacer ou annuler jusqu’à {cutoffLabel} avant le
        rendez-vous.
      </>
    )}{' '}
    Après, la séance est due à 100 %.
  </p>
)
