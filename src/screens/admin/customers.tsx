import { useLoaderData } from 'react-router'
import {
  AdminPage,
  AdminPageHeader,
  LinkRow,
} from '@/components/admin/admin-page'
import { CustomerList } from '@/components/admin/customer-list'
import type { AdminCustomerSearchPage } from '@/lib/admin/search'

const CustomersScreen = () => (
  <AdminPage>
    <AdminPageHeader title="Clients" />
    <div className="mt-4 border-y">
      <LinkRow
        href="/admin/recontacter"
        title="Clients à recontacter"
        detail="Pas revenus depuis trois mois, ou forfait bientôt fini"
      />
    </div>
    <CustomerList initialResult={useLoaderData<AdminCustomerSearchPage>()} />
  </AdminPage>
)

export default CustomersScreen
