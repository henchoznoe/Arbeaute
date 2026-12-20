import { useState } from 'react'
import { useLoaderData, useNavigate, useSearchParams } from 'react-router'
import { AdminPage, AdminPageHeader } from '@/components/admin/admin-page'
import { FileUpload } from '@/components/admin/file-upload'
import { PackageForm } from '@/components/admin/package-form'
import { PublicationStatus } from '@/components/admin/publication-status'
import { StatusBadge } from '@/components/ui/status-badge'
import { SubmitButton } from '@/components/ui/submit-button'
import { savePackage, setPackageArchived } from '@/lib/actions/catalog'
import { useRefresh } from '@/lib/api/refresh'
import type { PackageResponse } from '@/pages/admin/package'

const PackageScreen = () => {
  const { item, services, publication } = useLoaderData<PackageResponse>()
  const navigate = useNavigate()
  const router = useRefresh()
  const [searchParams] = useSearchParams()
  const [error, setError] = useState<string | null>(null)

  const save = async (formData: FormData) => {
    const result = await savePackage(formData)
    if (!result.ok || !result.id) {
      setError(result.message ?? null)
      return
    }
    setError(null)
    navigate(`/admin/packages/${result.id}?saved=1`, { replace: true })
  }

  const toggleArchive = async () => {
    if (!item) return
    await setPackageArchived(item.id, !item.isArchived)
    router.refresh()
  }

  return (
    <AdminPage>
      <AdminPageHeader
        backHref="/admin/packages"
        backLabel="Forfaits"
        title={item?.name ?? 'Nouveau forfait'}
        aside={
          item && searchParams.get('saved') ? (
            <StatusBadge variant="success">Forfait enregistré</StatusBadge>
          ) : null
        }
      />
      <PublicationStatus status={publication} />
      {error ? (
        <p
          role="alert"
          className="mt-4 rounded-2xl border border-destructive/30 bg-destructive/10 p-4 text-sm text-destructive"
        >
          {error}
        </p>
      ) : null}
      {item ? (
        <div className="mt-6 grid items-start gap-6 xl:grid-cols-[1.6fr_1fr]">
          <PackageForm
            key={JSON.stringify(item)}
            action={save}
            services={services}
            item={item}
          />
          <div className="space-y-4">
            <FileUpload
              endpoint={`/api/admin/packages/${item.id}/image`}
              url={item.imageUrl}
              kind="image"
              title="Affiche"
              removeLabel="Retirer l’affiche"
            />
            <form
              action={toggleArchive}
              className="rounded-2xl border bg-card p-5"
            >
              <SubmitButton variant="outline">
                {item.isArchived
                  ? 'Remettre ce forfait'
                  : 'Mettre ce forfait de côté'}
              </SubmitButton>
            </form>
          </div>
        </div>
      ) : (
        <div className="mt-6">
          <PackageForm action={save} services={services} />
        </div>
      )}
    </AdminPage>
  )
}

export default PackageScreen
