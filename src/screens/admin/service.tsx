import { useState } from 'react'
import { useLoaderData, useNavigate, useSearchParams } from 'react-router'
import { AdminPage, AdminPageHeader } from '@/components/admin/admin-page'
import { FileUpload } from '@/components/admin/file-upload'
import { PublicationStatus } from '@/components/admin/publication-status'
import { ServiceForm } from '@/components/admin/service-form'
import { StatusBadge } from '@/components/ui/status-badge'
import { saveService } from '@/lib/actions/catalog'
import type { ServiceResponse } from '@/pages/admin/service'

const ServiceScreen = () => {
  const { service, categories, publication } = useLoaderData<ServiceResponse>()
  const navigate = useNavigate()
  const [searchParams] = useSearchParams()
  const [error, setError] = useState<string | null>(null)

  // Créer et modifier confirment de la même façon : la fiche relue, marquée
  // « enregistrée ».
  const save = async (formData: FormData) => {
    const result = await saveService(formData)
    if (!result.ok || !result.id) {
      setError(result.message ?? null)
      return
    }
    setError(null)
    navigate(`/admin/services/${result.id}?saved=1`, { replace: true })
  }

  return (
    <AdminPage>
      <AdminPageHeader
        backHref="/admin/services"
        backLabel="Prestations"
        eyebrow="Arbeauté"
        title={service?.name ?? 'Nouvelle prestation'}
        aside={
          service && searchParams.get('saved') ? (
            <StatusBadge variant="success">Prestation enregistrée</StatusBadge>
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
      {service ? (
        <div className="mt-6 grid items-start gap-6 xl:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
          {/* La clé recrée le formulaire avec les valeurs relues après l'enregistrement. */}
          <ServiceForm
            key={JSON.stringify(service)}
            action={save}
            categories={categories}
            service={service}
            submitLabel="Enregistrer"
          />
          <div className="min-w-0 space-y-6">
            <FileUpload
              endpoint={`/api/admin/services/${service.id}/image`}
              url={service.imageUrl}
              kind="image"
              title="Image"
              removeLabel="Supprimer l’image"
            />
            <FileUpload
              endpoint={`/api/admin/services/${service.id}/consent-form`}
              url={service.consentFormUrl}
              kind="pdf"
              title="Formulaire de consentement"
              description="Si vous ajoutez un PDF, il sera proposé au moment de réserver cette prestation, à imprimer, remplir et apporter au rendez-vous."
              removeLabel="Supprimer le formulaire"
            />
          </div>
        </div>
      ) : (
        <div className="mt-6">
          <ServiceForm
            action={save}
            categories={categories}
            submitLabel="Créer la prestation"
          />
        </div>
      )}
    </AdminPage>
  )
}

export default ServiceScreen
