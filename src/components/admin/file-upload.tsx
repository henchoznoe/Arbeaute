import { FileText } from 'lucide-react'
import { useId, useState } from 'react'
import { ErrorNote } from '@/components/reservation/wizard-parts'
import { Button } from '@/components/ui/button'
import { ConfirmDialog } from '@/components/ui/confirm-dialog'
import { Image } from '@/components/ui/image'
import { removeFile, uploadFile } from '@/lib/actions/catalog'
import { useRefresh } from '@/lib/api/refresh'

const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp']
const IMAGE_MAX_BYTES = 5 * 1024 * 1024
const PDF_MAX_BYTES = 10 * 1024 * 1024

/**
 * Photo d'une prestation, affiche d'un forfait ou formulaire de consentement.
 * Le fichier choisi part aussitôt vers l'API, qui prépare les variantes.
 */
export const FileUpload = ({
  endpoint,
  url,
  kind,
  name,
}: Readonly<{
  /** `/api/admin/services/:id/image`, accepte POST (envoi) et DELETE. */
  endpoint: string
  url: string | null
  kind: 'image' | 'pdf'
  /** Avec son article : « la photo », « l’affiche ». */
  name: string
}>) => {
  const router = useRefresh()
  const inputId = useId()
  const [pending, setPending] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const invalid =
    kind === 'pdf'
      ? 'Ce fichier ne convient pas. Il faut un PDF de 10 Mo au maximum.'
      : 'Ce fichier ne convient pas. Il faut une image JPEG, PNG ou WebP de 5 Mo au maximum.'

  const run = async (
    action: () => Promise<{ ok: boolean; message?: string }>,
  ) => {
    setPending(true)
    setError(null)
    const result = await action()
    setPending(false)
    if (result.ok) router.refresh()
    else setError(result.message ?? invalid)
  }

  const upload = async (file: File) => {
    const valid =
      kind === 'pdf'
        ? file.type === 'application/pdf' && file.size <= PDF_MAX_BYTES
        : IMAGE_TYPES.includes(file.type) && file.size <= IMAGE_MAX_BYTES
    if (!valid) {
      setError(invalid)
      return
    }
    await run(() => uploadFile(endpoint, file))
  }

  return (
    <>
      {url && kind === 'image' ? (
        <Image
          src={url}
          alt=""
          width={800}
          height={450}
          sizes="(min-width: 640px) 24rem, 90vw"
          className="mb-4 h-auto w-full max-w-sm rounded-lg"
        />
      ) : null}
      <div className="flex flex-wrap gap-2">
        {url && kind === 'pdf' ? (
          <Button asChild variant="outline">
            <a href={url} target="_blank" rel="noopener noreferrer">
              <FileText className="size-4" /> Ouvrir le PDF
            </a>
          </Button>
        ) : null}
        <Button
          asChild
          variant="outline"
          className="cursor-pointer focus-within:border-ring focus-within:ring-3 focus-within:ring-ring/40"
        >
          <label htmlFor={inputId}>
            <input
              id={inputId}
              type="file"
              accept={
                kind === 'pdf' ? 'application/pdf' : IMAGE_TYPES.join(',')
              }
              disabled={pending}
              onChange={event => {
                const file = event.target.files?.[0]
                event.target.value = ''
                if (file) void upload(file)
              }}
              className="sr-only"
            />
            {pending
              ? 'Un instant…'
              : url
                ? `Remplacer ${name}`
                : `Choisir ${name}`}
          </label>
        </Button>
        {url ? (
          <ConfirmDialog
            title={`Retirer ${name} ?`}
            description="Le site ne l’affichera plus."
            confirmLabel="Oui, retirer"
            cancelLabel="Non, garder"
            onConfirm={() => run(() => removeFile(endpoint))}
            pending={pending}
            trigger={
              <Button type="button" variant="destructive" disabled={pending}>
                Retirer
              </Button>
            }
          />
        ) : null}
      </div>
      {error ? <ErrorNote>{error}</ErrorNote> : null}
      <p className="mt-3 text-sm text-muted-foreground">
        {kind === 'pdf'
          ? 'Un PDF de 10 Mo au maximum'
          : 'Une image de 5 Mo au maximum'}
      </p>
    </>
  )
}
