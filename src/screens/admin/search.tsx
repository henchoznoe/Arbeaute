import { Search } from 'lucide-react'
import { useLoaderData } from 'react-router'
import { AdminPage, AdminPageHeader } from '@/components/admin/admin-page'
import { AdminSearchTabs } from '@/components/admin/admin-search-tabs'
import type { SearchResponse } from '@/pages/admin/search'

const SearchScreen = () => {
  const {
    services,
    appointments: initialAppointments,
    customers: initialCustomers,
  } = useLoaderData<SearchResponse>()

  return (
    <AdminPage>
      <AdminPageHeader
        backHref="/admin"
        backLabel="Agenda"
        eyebrow="Arbeauté"
        title="Rechercher"
        icon={Search}
        description="Trouvez un client ou un rendez-vous par son nom, son adresse ou son numéro."
      />
      <AdminSearchTabs
        services={services}
        initialAppointments={initialAppointments}
        initialCustomers={initialCustomers}
      />
    </AdminPage>
  )
}

export default SearchScreen
