import { Navigate, Outlet, useLocation } from 'react-router'
import { Alert } from '../../components/ui/Alert'
import { Button } from '../../components/ui/Button'
import { Spinner } from '../../components/ui/Spinner'
import { errorMessage } from '../../lib/errors'
import { useUser } from './useAuth'

/**
 * Protège les pages privées : pendant le chargement on attend, sans utilisateur
 * on redirige vers /login (en mémorisant la page demandée), sinon on affiche la page enfant (<Outlet />).
 */
export function RequireAuth() {
  const { data: user, isPending, isError, error, refetch, isFetching } = useUser()
  const location = useLocation()

  if (isPending) return <Spinner />
  // Serveur ou réseau en panne (pas un 401) : l'utilisateur est peut-être encore connecté.
  // L'envoyer vers /login le déconnectait en apparence à la moindre erreur passagère.
  // Seulement sans réponse précédente : une relecture en échec ne masque pas l'appli déjà affichée.
  if (isError && user === undefined) return <SessionError error={error} retry={() => void refetch()} retrying={isFetching} />
  // Page demandée avec ses paramètres (?verified=1, ?url=…) : sans eux, ils étaient perdus après la connexion.
  if (!user) return <Navigate to="/login" replace state={{ from: location.pathname + location.search }} />

  return <Outlet />
}

/** Session impossible à vérifier (erreur serveur ou réseau) : message et nouvel essai. */
export function SessionError({ error, retry, retrying }: { error: unknown; retry: () => void; retrying: boolean }) {
  return (
    <div className="mx-auto max-w-md space-y-3 px-4 py-12">
      <Alert tone="error" title="Impossible de vérifier votre session">
        {errorMessage(error)}
      </Alert>
      <Button variant="secondary" loading={retrying} onClick={retry}>
        Réessayer
      </Button>
    </div>
  )
}

/** Pages de connexion / inscription : inutiles si on est déjà connecté. */
export function GuestOnly() {
  const { data: user, isPending } = useUser()

  if (isPending) return <Spinner />
  if (user) return <Navigate to="/" replace />

  return <Outlet />
}
