import { formatDuration, formatPrice } from '@/lib/utils/format'

/**
 * Libellé complet d'une prestation, groupe compris.
 *
 * Plusieurs groupes contiennent une prestation du même nom (« Visage » existe
 * en Laser Erbium, Endosphères et Épilation laser) : sans le groupe, les
 * listes déroulantes et les agendas deviennent ambigus.
 */
export const formatServiceLabel = (
  serviceName: string,
  categoryName?: string | null,
): string => (categoryName ? `${categoryName} — ${serviceName}` : serviceName)

/** La précision de prix des soins facturés à la minute. */
export const PER_MINUTE = '/ min'

/**
 * Ce que la vitrine écrit d'un soin. Une prestation facturée à la minute
 * s'appelle « Tarif » et dure « 1 min » en base : elle prend le nom de son
 * groupe, et sa durée, qui dépend de la zone, n'est pas annoncée.
 */
export const describeService = (
  service: Readonly<{
    name: string
    durationMinutes: number
    priceCents: number
    priceNote: string | null
  }>,
  categoryName: string,
): {
  name: string
  duration: string | null
  price: string
  note: string | null
} =>
  service.priceNote === PER_MINUTE
    ? {
        name: categoryName,
        duration: null,
        price: `${formatPrice(service.priceCents)} la minute`,
        note: null,
      }
    : {
        name: service.name,
        duration: formatDuration(service.durationMinutes),
        price: formatPrice(service.priceCents),
        note: service.priceNote,
      }
