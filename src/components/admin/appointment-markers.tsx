import {
  FilePen,
  type LucideIcon,
  MessageSquare,
  ShieldAlert,
  Star,
  StickyNote,
  UserX,
} from 'lucide-react'
import { StatusBadge } from '@/components/ui/status-badge'
import type { AdminTimelineDay } from '@/lib/admin/agenda-timeline'
import {
  type AppointmentMarkers,
  describeMarkers,
  type MarkerKey,
} from '@/lib/admin/markers'
import { cn } from '@/lib/utils/cn'

const icons: Record<MarkerKey, LucideIcon> = {
  allergies: ShieldAlert,
  consentForm: FilePen,
  firstVisit: Star,
  absences: UserX,
  comment: MessageSquare,
  notes: StickyNote,
}

/** En toutes lettres, là où il y a la place : la journée et la fiche. */
export const MarkerBadges = ({
  markers,
  className,
  tinted = false,
}: Readonly<{
  markers: AppointmentMarkers
  className?: string
  /** Posées sur l'aplat rose d'un rendez-vous. */
  tinted?: boolean
}>) => {
  const shown = describeMarkers(markers)
  if (!shown.length) return null
  return (
    <span className={cn('flex flex-wrap gap-1.5', className)}>
      {shown.map(({ key, label }) => {
        const Icon = icons[key]
        return (
          <StatusBadge
            key={key}
            variant={key === 'allergies' ? 'danger' : 'neutral'}
            className={cn('gap-1.5', tinted && 'bg-background')}
          >
            <Icon className="size-3.5" aria-hidden="true" />
            {label}
          </StatusBadge>
        )
      })}
    </span>
  )
}

/** En dessins dans la semaine, trop étroite ; le lien du rendez-vous les énonce. */
export const MarkerIcons = ({
  markers,
}: Readonly<{ markers: AppointmentMarkers }>) => (
  <span aria-hidden="true" className="flex shrink-0 gap-0.5">
    {describeMarkers(markers).map(({ key }) => {
      const Icon = icons[key]
      return (
        <Icon
          key={key}
          className={cn(
            'size-3.5 shrink-0',
            key === 'allergies' && 'text-destructive',
          )}
        />
      )
    })}
  </span>
)

const legend: Record<MarkerKey, string> = {
  allergies: 'Allergies',
  consentForm: 'Formulaire à signer',
  firstVisit: '1er rendez-vous',
  absences: 'Déjà absent',
  comment: 'Remarque laissée en réservant',
  notes: 'Note sur la fiche',
}

/** Le sens des dessins de la semaine, seulement ceux qu'elle contient. */
export const MarkerLegend = ({
  days,
}: Readonly<{ days: AdminTimelineDay[] }>) => {
  const present = new Set(
    days
      .flatMap(day => day.appointments)
      .flatMap(appointment => describeMarkers(appointment.markers))
      .map(({ key }) => key),
  )
  if (!present.size) return null
  return (
    <ul className="mt-3 flex flex-wrap gap-x-5 gap-y-1.5 text-sm text-muted-foreground">
      {(Object.keys(legend) as MarkerKey[])
        .filter(key => present.has(key))
        .map(key => {
          const Icon = icons[key]
          return (
            <li key={key} className="inline-flex items-center gap-1.5">
              <Icon
                aria-hidden="true"
                className={cn(
                  'size-4',
                  key === 'allergies' && 'text-destructive',
                )}
              />
              {legend[key]}
            </li>
          )
        })}
    </ul>
  )
}
