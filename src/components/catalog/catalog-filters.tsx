import { Search, X } from 'lucide-react'
import { useEffect } from 'react'
import { Button } from '@/components/ui/button'
import { track } from '@/lib/analytics'
import type { AnalyticsEvents } from '@/lib/analytics/events'

/**
 * Le champ de recherche du catalogue, partagé par la vitrine et la première
 * étape de la réservation pour qu'il n'en existe pas deux variantes.
 */
export const CatalogSearch = ({
  id,
  query,
  onQueryChange,
}: Readonly<{
  id: string
  query: string
  onQueryChange: (query: string) => void
}>) => (
  <div className="relative max-w-md">
    <label htmlFor={id} className="sr-only">
      Chercher un soin
    </label>
    <Search
      aria-hidden="true"
      className="pointer-events-none absolute top-1/2 left-3.5 size-4.5 -translate-y-1/2 text-muted-foreground"
    />
    <input
      id={id}
      type="search"
      value={query}
      onChange={event => onQueryChange(event.target.value)}
      placeholder="Chercher un soin"
      className="h-12 w-full rounded-lg border border-input bg-card pr-12 pl-10 text-base outline-none transition-colors placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/30"
    />
    {query ? (
      <Button
        type="button"
        variant="ghost"
        size="icon"
        onClick={() => onQueryChange('')}
        aria-label="Effacer la recherche"
        className="absolute top-1/2 right-0.5 -translate-y-1/2 text-muted-foreground"
      >
        <X className="size-4" />
      </Button>
    ) : null}
  </div>
)

/** Ce que voit une recherche sans résultat : la sortie, et rien d'autre. */
export const CatalogEmptyState = ({
  page,
  onReset,
}: Readonly<{
  page: AnalyticsEvents['recherche_sans_resultat']['page']
  onReset: () => void
}>) => {
  // Un mot en cours de frappe ne donne souvent rien : une seconde pour en juger.
  useEffect(() => {
    const timer = setTimeout(
      () => track('recherche_sans_resultat', { page }),
      1000,
    )
    return () => clearTimeout(timer)
  }, [page])

  return (
    <div className="py-10">
      <p className="font-heading text-2xl">Aucun soin ne porte ce nom</p>
      <p className="mt-2 text-muted-foreground">
        Essayez un autre mot, ou reprenez la liste complète.
      </p>
      <Button
        type="button"
        variant="outline"
        onClick={onReset}
        className="mt-5"
      >
        Voir tous les soins
      </Button>
    </div>
  )
}
