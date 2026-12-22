import { ChevronDown } from 'lucide-react'
import { useState } from 'react'
import { SearchInput } from '@/components/admin/search-input'
import { ChoiceRow } from '@/components/reservation/wizard-parts'
import { formatDuration, formatPrice } from '@/lib/utils/format'

export interface AdminServiceOption {
  id: string
  name: string
  durationMinutes: number
  priceCents: number
  category: { name: string } | null
}

/** En dessous, tout tient à l'écran : ni recherche ni groupes à ouvrir. */
const SHORT_LIST = 8

const normalizeSearch = (value: string): string =>
  value
    .normalize('NFKD')
    .replace(/\p{Diacritic}/gu, '')
    .toLowerCase()

export const ServicePicker = ({
  services,
  onSelect,
}: Readonly<{
  services: AdminServiceOption[]
  onSelect: (serviceId: string) => void
}>) => {
  const [query, setQuery] = useState('')
  const wanted = normalizeSearch(query.trim())
  const results = services.filter(service =>
    normalizeSearch(`${service.name} ${service.category?.name ?? ''}`).includes(
      wanted,
    ),
  )
  const groups = new Map<string, AdminServiceOption[]>()
  for (const service of results) {
    const category = service.category?.name ?? 'Autres soins'
    groups.set(category, [...(groups.get(category) ?? []), service])
  }
  const short = services.length <= SHORT_LIST

  return (
    <>
      {short ? null : (
        <SearchInput
          value={query}
          onChange={setQuery}
          label="Chercher un soin"
          placeholder="Nom du soin"
        />
      )}
      <div className="mt-4 divide-y border-y" aria-live="polite">
        {[...groups].map(([category, categoryServices]) => (
          <details
            // La recherche ouvre les groupes ; effacée, elle les referme.
            key={`${category}-${Boolean(wanted)}`}
            open={short || Boolean(wanted) || groups.size === 1}
            className="group"
          >
            <summary className="flex min-h-14 cursor-pointer list-none items-center justify-between gap-3 font-heading text-xl [&::-webkit-details-marker]:hidden">
              {category}
              <ChevronDown
                className="size-5 shrink-0 text-muted-foreground transition-transform group-open:rotate-180"
                aria-hidden="true"
              />
            </summary>
            <ul className="divide-y border-t pl-4">
              {categoryServices.map(service => (
                <ChoiceRow
                  key={service.id}
                  title={service.name}
                  aside={
                    <>
                      <span className="block font-medium">
                        {formatPrice(service.priceCents)}
                      </span>
                      <span className="block text-muted-foreground">
                        {formatDuration(service.durationMinutes)}
                      </span>
                    </>
                  }
                  onClick={() => onSelect(service.id)}
                />
              ))}
            </ul>
          </details>
        ))}
        {results.length ? null : (
          <p className="py-5 text-lg">Aucun soin à ce nom</p>
        )}
      </div>
    </>
  )
}
