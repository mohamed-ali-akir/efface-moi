import { useMutation, useQuery, useQueryClient, type QueryClient } from '@tanstack/react-query'
import {
  acceptInvitation,
  enterDemo,
  fetchUser,
  login,
  logout,
  register,
  resendVerificationEmail,
  type AcceptInvitationInput,
  type LoginInput,
  type RegisterInput,
} from '../../api/auth'
import type { User } from '../../types/api'

/*
 * TanStack Query en deux mots :
 * - useQuery LIT des données serveur. Il les met en cache sous une "clé" (ici ['user']) :
 *   tous les composants qui appellent useUser() partagent la même donnée et une seule requête HTTP.
 *   Il fournit isPending / error / data, sans useState ni useEffect à écrire soi-même.
 * - useMutation MODIFIE des données serveur (POST, PUT, DELETE). En cas de succès,
 *   on met à jour ou on invalide le cache pour que l'écran se rafraîchisse.
 */

export const USER_KEY = ['user'] as const

export function useUser() {
  return useQuery({
    queryKey: USER_KEY,
    queryFn: fetchUser,
    staleTime: 5 * 60 * 1000, // considéré "frais" 5 min : pas de nouvelle requête à chaque page
    retry: false,
  })
}

/*
 * mutationFn est enveloppée dans une fonction fléchée : TanStack Query passe un 2e argument
 * (son contexte) qu'on ne veut pas transmettre aux fonctions d'API.
 */
/**
 * Nouvelle session : on vide d'abord TOUT le cache, puis on y place l'utilisateur renvoyé par l'API.
 * Après une session expirée (sans déconnexion), le cache gardait les demandes, le profil et les
 * recherches guidées (avec le nom) du compte précédent : un autre compte les voyait un instant.
 */
function startSession(queryClient: QueryClient, user: User) {
  queryClient.clear()
  queryClient.setQueryData(USER_KEY, user)
}

export function useLogin() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: (input: LoginInput) => login(input),
    onSuccess: (user) => startSession(queryClient, user),
  })
}

export function useEnterDemo() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: () => enterDemo(),
    onSuccess: (user) => startSession(queryClient, user),
  })
}

export function useRegister() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: (input: RegisterInput) => register(input),
    onSuccess: (user) => startSession(queryClient, user),
  })
}

export function useLogout() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: () => logout(),
    onSuccess: () => {
      // On vide TOUT le cache : les données du compte précédent ne doivent pas rester en mémoire.
      queryClient.clear()
      queryClient.setQueryData(USER_KEY, null)
    },
  })
}

export function useResendVerification() {
  return useMutation({ mutationFn: () => resendVerificationEmail() })
}

export function useAcceptInvitation(token: string) {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: (input: AcceptInvitationInput) => acceptInvitation(token, input),
    onSuccess: (user) => startSession(queryClient, user),
  })
}
