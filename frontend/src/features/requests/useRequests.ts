import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import {
  closeRequest,
  createRequest,
  deleteRequest,
  fetchDashboard,
  fetchRequest,
  fetchRequests,
  markSent,
  prepareComplaint,
  recordReception,
  recordResponse,
  sendReminder,
  sendRequest,
  updateRequest,
  verifyRequest,
  type CreateRequestInput,
  type UpdateRequestInput,
} from '../../api/requests'
import type { ErasureRequestDetail, RequestStatus, ResponseOutcome, SendMethod } from '../../types/api'

/*
 * Clés de cache hiérarchiques : invalider ['requests'] rafraîchit d'un coup
 * la liste, les listes filtrées et chaque détail (['requests', 'detail', 12]…).
 */
export const requestKeys = {
  all: ['requests'] as const,
  list: (status?: RequestStatus) => ['requests', 'list', status ?? 'all'] as const,
  detail: (id: number) => ['requests', 'detail', id] as const,
  dashboard: ['requests', 'dashboard'] as const,
}

export function useDashboard() {
  return useQuery({ queryKey: requestKeys.dashboard, queryFn: fetchDashboard })
}

/**
 * Liste paginée côté serveur : useInfiniteQuery garde les pages déjà chargées
 * et fetchNextPage() ajoute la suivante (bouton « Afficher plus »).
 */
export function useRequests(status?: RequestStatus) {
  return useInfiniteQuery({
    queryKey: requestKeys.list(status),
    queryFn: ({ pageParam }) => fetchRequests(status, pageParam),
    initialPageParam: 1,
    getNextPageParam: (last) => (last.meta.current_page < last.meta.last_page ? last.meta.current_page + 1 : undefined),
  })
}

/**
 * @param keepPolling condition de rafraîchissement : tant qu'elle est vraie, la demande est relue toutes
 *   les 2 s (envoi Gmail ou vérification en cours dans le worker). Sans condition : aucun rafraîchissement.
 */
export function useRequest(id: number, keepPolling?: (request: ErasureRequestDetail) => boolean) {
  return useQuery({
    queryKey: requestKeys.detail(id),
    queryFn: () => fetchRequest(id),
    refetchInterval: (query) => {
      const request = query.state.data
      return request !== undefined && keepPolling?.(request) ? 2000 : false
    },
  })
}

export function useCreateRequest() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: (input: CreateRequestInput) => createRequest(input),
    onSuccess: (request) => {
      queryClient.setQueryData(requestKeys.detail(request.id), request)
      queryClient.invalidateQueries({ queryKey: requestKeys.all })
    },
  })
}

/**
 * Toutes les mutations sur une demande existante renvoient la demande à jour :
 * on la range dans le cache du détail, et on invalide les listes et le tableau de bord.
 */
function useRequestMutation<TVariables>(id: number, mutationFn: (variables: TVariables) => Promise<ErasureRequestDetail>) {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn,
    onSuccess: (request) => {
      queryClient.setQueryData(requestKeys.detail(id), request)
      queryClient.invalidateQueries({ queryKey: ['requests', 'list'] })
      queryClient.invalidateQueries({ queryKey: requestKeys.dashboard })
    },
  })
}

export function useUpdateRequest(id: number) {
  return useRequestMutation(id, (input: UpdateRequestInput) => updateRequest(id, input))
}

export function useSendRequest(id: number) {
  return useRequestMutation(id, () => sendRequest(id))
}

export function useMarkSent(id: number) {
  return useRequestMutation(id, ({ sentAt, sendMethod }: { sentAt: string; sendMethod: SendMethod }) => markSent(id, sentAt, sendMethod))
}

export function useRecordReception(id: number) {
  return useRequestMutation(id, (receivedAt: string) => recordReception(id, receivedAt))
}

export function useSendReminder(id: number) {
  return useRequestMutation(id, () => sendReminder(id))
}

export function useRecordResponse(id: number) {
  return useRequestMutation(id, ({ outcome, note }: { outcome: ResponseOutcome; note: string }) => recordResponse(id, outcome, note))
}

export function usePrepareComplaint(id: number) {
  return useRequestMutation(id, () => prepareComplaint(id))
}

export function useVerifyRequest(id: number) {
  return useRequestMutation(id, () => verifyRequest(id))
}

export function useCloseRequest(id: number) {
  return useRequestMutation(id, () => closeRequest(id))
}

export function useDeleteRequest(id: number) {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: () => deleteRequest(id),
    onSuccess: () => {
      queryClient.removeQueries({ queryKey: requestKeys.detail(id) })
      queryClient.invalidateQueries({ queryKey: requestKeys.all })
    },
  })
}
