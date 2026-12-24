import { Link } from '@/components/ui/link'
import type { DashboardMetrics as DashboardMetricsValues } from '@/lib/admin/dashboard-metrics'
import { formatCount, formatDuration, formatPrice } from '@/lib/utils/format'

/** La semaine en quatre chiffres, sous l'agenda : à lire en passant. */
export const DashboardMetrics = ({
  metrics,
}: Readonly<{ metrics: DashboardMetricsValues }>) => {
  const figures = [
    {
      label: 'Rendez-vous',
      value: formatCount(metrics.appointmentCount),
    },
    {
      label: 'Montant attendu',
      value: formatPrice(metrics.plannedRevenueCents),
      help: 'Au prix de chaque rendez-vous, sans les absences',
    },
    {
      label: 'Temps de soin',
      value: formatDuration(metrics.bookedMinutes),
      help:
        metrics.occupancyRate === null
          ? undefined
          : `${metrics.occupancyRate} % de vos heures d’ouverture`,
    },
    {
      label: 'Absences notées',
      value: formatCount(metrics.noShowCount),
    },
  ]

  return (
    <section
      aria-labelledby="dashboard-metrics-title"
      className="mt-10 border-t pt-7"
    >
      <h2 id="dashboard-metrics-title" className="font-heading text-2xl">
        La semaine en chiffres
      </h2>
      <dl className="mt-5 grid grid-cols-2 gap-x-6 gap-y-7 lg:grid-cols-4">
        {figures.map(figure => (
          <div key={figure.label} className="flex flex-col-reverse justify-end">
            {figure.help ? (
              <dd className="mt-1 text-sm leading-snug text-muted-foreground">
                {figure.help}
              </dd>
            ) : null}
            <dd className="mt-1 text-2xl font-medium tabular-nums">
              {figure.value}
            </dd>
            <dt className="text-muted-foreground">{figure.label}</dt>
          </div>
        ))}
      </dl>
      <Link
        href="/admin/bilan"
        className="mt-5 inline-flex min-h-11 items-center font-medium text-primary underline decoration-primary/35 underline-offset-5 hover:decoration-primary"
      >
        Voir le bilan du mois et de l’année
      </Link>
    </section>
  )
}
