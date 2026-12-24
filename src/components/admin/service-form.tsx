import { CheckRow } from '@/components/admin/admin-page'
import { FormSection, SaveBar } from '@/components/admin/form-section'
import { DEFAULT_CATALOG_COLOR } from '@/components/admin/service-category-panel'
import { FormField, formControlClass } from '@/components/ui/form-field'
import { SubmitButton } from '@/components/ui/submit-button'
import type { AdminService } from '@/pages/admin/service'

const textareaClass = `${formControlClass} py-3`

/** Seuls le nom, le groupe, le prix et la durée sont demandés ; le reste attend. */
export const ServiceForm = ({
  action,
  categories,
  service,
}: Readonly<{
  action: (formData: FormData) => Promise<void>
  categories: { id: string; name: string }[]
  service?: AdminService
}>) => (
  <form action={action}>
    {service ? <input type="hidden" name="id" value={service.id} /> : null}
    <input
      type="hidden"
      name="color"
      value={service?.color ?? DEFAULT_CATALOG_COLOR}
    />

    <div className="mt-7 space-y-5">
      <FormField controlId="service-name" label="Nom">
        <input
          id="service-name"
          name="name"
          required
          maxLength={150}
          defaultValue={service?.name}
          className={formControlClass}
        />
      </FormField>
      <FormField controlId="service-category" label="Groupe">
        <select
          id="service-category"
          name="categoryId"
          required
          defaultValue={service?.categoryId ?? ''}
          className={formControlClass}
        >
          <option value="" disabled>
            Choisir
          </option>
          {categories.map(category => (
            <option key={category.id} value={category.id}>
              {category.name}
            </option>
          ))}
        </select>
      </FormField>
      <div className="grid grid-cols-2 gap-4">
        <FormField controlId="service-price" label="Prix (CHF)">
          <input
            id="service-price"
            name="priceChf"
            type="number"
            inputMode="decimal"
            min={0}
            step="0.01"
            required
            defaultValue={service ? service.priceCents / 100 : undefined}
            className={formControlClass}
          />
        </FormField>
        <FormField controlId="service-duration" label="Durée (minutes)">
          <input
            id="service-duration"
            name="durationMinutes"
            type="number"
            inputMode="numeric"
            min={1}
            max={720}
            required
            defaultValue={service?.durationMinutes ?? 30}
            className={formControlClass}
          />
        </FormField>
      </div>
      <FormField
        controlId="service-price-note"
        label="Précision sur le prix"
        optional
        help="Affichée à côté du prix, par exemple « par zone »"
      >
        <input
          id="service-price-note"
          name="priceNote"
          defaultValue={service?.priceNote ?? ''}
          className={formControlClass}
        />
      </FormField>
      <FormField
        controlId="service-description"
        label="Description"
        optional
        help="Le soin, comment s’y préparer, quand l’éviter : tout s’affiche sur le site"
      >
        <textarea
          id="service-description"
          name="description"
          rows={10}
          defaultValue={service?.description ?? ''}
          className={textareaClass}
        />
      </FormField>
    </div>

    <FormSection title="Sur le site">
      <div className="divide-y border-y">
        <CheckRow
          name="isVisible"
          defaultChecked={service?.isVisible ?? true}
          label="Montrer cette prestation"
          help="Avec sa description et son prix"
        />
        <CheckRow
          name="isBookable"
          defaultChecked={service?.isBookable ?? true}
          label="Réservation en ligne possible"
          help="À décocher si le prix dépend du temps passé : vous ajoutez alors le rendez-vous à la main"
        />
        <CheckRow
          name="showFullImage"
          defaultChecked={service?.imageDisplayMode === 'CONTAIN'}
          label="Montrer la photo en entier"
          help="Utile pour une affiche avec du texte, qui serait coupée"
        />
      </div>
    </FormSection>

    <FormSection title="Bons Realdeals">
      <FormField
        controlId="service-realdeals"
        label="Accepter les bons jusqu’au"
        optional
        help="Sans date, les bons sont refusés. Pour une prestation cachée du site mais réservable en ligne, la réservation demande un bon."
      >
        <input
          id="service-realdeals"
          name="realdealsValidUntil"
          type="date"
          defaultValue={service?.realdealsValidUntil ?? ''}
          className={formControlClass}
        />
      </FormField>
    </FormSection>

    <SaveBar>
      <SubmitButton
        size="lg"
        pendingLabel="Un instant…"
        className="w-full sm:w-auto"
      >
        {service ? 'Enregistrer' : 'Créer la prestation'}
      </SubmitButton>
    </SaveBar>
  </form>
)
