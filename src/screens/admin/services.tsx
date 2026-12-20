import { Settings2 } from 'lucide-react'
import { useLoaderData } from 'react-router'
import { AdminPage, AdminPageHeader } from '@/components/admin/admin-page'
import { PublicationStatus } from '@/components/admin/publication-status'
import { ServiceCatalogManager } from '@/components/admin/service-catalog-manager'
import type { CatalogResponse } from '@/pages/admin/services'

const ServicesScreen = () => {
  const { categories, publication } = useLoaderData<CatalogResponse>()
  return (
    <AdminPage>
      <AdminPageHeader
        backHref="/admin/settings"
        backLabel="Réglages"
        title="Prestations"
        icon={Settings2}
        description="Recherchez un soin ou ouvrez un groupe."
      />
      <PublicationStatus status={publication} />
      <ServiceCatalogManager categories={categories} />
    </AdminPage>
  )
}

export default ServicesScreen
