import { Plus } from 'lucide-react'
import { useLoaderData } from 'react-router'
import { AdminPage, AdminPageHeader } from '@/components/admin/admin-page'
import { ServiceCatalogManager } from '@/components/admin/service-catalog-manager'
import { Button } from '@/components/ui/button'
import { Link } from '@/components/ui/link'
import type { CatalogResponse } from '@/pages/admin/services'

const ServicesScreen = () => {
  const { categories } = useLoaderData<CatalogResponse>()
  return (
    <AdminPage>
      <AdminPageHeader
        backHref="/admin/settings"
        backLabel="Réglages"
        title="Prestations"
        aside={
          <Button asChild>
            <Link href="/admin/services/new">
              <Plus className="size-4" /> Nouvelle prestation
            </Link>
          </Button>
        }
      />
      <ServiceCatalogManager categories={categories} />
    </AdminPage>
  )
}

export default ServicesScreen
