import { useState } from 'react'
import { useLoaderData, useNavigate, useSearchParams } from 'react-router'
import {
  AdminPage,
  AdminPageHeader,
  AdminSection,
  Notice,
} from '@/components/admin/admin-page'
import { FileUpload } from '@/components/admin/file-upload'
import { PackageForm } from '@/components/admin/package-form'
import { PublicationStatus } from '@/components/admin/publication-status'
import { ErrorNote } from '@/components/reservation/wizard-parts'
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
    window.scrollTo({ top: 0 })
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
        aside={item?.isArchived ? <StatusBadge>Mis de côté</StatusBadge> : null}
      />
      {error ? (
        <ErrorNote>{error}</ErrorNote>
      ) : item && searchParams.get('saved') ? (
        <Notice tone="success" className="mt-5">
          Le forfait est enregistré. Le site le montrera dans quelques minutes.
        </Notice>
      ) : (
        <PublicationStatus status={publication} />
      )}
      <PackageForm
        key={JSON.stringify(item)}
        action={save}
        services={services}
        item={item ?? undefined}
      />
      {item ? (
        <>
          <AdminSection title="Affiche">
            <FileUpload
              endpoint={`/api/admin/packages/${item.id}/image`}
              url={item.imageUrl}
              kind="image"
              name="l’affiche"
            />
          </AdminSection>
          <AdminSection
            title={item.isArchived ? 'Remettre en vente' : 'Mettre de côté'}
            description={
              item.isArchived
                ? 'Le forfait revient sur le site et peut de nouveau être vendu.'
                : 'Le forfait n’est plus vendu. Les personnes qui l’ont déjà gardent leurs séances.'
            }
          >
            <form action={toggleArchive}>
              <SubmitButton variant="outline" pendingLabel="Un instant…">
                {item.isArchived ? 'Remettre en vente' : 'Mettre de côté'}
              </SubmitButton>
            </form>
          </AdminSection>
        </>
      ) : (
        <p className="mt-5 text-muted-foreground">
          Vous pourrez ajouter une affiche une fois le forfait créé
        </p>
      )}
    </AdminPage>
  )
}

export default PackageScreen
