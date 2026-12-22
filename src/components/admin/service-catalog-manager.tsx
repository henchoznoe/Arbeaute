import { ChevronDown } from 'lucide-react'
import { useState } from 'react'
import { LinkRow } from '@/components/admin/admin-page'
import { OrderButtons } from '@/components/admin/order-buttons'
import { SearchInput } from '@/components/admin/search-input'
import { ServiceCategoryPanel } from '@/components/admin/service-category-panel'
import { Button } from '@/components/ui/button'
import { EmptyState } from '@/components/ui/empty-state'
import { StatusBadge } from '@/components/ui/status-badge'
import { SubmitButton } from '@/components/ui/submit-button'
import {
  moveCategory,
  moveService,
  toggleCategory,
} from '@/lib/actions/catalog'
import { useRefresh } from '@/lib/api/refresh'
import { formatDuration, formatPrice } from '@/lib/utils/format'

interface CatalogService {
  id: string
  name: string
  durationMinutes: number
  priceCents: number
  isVisible: boolean
  isBookable: boolean
  isArchived: boolean
}

export interface CatalogCategory {
  id: string
  name: string
  description: string | null
  color: string
  isActive: boolean
  services: CatalogService[]
}

const normalizeSearch = (value: string): string =>
  value
    .normalize('NFKD')
    .replace(/\p{Diacritic}/gu, '')
    .toLowerCase()

/** Ce qui sort de l'ordinaire : un soin visible et réservable ne porte rien. */
const serviceNotice = (service: CatalogService): string | null =>
  service.isArchived
    ? 'Mis de côté'
    : !service.isVisible
      ? 'Caché du site'
      : service.isBookable
        ? null
        : 'Sans réservation en ligne'

export const ServiceCatalogManager = ({
  categories,
}: Readonly<{ categories: CatalogCategory[] }>) => {
  const router = useRefresh()
  // Chaque geste relit le catalogue : l'ordre affiché est celui de la base.
  const run = async (action: Promise<unknown>) => {
    await action
    router.refresh()
  }
  const [query, setQuery] = useState('')
  const [ordering, setOrdering] = useState(false)
  const wanted = normalizeSearch(query.trim())
  const shown = categories.flatMap(category => {
    if (!wanted || normalizeSearch(category.name).includes(wanted))
      return [category]
    const services = category.services.filter(service =>
      normalizeSearch(service.name).includes(wanted),
    )
    return services.length ? [{ ...category, services }] : []
  })

  return (
    <>
      <div className="mt-6">
        <SearchInput
          value={query}
          onChange={setQuery}
          label="Chercher une prestation"
          placeholder="Nom de la prestation"
        />
      </div>

      {shown.length ? (
        <div className="mt-5 divide-y border-y">
          {shown.map(category => {
            const position = categories.findIndex(
              item => item.id === category.id,
            )
            const original = categories[position].services
            return (
              <details
                key={`${category.id}-${Boolean(wanted)}`}
                open={Boolean(wanted) || undefined}
                className="group"
              >
                <summary className="flex min-h-16 cursor-pointer list-none items-center gap-3 py-2 [&::-webkit-details-marker]:hidden">
                  <span className="min-w-0 flex-1 font-heading text-2xl">
                    {category.name}
                  </span>
                  {category.isActive ? null : (
                    <StatusBadge>Caché du site</StatusBadge>
                  )}
                  <ChevronDown
                    className="size-5 shrink-0 text-muted-foreground transition-transform group-open:rotate-180"
                    aria-hidden="true"
                  />
                </summary>

                <ul className="divide-y border-t">
                  {category.services.map(service => {
                    const notice = serviceNotice(service)
                    const index = original.findIndex(
                      item => item.id === service.id,
                    )
                    return (
                      <li key={service.id} className="flex items-center gap-2">
                        <div className="min-w-0 flex-1">
                          <LinkRow
                            href={`/admin/services/${service.id}`}
                            title={service.name}
                            detail={`${formatPrice(service.priceCents)}, ${formatDuration(service.durationMinutes)}`}
                            aside={
                              notice ? (
                                <StatusBadge>{notice}</StatusBadge>
                              ) : null
                            }
                          />
                        </div>
                        {ordering ? (
                          <OrderButtons
                            name={service.name}
                            first={index === 0}
                            last={index === original.length - 1}
                            onMove={direction =>
                              run(moveService(service.id, direction))
                            }
                          />
                        ) : null}
                      </li>
                    )
                  })}
                </ul>
                <div className="flex flex-wrap items-center gap-2 border-t py-4">
                  <ServiceCategoryPanel category={category} />
                  <form action={() => run(toggleCategory(category.id))}>
                    <SubmitButton variant="outline" pendingLabel="Un instant…">
                      {category.isActive
                        ? 'Cacher le groupe du site'
                        : 'Remettre le groupe sur le site'}
                    </SubmitButton>
                  </form>
                  {ordering ? (
                    <OrderButtons
                      name={`le groupe ${category.name}`}
                      first={position === 0}
                      last={position === categories.length - 1}
                      onMove={direction =>
                        run(moveCategory(category.id, direction))
                      }
                    />
                  ) : null}
                </div>
              </details>
            )
          })}
        </div>
      ) : (
        <EmptyState title="Aucune prestation à ce nom" className="mt-5" />
      )}

      <div className="mt-6 flex flex-wrap gap-2">
        <ServiceCategoryPanel />
        <Button
          type="button"
          variant={ordering ? 'default' : 'outline'}
          aria-pressed={ordering}
          onClick={() => setOrdering(value => !value)}
        >
          {ordering ? 'L’ordre est bon' : 'Changer l’ordre'}
        </Button>
      </div>
    </>
  )
}
