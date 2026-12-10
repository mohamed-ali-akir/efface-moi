import { zodResolver } from '@hookform/resolvers/zod'
import { useForm } from 'react-hook-form'
import { Link, useLocation, useNavigate } from 'react-router'
import { Alert } from '../components/ui/Alert'
import { Button } from '../components/ui/Button'
import { InputField } from '../components/ui/Field'
import { useEnterDemo, useLogin } from '../features/auth/useAuth'
import { useIsDemo, useMeta } from '../features/meta/useMeta'
import { AuthLayout } from '../features/auth/AuthLayout'
import { applyServerErrors, errorMessage } from '../lib/errors'
import { loginSchema, type LoginValues } from '../lib/schemas'

export function LoginPage() {
  const navigate = useNavigate()
  const location = useLocation()
  // État transmis par la page précédente : page demandée avant la connexion, ou message de succès.
  const state = location.state as { from?: string; message?: string } | null
  const goBack = () => navigate(state?.from ?? '/', { replace: true })

  // Mode démo : pas de formulaire, un seul bouton qui connecte au compte fictif partagé (sans mot de passe).
  if (useIsDemo()) {
    return <DemoEntry onSuccess={goBack} />
  }

  return <LoginForm onSuccess={goBack} message={state?.message} />
}

function DemoEntry({ onSuccess }: { onSuccess: () => void }) {
  const demoMutation = useEnterDemo()

  return (
    <AuthLayout title="Démonstration" footer="L'inscription est désactivée dans la démo.">
      <div className="space-y-4 text-sm text-slate-700">
        <p>
          Découvrez l'application avec un compte fictif, sans inscription. Les données sont inventées, aucun e-mail
          n'est envoyé (les envois sont simulés) et tout est remis à zéro régulièrement.
        </p>
        {demoMutation.isError && <Alert tone="error">{errorMessage(demoMutation.error)}</Alert>}
        <Button className="w-full" loading={demoMutation.isPending} onClick={() => demoMutation.mutate(undefined, { onSuccess })}>
          Essayer la démo
        </Button>
      </div>
    </AuthLayout>
  )
}

function LoginForm({ onSuccess, message }: { onSuccess: () => void; message?: string }) {
  const loginMutation = useLogin()
  const meta = useMeta()
  // Tant que /api/meta n'a pas répondu, on garde le lien (comportement historique du mode particulier).
  const registrationOpen = meta.data?.registration_open ?? true

  /*
   * react-hook-form gère l'état du formulaire (valeurs, erreurs, envoi en cours)
   * sans re-rendre le composant à chaque frappe. register('email') branche un champ,
   * handleSubmit valide avec le schéma zod puis appelle onSubmit si tout est correct.
   */
  const {
    register,
    handleSubmit,
    setError,
    formState: { errors },
  } = useForm<LoginValues>({ resolver: zodResolver(loginSchema) })

  // Message d'ensemble seulement quand aucune erreur n'est sous un champ, comme à l'inscription :
  // sinon « Identifiants incorrects » restait en haut, en plus de la nouvelle erreur du champ.
  const serverError = loginMutation.isError && Object.keys(errors).length === 0

  const onSubmit = (values: LoginValues) =>
    loginMutation.mutate(values, {
      onSuccess,
      onError: (error) => applyServerErrors(error, setError),
    })

  return (
    <AuthLayout
      title="Connexion"
      footer={
        registrationOpen ? (
          <>Pas encore de compte ? <Link to="/register" className="font-semibold text-indigo-600 hover:underline">Créer un compte</Link></>
        ) : (
          meta.data?.mode === 'structure' && <>Pas encore de compte ? Demandez une invitation à un administrateur.</>
        )
      }
    >
      {/* noValidate : on laisse zod valider (messages en français), pas le navigateur. */}
      <form onSubmit={handleSubmit(onSubmit)} noValidate className="space-y-4">
        {message && !loginMutation.isError && <Alert tone="success">{message}</Alert>}
        {serverError && <Alert tone="error">{errorMessage(loginMutation.error)}</Alert>}
        <InputField label="Adresse e-mail" type="email" autoComplete="email" error={errors.email?.message} {...register('email')} />
        <InputField label="Mot de passe" type="password" autoComplete="current-password" error={errors.password?.message} {...register('password')} />
        <div className="text-right">
          <Link to="/forgot-password" className="text-sm text-indigo-600 hover:underline">
            Mot de passe oublié ?
          </Link>
        </div>
        <Button type="submit" loading={loginMutation.isPending} className="w-full">
          Se connecter
        </Button>
      </form>
    </AuthLayout>
  )
}
