import { zodResolver } from '@hookform/resolvers/zod'
import { useQuery } from '@tanstack/react-query'
import { isAxiosError } from 'axios'
import { useForm } from 'react-hook-form'
import { Link, useNavigate, useParams } from 'react-router'
import { fetchInvitation } from '../api/auth'
import { Alert } from '../components/ui/Alert'
import { Button } from '../components/ui/Button'
import { InputField } from '../components/ui/Field'
import { Spinner } from '../components/ui/Spinner'
import { AuthLayout } from '../features/auth/AuthLayout'
import { useAcceptInvitation } from '../features/auth/useAuth'
import { applyServerErrors, errorMessage } from '../lib/errors'
import { formatDate } from '../lib/dates'
import { invitationSchema, type InvitationValues } from '../lib/schemas'

const ROLE_LABELS = { admin: 'administrateur', agent: 'agent' } as const

/** Page ouverte depuis le lien d'invitation reçu par e-mail : /invitations/{token}. */
export function InvitationPage() {
  const { token = '' } = useParams()
  const navigate = useNavigate()
  const invitation = useQuery({ queryKey: ['invitation', token], queryFn: () => fetchInvitation(token), retry: false })
  const accept = useAcceptInvitation(token)
  const {
    register,
    handleSubmit,
    setError,
    formState: { errors },
  } = useForm<InvitationValues>({ resolver: zodResolver(invitationSchema) })

  const footer = <Link to="/login" className="font-semibold text-indigo-600 hover:underline">J'ai déjà un compte</Link>

  if (invitation.isPending) {
    return (
      <AuthLayout title="Invitation" footer={footer}>
        <Spinner />
      </AuthLayout>
    )
  }

  if (invitation.isError) {
    const expired = isAxiosError(invitation.error) && invitation.error.response?.status === 410
    return (
      <AuthLayout title="Invitation indisponible" footer={footer}>
        <Alert tone="error">
          {expired
            ? 'Cette invitation a expiré. Demandez-en une nouvelle à un administrateur de votre structure.'
            : 'Ce lien d\'invitation est inconnu ou a déjà servi.'}
        </Alert>
      </AuthLayout>
    )
  }

  const onSubmit = (values: InvitationValues) =>
    accept.mutate(values, {
      onSuccess: () => navigate('/', { replace: true }),
      onError: (error) => applyServerErrors(error, setError),
    })

  return (
    <AuthLayout title="Rejoindre l'équipe" footer={footer}>
      <form onSubmit={handleSubmit(onSubmit)} noValidate className="space-y-4">
        <p className="text-sm text-slate-600">
          Compte {ROLE_LABELS[invitation.data.role]} pour <strong>{invitation.data.email}</strong>. Lien valable jusqu'au{' '}
          {formatDate(invitation.data.expires_at)}.
        </p>
        {accept.isError && !errors.password && <Alert tone="error">{errorMessage(accept.error)}</Alert>}
        <InputField label="Prénom" autoComplete="given-name" error={errors.first_name?.message} {...register('first_name')} />
        <InputField label="Nom" autoComplete="family-name" error={errors.last_name?.message} {...register('last_name')} />
        <InputField label="Mot de passe" type="password" autoComplete="new-password" hint="10 caractères minimum." error={errors.password?.message} {...register('password')} />
        <InputField label="Confirmer le mot de passe" type="password" autoComplete="new-password" error={errors.password_confirmation?.message} {...register('password_confirmation')} />
        <Button type="submit" loading={accept.isPending} className="w-full">
          Créer mon compte
        </Button>
      </form>
    </AuthLayout>
  )
}
