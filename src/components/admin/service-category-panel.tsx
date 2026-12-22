import { type FormEvent, useState, useTransition } from 'react'
import { ErrorNote } from '@/components/reservation/wizard-parts'
import { Button } from '@/components/ui/button'
import { FormField, formControlClass } from '@/components/ui/form-field'
import { SidePanel } from '@/components/ui/side-panel'
import { saveCategory } from '@/lib/actions/catalog'
import { useRefresh } from '@/lib/api/refresh'

/**
 * La base garde une couleur par groupe et par soin, que plus aucun écran
 * n'affiche : elle repart telle quelle, sans être proposée.
 */
export const DEFAULT_CATALOG_COLOR = '#927b59'

/** Créer ou renommer un groupe, dans le panneau latéral. */
export const ServiceCategoryPanel = ({
  category,
}: Readonly<{
  category?: {
    id: string
    name: string
    description: string | null
    color: string
  }
}>) => {
  const [open, setOpen] = useState(false)
  const [pending, startTransition] = useTransition()
  const [error, setError] = useState<string | null>(null)
  const router = useRefresh()

  const submit = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    const formData = new FormData(event.currentTarget)
    startTransition(async () => {
      const result = await saveCategory(formData)
      if (!result.ok) {
        setError(result.message ?? null)
        return
      }
      setError(null)
      setOpen(false)
      router.refresh()
    })
  }

  return (
    <SidePanel
      open={open}
      onOpenChange={setOpen}
      title={category ? 'Modifier le groupe' : 'Nouveau groupe'}
      description={
        category
          ? undefined
          : 'Un groupe rassemble des soins qui vont ensemble, comme « Onglerie ».'
      }
      trigger={
        <Button variant="outline">
          {category ? 'Modifier le groupe' : 'Nouveau groupe'}
        </Button>
      }
    >
      <form onSubmit={submit} className="space-y-5">
        {category ? (
          <input type="hidden" name="id" value={category.id} />
        ) : null}
        <input
          type="hidden"
          name="color"
          value={category?.color ?? DEFAULT_CATALOG_COLOR}
        />
        <FormField controlId="category-name" label="Nom">
          <input
            id="category-name"
            name="name"
            required
            maxLength={100}
            defaultValue={category?.name ?? ''}
            className={formControlClass}
          />
        </FormField>
        <FormField
          controlId="category-description"
          label="Description"
          optional
          help="Une phrase, affichée sous le nom du groupe"
        >
          <input
            id="category-description"
            name="description"
            defaultValue={category?.description ?? ''}
            className={formControlClass}
          />
        </FormField>
        {error ? <ErrorNote>{error}</ErrorNote> : null}
        <Button type="submit" size="lg" disabled={pending} className="w-full">
          {pending
            ? 'Un instant…'
            : category
              ? 'Enregistrer'
              : 'Créer le groupe'}
        </Button>
      </form>
    </SidePanel>
  )
}
