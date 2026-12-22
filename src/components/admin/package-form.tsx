import { CheckRow } from '@/components/admin/admin-page'
import { FormSection, SaveBar } from '@/components/admin/form-section'
import { FormField, formControlClass } from '@/components/ui/form-field'
import { SubmitButton } from '@/components/ui/submit-button'

interface PackageValues {
  id: string
  name: string
  description: string | null
  priceCents: number
  sessionCount: number
  validityMonths: number
  isVisible: boolean
  serviceIds: string[]
}

export const PackageForm = ({
  action,
  services,
  item,
}: Readonly<{
  action: (formData: FormData) => Promise<void>
  services: { id: string; name: string; categoryName: string | null }[]
  item?: PackageValues
}>) => {
  const selected = new Set(item?.serviceIds)
  return (
    <form action={action}>
      {item ? <input type="hidden" name="id" value={item.id} /> : null}
      <div className="mt-7 space-y-5">
        <FormField controlId="package-name" label="Nom">
          <input
            id="package-name"
            name="name"
            required
            maxLength={150}
            defaultValue={item?.name}
            className={formControlClass}
          />
        </FormField>
        <div className="grid grid-cols-2 gap-4 sm:grid-cols-3">
          <FormField controlId="package-price" label="Prix (CHF)">
            <input
              id="package-price"
              name="priceChf"
              type="number"
              inputMode="decimal"
              min="0"
              step="0.05"
              required
              defaultValue={item ? item.priceCents / 100 : undefined}
              className={formControlClass}
            />
          </FormField>
          <FormField controlId="package-sessions" label="Séances">
            <input
              id="package-sessions"
              name="sessionCount"
              type="number"
              inputMode="numeric"
              min="1"
              max="100"
              required
              defaultValue={item?.sessionCount ?? 5}
              className={formControlClass}
            />
          </FormField>
          <FormField controlId="package-validity" label="Valable (mois)">
            <input
              id="package-validity"
              name="validityMonths"
              type="number"
              inputMode="numeric"
              min="1"
              max="60"
              required
              defaultValue={item?.validityMonths ?? 12}
              className={formControlClass}
            />
          </FormField>
        </div>
        <FormField controlId="package-description" label="Description" optional>
          <textarea
            id="package-description"
            name="description"
            rows={4}
            defaultValue={item?.description ?? ''}
            className={`${formControlClass} py-3`}
          />
        </FormField>
      </div>

      <FormSection
        title="Soins compris"
        description="La personne choisit parmi les soins cochés à chaque séance"
      >
        <div className="divide-y border-y">
          {services.map(service => (
            <CheckRow
              key={service.id}
              name="serviceIds"
              value={service.id}
              defaultChecked={selected.has(service.id)}
              label={service.name}
              help={service.categoryName}
            />
          ))}
        </div>
      </FormSection>

      <FormSection title="Sur le site">
        <div className="border-y">
          <CheckRow
            name="isVisible"
            defaultChecked={item?.isVisible ?? true}
            label="Montrer ce forfait"
            help="Il peut alors être réservé en ligne"
          />
        </div>
      </FormSection>

      <SaveBar>
        <SubmitButton
          size="lg"
          pendingLabel="Un instant…"
          className="w-full sm:w-auto"
        >
          {item ? 'Enregistrer' : 'Créer le forfait'}
        </SubmitButton>
      </SaveBar>
    </form>
  )
}
