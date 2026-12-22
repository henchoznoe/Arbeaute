import { useLoaderData } from 'react-router'
import { AdminPage, AdminPageHeader } from '@/components/admin/admin-page'
import { CustomerList } from '@/components/admin/customer-list'
import type { AdminCustomerSearchPage } from '@/lib/admin/search'

const CustomersScreen = () => (
  <AdminPage>
    <AdminPageHeader title="Clients" />
    <CustomerList initialResult={useLoaderData<AdminCustomerSearchPage>()} />
  </AdminPage>
)

export default CustomersScreen
