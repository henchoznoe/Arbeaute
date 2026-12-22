import { CheckRow } from '@/components/admin/admin-page'
import { DisclosureRow } from '@/components/admin/disclosure-row'
import { FormSection, SaveBar } from '@/components/admin/form-section'
import { DEFAULT_CATALOG_COLOR } from '@/components/admin/service-category-panel'
import { FormField, formControlClass } from '@/components/ui/form-field'
import { SubmitButton } from '@/components/ui/submit-button'
import type { AdminService } from '@/pages/admin/service'

const textareaClass = `${formControlClass} py-3`

const adviceFields = [
  {
    name: 'preparationAdvice',
    label: 'Avant le rendez-vous',
    help: 'Par exemple : venir sans maquillage',
  },
  {
    name: 'contraindications',
    label: 'Contre-indications',
    help: 'Quand ce soin est déconseillé',
  },
  {
    name: 'expectedResults',
    label: 'Résultats',
    help: 'Ce qui se voit, et après combien de séances',
  },
  {
    name: 'aftercareAdvice',
    label: 'Après le soin',
    help: 'Par exemple : pas de soleil pendant deux jours',
  },
] as const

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
      <FormField controlId="service-description" label="Description" optional>
        <textarea
          id="service-description"
          name="description"
          rows={5}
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

    <FormSection
      title="Temps autour du soin"
      description="Ces minutes sont bloquées dans votre agenda, sans être annoncées sur le site. Par exemple, 10 minutes de rangement évitent deux rendez-vous collés."
    >
      <div className="grid grid-cols-2 gap-4">
        <FormField
          controlId="service-preparation-minutes"
          label="Avant (minutes)"
        >
          <input
            id="service-preparation-minutes"
            name="preparationMinutes"
            type="number"
            inputMode="numeric"
            min={0}
            max={240}
            required
            defaultValue={service?.preparationMinutes ?? 0}
            className={formControlClass}
          />
        </FormField>
        <FormField controlId="service-cleanup-minutes" label="Après (minutes)">
          <input
            id="service-cleanup-minutes"
            name="cleanupMinutes"
            type="number"
            inputMode="numeric"
            min={0}
            max={240}
            required
            defaultValue={service?.cleanupMinutes ?? 0}
            className={formControlClass}
          />
        </FormField>
      </div>
    </FormSection>

    <FormSection title="Textes en plus">
      <div className="divide-y border-y">
        <DisclosureRow label="Conseils avant et après">
          <div className="space-y-5 pt-1 pb-6">
            {adviceFields.map(field => (
              <FormField
                key={field.name}
                controlId={`service-${field.name}`}
                label={field.label}
                optional
                help={field.help}
              >
                <textarea
                  id={`service-${field.name}`}
                  name={field.name}
                  rows={4}
                  maxLength={2000}
                  defaultValue={service?.[field.name] ?? ''}
                  className={textareaClass}
                />
              </FormField>
            ))}
          </div>
        </DisclosureRow>
        <DisclosureRow label="Questions fréquentes">
          <div className="space-y-8 pt-1 pb-6">
            {([1, 2, 3] as const).map(index => (
              <div key={index} className="space-y-4">
                <FormField
                  controlId={`service-faq-question-${index}`}
                  label={`Question ${index}`}
                  optional
                >
                  <input
                    id={`service-faq-question-${index}`}
                    name={`faqQuestion${index}`}
                    maxLength={200}
                    defaultValue={service?.[`faqQuestion${index}`] ?? ''}
                    className={formControlClass}
                  />
                </FormField>
                <FormField
                  controlId={`service-faq-answer-${index}`}
                  label="Sa réponse"
                >
                  <textarea
                    id={`service-faq-answer-${index}`}
                    name={`faqAnswer${index}`}
                    rows={3}
                    maxLength={1000}
                    defaultValue={service?.[`faqAnswer${index}`] ?? ''}
                    className={textareaClass}
                  />
                </FormField>
              </div>
            ))}
          </div>
        </DisclosureRow>
        <DisclosureRow label="Bons Realdeals">
          <div className="pt-1 pb-6">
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
          </div>
        </DisclosureRow>
      </div>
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
