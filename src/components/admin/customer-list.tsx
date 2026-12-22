import { ChevronLeft, ChevronRight, Phone } from 'lucide-react'
import { Notice } from '@/components/admin/admin-page'
import { SearchInput } from '@/components/admin/search-input'
import { useCustomerSearch } from '@/components/admin/use-customer-search'
import { Button } from '@/components/ui/button'
import { EmptyState } from '@/components/ui/empty-state'
import { Link } from '@/components/ui/link'
import type { AdminCustomerSearchPage } from '@/lib/admin/search'
import { formatDayDate } from '@/lib/reservation/time'
import { cn } from '@/lib/utils/cn'

/**
 * Retrouver quelqu'un. Sans recherche, les dernières personnes à avoir
 * réservé : souvent celle dont on parle.
 */
export const CustomerList = ({
  initialResult,
}: Readonly<{ initialResult: AdminCustomerSearchPage }>) => {
  const {
    query,
    setQuery,
    setPage,
    result: found,
    error,
    pending,
  } = useCustomerSearch(initialResult)
  const result = found ?? initialResult
  const searching = query.trim() !== ''

  return (
    <>
      <div className="mt-5">
        <SearchInput
          value={query}
          onChange={setQuery}
          label="Chercher un client"
          placeholder="Nom, téléphone ou e-mail"
        />
      </div>

      {error ? (
        <Notice tone="danger" className="mt-5">
          {error}
        </Notice>
      ) : null}

      <section className="mt-8" aria-labelledby="customer-results">
        <div className="flex flex-wrap items-baseline justify-between gap-x-4">
          <h2 id="customer-results" className="font-heading text-2xl">
            {searching ? 'Résultats' : 'Les dernières réservations'}
          </h2>
          <p className="text-muted-foreground" aria-live="polite">
            {result.totalCount} client{result.totalCount > 1 ? 's' : ''}
          </p>
        </div>

        {result.customers.length ? (
          <ol
            className={cn(
              'mt-3 divide-y border-y transition-opacity',
              pending && 'opacity-60',
            )}
          >
            {result.customers.map(customer => {
              const name =
                [customer.firstName, customer.lastName]
                  .filter(Boolean)
                  .join(' ') || 'Sans nom'
              return (
                <li key={customer.id} className="flex items-center">
                  <Link
                    href={`/admin/customers/${customer.id}`}
                    className="group min-w-0 flex-1 py-3.5"
                  >
                    <span className="block truncate text-lg leading-snug font-medium decoration-primary/50 underline-offset-4 group-hover:underline">
                      {name}
                    </span>
                    <span className="mt-0.5 block leading-snug text-muted-foreground">
                      {customer._count.appointments} rendez-vous, le dernier
                      réservé le {formatDayDate(new Date(customer.lastSeenAt))}
                    </span>
                  </Link>
                  <a
                    href={`tel:${customer.phone.replace(/\s/g, '')}`}
                    aria-label={`Appeler ${name}`}
                    className="grid size-12 shrink-0 place-items-center rounded-lg text-primary transition-colors hover:bg-brand-soft"
                  >
                    <Phone className="size-5" />
                  </a>
                </li>
              )
            })}
          </ol>
        ) : (
          <EmptyState
            title="Personne à ce nom"
            description="Essayez une autre orthographe, ou quelques chiffres du téléphone."
            className="mt-4"
          />
        )}

        {result.totalPages > 1 ? (
          <nav
            aria-label="Pages de clients"
            className="mt-5 flex items-center justify-between gap-3"
          >
            <Button
              type="button"
              variant="outline"
              disabled={pending || result.page <= 1}
              onClick={() => setPage(result.page - 1)}
            >
              <ChevronLeft className="size-4" /> Précédents
            </Button>
            <span className="text-muted-foreground">
              {result.page} sur {result.totalPages}
            </span>
            <Button
              type="button"
              variant="outline"
              disabled={pending || result.page >= result.totalPages}
              onClick={() => setPage(result.page + 1)}
            >
              Suivants <ChevronRight className="size-4" />
            </Button>
          </nav>
        ) : null}
      </section>
    </>
  )
}
