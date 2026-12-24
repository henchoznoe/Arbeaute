import { Users } from 'lucide-react'
import { useState, useTransition } from 'react'
import { Notice, rowListClass } from '@/components/admin/admin-page'
import { DisclosureRow } from '@/components/admin/disclosure-row'
import { SearchInput } from '@/components/admin/search-input'
import { useCustomerSearch } from '@/components/admin/use-customer-search'
import { AppToast } from '@/components/ui/app-toast'
import { Button } from '@/components/ui/button'
import { ConfirmDialog } from '@/components/ui/confirm-dialog'
import { mergeCustomers } from '@/lib/actions/admin-customers'
import { useRefresh } from '@/lib/api/refresh'
import { formatPhoneForDisplay } from '@/lib/reservation/identity'
import type { CustomerResponse } from '@/pages/admin/customer'

type Lookalike = CustomerResponse['lookalikes'][number]

const MergeRow = ({
  kept,
  other,
  onMerged,
}: Readonly<{
  kept: { id: string; name: string; email: string }
  other: Lookalike
  onMerged: (message: string) => void
}>) => {
  const [error, setError] = useState<string | null>(null)
  const [pending, startTransition] = useTransition()
  return (
    <li className="flex flex-wrap items-center justify-between gap-3 py-3.5">
      <span className="min-w-0">
        <span className="block text-lg leading-snug font-medium wrap-anywhere">
          {other.name || 'Sans nom'}
        </span>
        <span className="block leading-snug wrap-anywhere text-muted-foreground">
          {other.email}, {formatPhoneForDisplay(other.phone)}
        </span>
      </span>
      <ConfirmDialog
        title="Réunir ces deux fiches ?"
        description={`Les rendez-vous, les forfaits et les notes de ${other.name} (${other.email}) passent sur la fiche de ${kept.name}, qui garde son adresse ${kept.email}. L’autre fiche disparaît : ce n’est pas réversible.`}
        confirmLabel="Oui, réunir"
        cancelLabel="Non, ne rien changer"
        pending={pending}
        onConfirm={() =>
          startTransition(async () => {
            const result = await mergeCustomers(kept.id, other.id)
            if (result.ok) onMerged(result.message)
            else setError(result.message)
          })
        }
        trigger={
          <Button type="button" variant="outline">
            C’est la même personne
          </Button>
        }
      >
        {error ? (
          <Notice tone="danger" className="mt-4">
            {error}
          </Notice>
        ) : null}
      </ConfirmDialog>
    </li>
  )
}

const MergeSearch = ({
  kept,
  onMerged,
}: Readonly<{
  kept: { id: string; name: string; email: string }
  onMerged: (message: string) => void
}>) => {
  const { query, setQuery, result, error, pending } = useCustomerSearch(null)
  const found = query.trim()
    ? (result?.customers.filter(customer => customer.id !== kept.id) ?? [])
    : []
  return (
    <div className="pt-1 pb-5">
      <SearchInput
        value={query}
        onChange={setQuery}
        label="Chercher l’autre fiche"
        placeholder="Nom, téléphone ou e-mail"
      />
      {error ? (
        <Notice tone="danger" className="mt-3">
          {error}
        </Notice>
      ) : null}
      <ul
        aria-live="polite"
        className={pending ? 'divide-y opacity-60' : 'divide-y'}
      >
        {found.map(customer => (
          <MergeRow
            key={customer.id}
            kept={kept}
            other={{
              id: customer.id,
              name: [customer.firstName, customer.lastName]
                .filter(Boolean)
                .join(' '),
              email: customer.email,
              phone: customer.phone,
            }}
            onMerged={onMerged}
          />
        ))}
      </ul>
    </div>
  )
}

/** Deux fiches pour la même personne : celles qui se ressemblent d'abord. */
export const CustomerMerge = ({
  kept,
  lookalikes,
}: Readonly<{
  kept: { id: string; name: string; email: string }
  lookalikes: Lookalike[]
}>) => {
  const router = useRefresh()
  const [merged, setMerged] = useState<string | null>(null)
  const onMerged = (message: string) => {
    setMerged(message)
    router.refresh()
  }
  return (
    <>
      {lookalikes.length ? (
        <>
          <p className="mb-2 leading-relaxed text-muted-foreground">
            {lookalikes.length === 1
              ? 'Cette fiche porte'
              : 'Ces fiches portent'}{' '}
            le même nom ou le même numéro
          </p>
          <ul className={rowListClass}>
            {lookalikes.map(other => (
              <MergeRow
                key={other.id}
                kept={kept}
                other={other}
                onMerged={onMerged}
              />
            ))}
          </ul>
        </>
      ) : null}
      <div className={lookalikes.length ? undefined : 'border-t'}>
        <DisclosureRow
          icon={<Users aria-hidden="true" />}
          label="Réunir avec une autre fiche"
        >
          <MergeSearch kept={kept} onMerged={onMerged} />
        </DisclosureRow>
      </div>
      <AppToast
        open={merged !== null}
        onOpenChange={open => {
          if (!open) setMerged(null)
        }}
        title="C’est réuni"
        description={merged ?? undefined}
      />
    </>
  )
}
