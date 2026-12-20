import { ArchiveRestore, Database, Download } from 'lucide-react'
import { useSearchParams } from 'react-router'
import { AdminPage, AdminPageHeader } from '@/components/admin/admin-page'
import { CustomerAnonymization } from '@/components/admin/customer-anonymization'
import { DataExportPanel } from '@/components/admin/data-export-panel'
import { Button } from '@/components/ui/button'
import { FormField, formControlClass } from '@/components/ui/form-field'
import { getLocalDateKey } from '@/lib/reservation/time'

const exportColumnDocumentation = {
  appointments: [
    'Identifiant',
    'Statut et source',
    'Début et fin (Europe/Zurich)',
    'Prestation, prix et durée du rendez-vous, mention Realdeals',
    'Coordonnées utilisées lors de la réservation',
    'Commentaire et date de création',
  ],
  customers: [
    'Identifiant',
    'Coordonnées courantes normalisées',
    'Préférences et note interne',
    'Première et dernière activité connue',
    'Date d’anonymisation',
    'Nombre de rendez-vous liés',
  ],
  catalog: [
    'Catégorie et prestation',
    'Prix et durées',
    'Visibilité, réservation et archivage',
    'Ordres d’affichage',
  ],
  packages: [
    'Forfait, client et choix de paiement',
    'Nombre de séances et validité',
    'État et date de création',
  ],
  packageSessions: [
    'Forfait et rendez-vous lié',
    'Prestation, date et décision du crédit',
  ],
} as const

/**
 * La phrase à afficher quand un téléchargement n'a pas abouti.
 *
 * La route répondait par du texte brut — « Période invalide » en pleine page
 * blanche. `docs/vocabulaire.md` demande de dire ce qui s'est passé, puis quoi
 * faire : chaque cas nomme donc le geste qui débloque.
 */
const describeExportFailure = (reason: string | undefined): string | null => {
  if (!reason) return null
  if (reason === 'periode')
    return 'Les dates demandées ne forment pas une période valide. Vérifiez que la date de début précède celle de fin, puis relancez le téléchargement.'
  if (reason === 'statut')
    return 'Ce filtre de statut n’existe pas. Choisissez-en un dans la liste, puis relancez le téléchargement.'
  if (reason === 'introuvable')
    return 'Ce téléchargement n’existe pas. Repartez d’un des trois boutons ci-dessous.'
  return 'Le fichier n’a pas pu être préparé. Réessayez dans un instant ; si cela se reproduit, prévenez Noé.'
}

const statusLabels = {
  CONFIRMED: 'Confirmé',
  CANCELLED: 'Annulé',
  COMPLETED: 'Terminé',
  NO_SHOW: 'Absence',
} as const

const ExportColumns = ({
  columns,
}: Readonly<{ columns: readonly string[] }>) => (
  <ul className="mt-3 min-w-0 space-y-1 text-xs leading-relaxed text-muted-foreground">
    {columns.map(column => (
      <li key={column} className="break-words">
        • {column}
      </li>
    ))}
  </ul>
)

