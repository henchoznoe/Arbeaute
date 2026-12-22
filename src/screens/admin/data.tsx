import { Download } from 'lucide-react'
import { useSearchParams } from 'react-router'
import {
  AdminPage,
  AdminPageHeader,
  AdminSection,
  actionRowClass,
  rowListClass,
} from '@/components/admin/admin-page'
import { CustomerAnonymization } from '@/components/admin/customer-anonymization'
import { DisclosureRow } from '@/components/admin/disclosure-row'
import { ErrorNote } from '@/components/reservation/wizard-parts'
import { Button } from '@/components/ui/button'
import { FormField, formControlClass } from '@/components/ui/form-field'
import { getLocalDateKey } from '@/lib/reservation/time'

const files = [
  {
    href: '/api/admin/exports/appointments',
    title: 'Tous les rendez-vous',
    detail: 'Avec les noms, les coordonnées et les prix',
  },
  {
    href: '/api/admin/exports/customers',
    title: 'Clients',
    detail: 'Coordonnées, notes, nombre de rendez-vous',
  },
  {
    href: '/api/admin/exports/packages',
    title: 'Forfaits vendus',
    detail: 'À qui, combien de séances, jusqu’à quand',
  },
  {
    href: '/api/admin/exports/package-sessions',
    title: 'Séances de forfait',
    detail: 'Chaque séance prise, comptée ou redonnée',
  },
  {
    href: '/api/admin/exports/catalog',
    title: 'Prestations',
    detail: 'Prix, durées et groupes',
  },
] as const

/**
 * Un téléchargement qui échoue revient sur cette page : le texte brut d'une
 * page blanche ne disait ni ce qui s'était passé ni quoi faire.
 */
const describeExportFailure = (reason: string | null): string | null => {
  if (!reason) return null
  if (reason === 'periode')
    return 'La première date doit venir avant la deuxième. Corrigez-les, puis réessayez.'
  if (reason === 'statut' || reason === 'introuvable')
    return 'Ce fichier n’existe pas. Choisissez-en un dans la liste.'
  return 'Le fichier n’a pas pu être préparé. Réessayez dans un instant ; si cela recommence, prévenez Noé.'
}

const DataScreen = () => {
  const [searchParams] = useSearchParams()
  const failure = describeExportFailure(searchParams.get('export'))
  const year = getLocalDateKey(new Date()).slice(0, 4)

  return (
    <AdminPage>
      <AdminPageHeader
        backHref="/admin/settings"
        backLabel="Réglages"
        title="Fichiers et sauvegardes"
      />
      {failure ? <ErrorNote>{failure}</ErrorNote> : null}

      <AdminSection
        title="Relevé de l’année"
        description="Vos rendez-vous et les bons Realdeals, sans les coordonnées. Les montants viennent des prix affichés, pas de ce qui a été encaissé."
        className="mt-7"
      >
        <form
          action="/api/admin/exports/appointments"
          method="get"
          className="flex flex-wrap items-end gap-2"
        >
          <FormField controlId="export-year" label="Année" className="w-32">
            <input
              id="export-year"
              name="year"
              type="number"
              inputMode="numeric"
              min={1900}
              max={year}
              defaultValue={year}
              required
              className={formControlClass}
            />
          </FormField>
          <Button type="submit" size="lg">
            <Download className="size-4" /> Télécharger
          </Button>
        </form>
      </AdminSection>

      <AdminSection
        title="Autres fichiers"
        description="Ils s’ouvrent dans Excel ou Numbers, avec 10 000 lignes au maximum"
      >
        <ul className={rowListClass}>
          {files.map(file => (
            <li key={file.href}>
              <a href={file.href} className={actionRowClass}>
                <Download aria-hidden="true" />
                <span>
                  <span className="group-hover:underline">{file.title}</span>
                  <span className="block text-sm font-normal text-muted-foreground">
                    {file.detail}
                  </span>
                </span>
              </a>
            </li>
          ))}
          <li>
            <DisclosureRow
              icon={<Download aria-hidden="true" />}
              label="Une partie des rendez-vous"
            >
              <form
                action="/api/admin/exports/appointments"
                method="get"
                className="grid grid-cols-2 gap-4 pt-1 pb-6"
              >
                <FormField controlId="export-from" label="Du">
                  <input
                    id="export-from"
                    name="from"
                    type="date"
                    className={formControlClass}
                  />
                </FormField>
                <FormField controlId="export-to" label="Au">
                  <input
                    id="export-to"
                    name="to"
                    type="date"
                    className={formControlClass}
                  />
                </FormField>
                <FormField
                  controlId="export-status"
                  label="Lesquels"
                  className="col-span-2"
                >
                  <select
                    id="export-status"
                    name="status"
                    className={formControlClass}
                  >
                    <option value="">Tous</option>
                    <option value="CONFIRMED">Confirmés</option>
                    <option value="COMPLETED">Terminés</option>
                    <option value="CANCELLED">Annulés</option>
                    <option value="NO_SHOW">Absences notées</option>
                  </select>
                </FormField>
                <Button type="submit" size="lg" className="col-span-2">
                  Télécharger
                </Button>
              </form>
            </DisclosureRow>
          </li>
        </ul>
      </AdminSection>

      <AdminSection
        title="Sauvegardes"
        description="Une copie complète est faite chaque nuit et gardée quatorze jours. Si quelque chose a été effacé par erreur, prévenez Noé."
      />

      <AdminSection
        title="Effacer les coordonnées de quelqu’un"
        description="Seulement si la personne le demande. Son nom, son e-mail et son téléphone disparaissent pour toujours. Ses rendez-vous restent, sans nom."
      >
        <CustomerAnonymization />
      </AdminSection>
    </AdminPage>
  )
}

export default DataScreen
