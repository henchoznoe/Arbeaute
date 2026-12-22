import { Archive, ArchiveRestore, Copy, Trash2 } from 'lucide-react'
import { useState, useTransition } from 'react'
import { useLoaderData, useNavigate, useSearchParams } from 'react-router'
import {
  AdminPage,
  AdminPageHeader,
  AdminSection,
  actionRowClass,
  Notice,
  rowListClass,
} from '@/components/admin/admin-page'
import { FileUpload } from '@/components/admin/file-upload'
import { PublicationStatus } from '@/components/admin/publication-status'
import { ServiceForm } from '@/components/admin/service-form'
import { ErrorNote } from '@/components/reservation/wizard-parts'
import { ConfirmDialog } from '@/components/ui/confirm-dialog'
import { StatusBadge } from '@/components/ui/status-badge'
import {
  deleteService,
  duplicateService,
  saveService,
  toggleServiceArchive,
} from '@/lib/actions/catalog'
import { useRefresh } from '@/lib/api/refresh'
import type { ServiceResponse } from '@/pages/admin/service'

const ServiceScreen = () => {
  const { service, categories, publication } = useLoaderData<ServiceResponse>()
  const navigate = useNavigate()
  const router = useRefresh()
  const [searchParams] = useSearchParams()
  const [error, setError] = useState<string | null>(null)
  const [pending, startTransition] = useTransition()

  const fail = (message: string | undefined) => {
    setError(message ?? null)
    window.scrollTo({ top: 0 })
  }

  // Créer et modifier confirment de la même façon : la fiche relue, avec un
  // message en tête.
  const save = async (formData: FormData) => {
    const result = await saveService(formData)
    if (!result.ok || !result.id) {
      fail(result.message)
      return
    }
    setError(null)
    navigate(`/admin/services/${result.id}?saved=1`, { replace: true })
    window.scrollTo({ top: 0 })
  }

  const duplicate = () =>
    startTransition(async () => {
      if (!service) return
      const result = await duplicateService(service.id)
      if (result.ok && result.id) {
        navigate(`/admin/services/${result.id}`)
        window.scrollTo({ top: 0 })
      } else fail(result.message)
    })

  const toggleArchive = () =>
    startTransition(async () => {
      if (!service) return
      await toggleServiceArchive(service.id)
      router.refresh()
    })

  const remove = () =>
    startTransition(async () => {
      if (!service) return
      const result = await deleteService(service.id)
      if (result.ok) navigate('/admin/services', { replace: true })
      else fail(result.message)
    })

  return (
    <AdminPage>
      <AdminPageHeader
        backHref="/admin/services"
        backLabel="Prestations"
        title={service?.name ?? 'Nouvelle prestation'}
        aside={
          service?.isArchived ? <StatusBadge>Mis de côté</StatusBadge> : null
        }
      />
      {error ? (
        <ErrorNote>{error}</ErrorNote>
      ) : service && searchParams.get('saved') ? (
        <Notice tone="success" className="mt-5">
          La prestation est enregistrée. Le site la montrera dans quelques
          minutes.
        </Notice>
      ) : (
        <PublicationStatus status={publication} />
      )}

      {/* La clé recrée le formulaire avec les valeurs relues après l'enregistrement. */}
      <ServiceForm
        key={JSON.stringify(service)}
        action={save}
        categories={categories}
        service={service ?? undefined}
      />

      {service ? (
        <>
          <AdminSection title="Photo">
            <FileUpload
              endpoint={`/api/admin/services/${service.id}/image`}
              url={service.imageUrl}
              kind="image"
              name="la photo"
            />
          </AdminSection>
          <AdminSection
            title="Formulaire à signer"
            description="Proposé au moment de réserver, à imprimer et apporter au rendez-vous"
          >
            <FileUpload
              endpoint={`/api/admin/services/${service.id}/consent-form`}
              url={service.consentFormUrl}
              kind="pdf"
              name="le formulaire"
            />
          </AdminSection>
          <AdminSection title="Autres actions">
            <ul className={rowListClass}>
              <li>
                <button
                  type="button"
                  disabled={pending}
                  onClick={duplicate}
                  className={actionRowClass}
                >
                  <Copy aria-hidden="true" />
                  <span className="group-hover:underline">
                    Créer une prestation semblable
                  </span>
                </button>
              </li>
              <li>
                <button
                  type="button"
                  disabled={pending}
                  onClick={toggleArchive}
                  className={actionRowClass}
                >
                  {service.isArchived ? (
                    <ArchiveRestore aria-hidden="true" />
                  ) : (
                    <Archive aria-hidden="true" />
                  )}
                  <span>
                    <span className="group-hover:underline">
                      {service.isArchived
                        ? 'Remettre en service'
                        : 'Mettre de côté'}
                    </span>
                    {service.isArchived ? null : (
                      <span className="block text-sm font-normal text-muted-foreground">
                        Elle disparaît du site, ses rendez-vous restent
                      </span>
                    )}
                  </span>
                </button>
              </li>
              <li>
                <ConfirmDialog
                  title={`Supprimer « ${service.name} » ?`}
                  description="Elle ne pourra pas être récupérée. Une prestation qui a déjà eu des rendez-vous ne se supprime pas : mettez-la de côté."
                  confirmLabel="Oui, supprimer"
                  cancelLabel="Non, la garder"
                  onConfirm={remove}
                  pending={pending}
                  trigger={
                    <button
                      type="button"
                      disabled={pending}
                      className={`${actionRowClass} text-destructive [&_svg]:text-destructive`}
                    >
                      <Trash2 aria-hidden="true" />
                      <span className="group-hover:underline">Supprimer</span>
                    </button>
                  }
                />
              </li>
            </ul>
          </AdminSection>
        </>
      ) : (
        <p className="mt-5 text-muted-foreground">
          Vous pourrez ajouter une photo une fois la prestation créée
        </p>
      )}
    </AdminPage>
  )
}

export default ServiceScreen
