import { FileText, ImagePlus, LoaderCircle, Trash2 } from 'lucide-react'
import { useState } from 'react'
import { Button } from '@/components/ui/button'
import { Image } from '@/components/ui/image'
import { removeFile, uploadFile } from '@/lib/actions/catalog'
import { useRefresh } from '@/lib/api/refresh'

const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp']
const IMAGE_MAX_BYTES = 5 * 1024 * 1024
const PDF_MAX_BYTES = 10 * 1024 * 1024

/**
 * Photo d'une prestation, affiche d'un forfait ou formulaire de consentement :
 * remplace les trois composants d'envoi vers Vercel Blob. Le fichier part en
 * multipart vers l'API, qui prépare les variantes et nomme le fichier en base.
 */
export const FileUpload = ({
  endpoint,
  url,
  kind,
  title,
  description,
  removeLabel,
}: Readonly<{
  /** `/api/admin/services/:id/image`, accepte POST (envoi) et DELETE. */
  endpoint: string
  url: string | null
  kind: 'image' | 'pdf'
  title: string
  description?: string
  removeLabel: string
}>) => {
  const router = useRefresh()
  const [pending, setPending] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const invalid =
    kind === 'pdf'
      ? 'Choisissez un fichier PDF de maximum 10 Mo.'
      : 'Choisissez une image JPEG, PNG ou WebP de maximum 5 Mo.'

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

  const upload = async (formData: FormData) => {
    const file = formData.get('file')
    if (!(file instanceof File) || file.size === 0) return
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
    <section className="rounded-3xl border bg-card p-5 shadow-sm sm:p-6">
      <h2 className="font-semibold">{title}</h2>
      {description ? (
        <p className="mt-1 text-sm text-muted-foreground">{description}</p>
      ) : null}

      {kind === 'image' ? (
        url ? (
          <Image
            src={url}
            alt="Aperçu"
            width={800}
            height={450}
            sizes="(min-width: 1280px) 30vw, 90vw"
            className="mt-4 h-auto w-full max-w-xl rounded-xl"
          />
        ) : (
          <div className="mt-4 flex aspect-video w-full max-w-xl items-center justify-center rounded-xl bg-muted text-muted-foreground">
            Aucune image
          </div>
        )
      ) : url ? (
        <Button asChild variant="outline" className="mt-4">
          <a href={url} target="_blank" rel="noopener noreferrer">
            <FileText className="size-4 text-destructive" />
            Voir le formulaire actuel (PDF)
          </a>
        </Button>
      ) : (
        <p className="mt-4 rounded-xl bg-muted p-4 text-sm text-muted-foreground">
          Aucun formulaire pour cette prestation.
        </p>
      )}

      <form action={upload} className="mt-4 flex flex-wrap gap-3">
        <input
          type="file"
          name="file"
          accept={kind === 'pdf' ? 'application/pdf' : IMAGE_TYPES.join(',')}
          required
          className="max-w-full text-sm"
        />
        <Button type="submit" disabled={pending}>
          {pending ? (
            <LoaderCircle className="size-4 animate-spin" />
          ) : (
            <ImagePlus className="size-4" />
          )}
          {url ? 'Remplacer' : 'Envoyer'}
        </Button>
      </form>

      {url ? (
        <Button
          type="button"
          variant="destructive"
          size="sm"
          disabled={pending}
          onClick={() => run(() => removeFile(endpoint))}
          className="mt-3"
        >
          <Trash2 className="size-4" />
          {removeLabel}
        </Button>
      ) : null}
      {error ? (
        <p role="alert" className="mt-3 text-sm text-destructive">
          {error}
        </p>
      ) : null}
      <p className="mt-3 text-xs text-muted-foreground">
        {kind === 'pdf'
          ? 'PDF uniquement, maximum 10 Mo.'
          : 'JPEG, PNG ou WebP, maximum 5 Mo.'}
      </p>
    </section>
  )
}
