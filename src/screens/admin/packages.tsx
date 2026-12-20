import { ChevronDown, ChevronUp, Gift, Plus } from 'lucide-react'
import { useLoaderData } from 'react-router'
import { AdminPage, AdminPageHeader } from '@/components/admin/admin-page'
import { PublicationStatus } from '@/components/admin/publication-status'
import { Button } from '@/components/ui/button'
import { Link } from '@/components/ui/link'
import { SubmitButton } from '@/components/ui/submit-button'
import { movePackage } from '@/lib/actions/catalog'
import { useRefresh } from '@/lib/api/refresh'
import { formatPrice } from '@/lib/utils/format'
import type { PackagesResponse } from '@/pages/admin/packages'

const PackagesScreen = () => {
  const { packages: items, publication } = useLoaderData<PackagesResponse>()
  const router = useRefresh()
  const move = (id: string, direction: 'up' | 'down') => async () => {
    await movePackage(id, direction)
    router.refresh()
  }
  return (
    <AdminPage>
      <AdminPageHeader
        backHref="/admin/settings"
        backLabel="Réglages"
        title="Forfaits"
        icon={Gift}
        description="Offres de plusieurs séances et forfaits en cours."
        aside={
          <Button asChild>
            <Link href="/admin/packages/new">
              <Plus className="size-4" />
              Nouveau forfait
            </Link>
          </Button>
        }
      />
      <PublicationStatus status={publication} />
      <div className="mt-5 grid gap-3">
        {items.map((item, index) => (
          <article
            key={item.id}
            className="flex items-center gap-2 rounded-2xl border bg-card p-2"
          >
            <Link
              href={`/admin/packages/${item.id}`}
              className="min-w-0 flex-1 rounded-xl p-2 transition hover:bg-muted"
            >
              <span className="font-semibold">{item.name}</span>
              <span className="mt-1 block text-sm text-muted-foreground">
                {item.sessionCount} séances · {formatPrice(item.priceCents)} ·{' '}
                {item.openedCount} ouverts
                {item.isArchived
                  ? ' · Mis de côté'
                  : item.isVisible
                    ? ' · Visible'
                    : ' · Masqué'}
              </span>
            </Link>
            <div className="grid gap-1">
              <form action={move(item.id, 'up')}>
                <SubmitButton
                  variant="outline"
                  size="icon"
                  disabled={index === 0}
                  aria-label={`Monter ${item.name}`}
                >
                  <ChevronUp className="size-4" />
                </SubmitButton>
              </form>
              <form action={move(item.id, 'down')}>
                <SubmitButton
                  variant="outline"
                  size="icon"
                  disabled={index === items.length - 1}
                  aria-label={`Descendre ${item.name}`}
                >
                  <ChevronDown className="size-4" />
                </SubmitButton>
              </form>
            </div>
          </article>
        ))}
        {items.length === 0 ? (
          <p className="rounded-2xl border bg-card p-5 text-muted-foreground">
            Aucun forfait pour le moment.
          </p>
        ) : null}
      </div>
    </AdminPage>
  )
}

export default PackagesScreen
