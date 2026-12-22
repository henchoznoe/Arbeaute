import { Plus } from 'lucide-react'
import { useState } from 'react'
import { useLoaderData } from 'react-router'
import {
  AdminPage,
  AdminPageHeader,
  LinkRow,
  rowListClass,
} from '@/components/admin/admin-page'
import { OrderButtons } from '@/components/admin/order-buttons'
import { PublicationStatus } from '@/components/admin/publication-status'
import { Button } from '@/components/ui/button'
import { EmptyState } from '@/components/ui/empty-state'
import { Link } from '@/components/ui/link'
import { StatusBadge } from '@/components/ui/status-badge'
import { movePackage } from '@/lib/actions/catalog'
import { useRefresh } from '@/lib/api/refresh'
import { formatPrice } from '@/lib/utils/format'
import type { PackagesResponse } from '@/pages/admin/packages'

const PackagesScreen = () => {
  const { packages: items, publication } = useLoaderData<PackagesResponse>()
  const router = useRefresh()
  const [ordering, setOrdering] = useState(false)

  return (
    <AdminPage>
      <AdminPageHeader
        backHref="/admin/settings"
        backLabel="Réglages"
        title="Forfaits"
        description="Pour vendre un forfait à quelqu’un, ouvrez sa fiche client"
        aside={
          <Button asChild>
            <Link href="/admin/packages/new">
              <Plus className="size-4" /> Nouveau forfait
            </Link>
          </Button>
        }
      />
      <PublicationStatus status={publication} />
      {items.length ? (
        <ul className={`mt-6 ${rowListClass}`}>
          {items.map((item, index) => (
            <li key={item.id} className="flex items-center gap-2">
              <div className="min-w-0 flex-1">
                <LinkRow
                  href={`/admin/packages/${item.id}`}
                  title={item.name}
                  detail={`${formatPrice(item.priceCents)}, ${item.sessionCount} séances, ${item.openedCount} vendu${item.openedCount > 1 ? 's' : ''}`}
                  aside={
                    item.isArchived ? (
                      <StatusBadge>Mis de côté</StatusBadge>
                    ) : item.isVisible ? null : (
                      <StatusBadge>Caché du site</StatusBadge>
                    )
                  }
                />
              </div>
              {ordering ? (
                <OrderButtons
                  name={item.name}
                  first={index === 0}
                  last={index === items.length - 1}
                  onMove={async direction => {
                    await movePackage(item.id, direction)
                    router.refresh()
                  }}
                />
              ) : null}
            </li>
          ))}
        </ul>
      ) : (
        <EmptyState title="Aucun forfait pour le moment" className="mt-6" />
      )}
      {items.length > 1 ? (
        <Button
          type="button"
          variant={ordering ? 'default' : 'outline'}
          aria-pressed={ordering}
          onClick={() => setOrdering(value => !value)}
          className="mt-6"
        >
          {ordering ? 'L’ordre est bon' : 'Changer l’ordre'}
        </Button>
      ) : null}
    </AdminPage>
  )
}

export default PackagesScreen
