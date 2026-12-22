import { useState } from 'react'
import { useNavigate } from 'react-router'
import { Notice } from '@/components/admin/admin-page'
import { FormField, formControlClass } from '@/components/ui/form-field'
import { Link } from '@/components/ui/link'
import { MAIN_CONTENT_ID } from '@/components/ui/skip-link'
import { SubmitButton } from '@/components/ui/submit-button'
import { loginAdmin } from '@/lib/actions/admin'

const AdminLoginPage = () => {
  const navigate = useNavigate()
  const [error, setError] = useState(false)

  const signIn = async (formData: FormData) => {
    const password = formData.get('password')
    const result = await loginAdmin(
      typeof password === 'string' ? password : '',
    )
    if (!result.ok) {
      setError(true)
      return
    }
    navigate('/admin', { replace: true })
  }

  return (
    <main
      id={MAIN_CONTENT_ID}
      className="mx-auto flex min-h-screen max-w-sm flex-col justify-center px-5 py-16"
    >
      <h1 className="font-heading text-title">L’agenda de l’institut</h1>
      <form action={signIn} className="mt-8 space-y-5">
        <FormField controlId="password" label="Votre mot de passe">
          <input
            id="password"
            name="password"
            type="password"
            autoComplete="current-password"
            required
            className={formControlClass}
          />
        </FormField>
        {error ? (
          <Notice tone="danger">
            Connexion impossible. Vérifiez le mot de passe. Après cinq essais,
            il faut attendre un quart d’heure.
          </Notice>
        ) : null}
        <SubmitButton pendingLabel="Un instant…" size="lg" className="w-full">
          Se connecter
        </SubmitButton>
      </form>
      <Link
        href="/"
        className="mt-6 inline-flex min-h-11 items-center self-start text-muted-foreground underline underline-offset-4 hover:text-foreground"
      >
        Aller au site
      </Link>
    </main>
  )
}

export default AdminLoginPage