const DataScreen = () => {
  const [searchParams] = useSearchParams()
  const failure = describeExportFailure(searchParams.get('export') ?? undefined)
  const year = getLocalDateKey(new Date()).slice(0, 4)

  return (
    <AdminPage className="overflow-x-hidden">
      <AdminPageHeader
        backHref="/admin/settings"
        backLabel="Réglages"
        eyebrow="Arbeauté"
        title="Données et confidentialité"
        icon={Database}
        description="Téléchargez vos données, effacez des coordonnées ou vérifiez vos sauvegardes."
      />

      {/* Un téléchargement qui échoue revient ici : le texte brut d'une page
          blanche ne disait ni ce qui s'était passé ni quoi faire. */}
      {failure ? (
        <p
          role="alert"
          className="mt-6 rounded-2xl border border-warning-accent bg-warning-subtle p-4 text-sm leading-relaxed text-warning-strong"
        >
          {failure}
        </p>
      ) : null}

      <section className="mt-6" aria-labelledby="exports-title">
        <div className="flex items-center gap-3">
          <span className="grid size-11 place-items-center rounded-2xl bg-primary/10 text-primary">
            <Download className="size-5" />
          </span>
          <div>
            <h2 id="exports-title" className="text-xl font-semibold">
              Télécharger vos données
            </h2>
            <p className="text-sm text-muted-foreground">
              Des fichiers qui s’ouvrent dans Excel ou Numbers. Les exports
              détaillés sont limités à 10 000 lignes par fichier.
            </p>
          </div>
        </div>

        <div className="mt-5 grid gap-4 lg:grid-cols-3">
          <article className="flex min-w-0 flex-col rounded-3xl border bg-card p-5 shadow-sm">
            <h3 className="font-semibold">Rendez-vous</h3>
            <ExportColumns columns={exportColumnDocumentation.appointments} />
            <form
              action="/api/admin/exports/appointments"
              method="get"
              className="my-4 space-y-2 border-y py-4"
            >
              <FormField controlId="export-year" label="Année du relevé">
                <input
                  id="export-year"
                  name="year"
                  type="number"
                  min={1900}
                  max={year}
                  defaultValue={year}
                  required
                  className={formControlClass}
                />
              </FormField>
              <p className="text-xs text-muted-foreground">
                Rendez-vous et bons Realdeals, sans coordonnées. Les montants
                affichés ne sont pas des encaissements.
              </p>
              <Button type="submit" className="w-full">
                Télécharger cette année
              </Button>
            </form>
            <div className="mt-auto grid gap-2 pt-4">
              <Button asChild>
                <a href="/api/admin/exports/appointments">
                  Télécharger les rendez-vous
                </a>
              </Button>
              <DataExportPanel
                statusOptions={(
                  Object.keys(statusLabels) as Array<keyof typeof statusLabels>
                ).map(status => ({
                  value: status,
                  label: statusLabels[status],
                }))}
              />
            </div>
          </article>
          <article className="flex min-w-0 flex-col rounded-3xl border bg-card p-5 shadow-sm">
            <h3 className="font-semibold">Forfaits ouverts</h3>
            <ExportColumns columns={exportColumnDocumentation.packages} />
            <Button asChild className="mt-auto w-full">
              <a href="/api/admin/exports/packages">Télécharger les forfaits</a>
            </Button>
          </article>
          <article className="flex min-w-0 flex-col rounded-3xl border bg-card p-5 shadow-sm">
            <h3 className="font-semibold">Séances de forfait</h3>
            <ExportColumns
              columns={exportColumnDocumentation.packageSessions}
            />
            <Button asChild className="mt-auto w-full">
              <a href="/api/admin/exports/package-sessions">
                Télécharger les séances
              </a>
            </Button>
          </article>

          <article className="flex min-w-0 flex-col rounded-3xl border bg-card p-5 shadow-sm">
            <h3 className="font-semibold">Clients</h3>
            <ExportColumns columns={exportColumnDocumentation.customers} />
            <Button asChild className="mt-auto w-full">
              <a href="/api/admin/exports/customers">Télécharger les clients</a>
            </Button>
          </article>

          <article className="flex min-w-0 flex-col rounded-3xl border bg-card p-5 shadow-sm">
            <h3 className="font-semibold">Catalogue</h3>
            <ExportColumns columns={exportColumnDocumentation.catalog} />
            <Button asChild className="mt-auto w-full">
              <a href="/api/admin/exports/catalog">Télécharger le catalogue</a>
            </Button>
          </article>
        </div>
      </section>

      <div className="mt-6 grid gap-5 lg:grid-cols-[1.4fr_0.6fr]">
        <CustomerAnonymization />
        <section className="rounded-3xl border bg-card p-5 shadow-sm sm:p-6">
          <span className="grid size-11 place-items-center rounded-2xl bg-primary/10 text-primary">
            <ArchiveRestore className="size-5" />
          </span>
          <h2 className="mt-4 text-xl font-semibold">Sauvegardes</h2>
          <p className="mt-2 text-sm leading-relaxed text-muted-foreground">
            Chaque nuit, une copie complète des rendez-vous, des clients et du
            catalogue est faite sur l’hébergement et gardée quatorze jours, en
            plus des sauvegardes de Hostinger. Vous n’avez rien à faire.
          </p>
          <p className="mt-3 text-xs text-muted-foreground">
            Pour retrouver une donnée effacée par erreur, prévenez Noé : il
            restaure la copie d’une nuit dans une base à part, jamais dans le
            site en service.
          </p>
        </section>
      </div>
    </AdminPage>
  )
}

export default DataScreen
