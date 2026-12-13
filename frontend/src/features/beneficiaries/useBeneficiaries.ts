import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import {
  createBeneficiary,
  deleteBeneficiary,
  fetchBeneficiaries,
  fetchBeneficiary,
  revokeMandate,
  updateBeneficiary,
  uploadMandate,
  type BeneficiaryInput,
  type MandateInput,
} from '../../api/beneficiaries'

export const beneficiaryKeys = {
  all: ['beneficiaries'] as const,
  detail: (id: number) => ['beneficiaries', id] as const,
}

export function useBeneficiaries(enabled = true) {
  return useQuery({ queryKey: beneficiaryKeys.all, queryFn: fetchBeneficiaries, enabled })
}

export function useBeneficiary(id: number) {
  return useQuery({ queryKey: beneficiaryKeys.detail(id), queryFn: () => fetchBeneficiary(id) })
}

/** Après chaque changement : la liste et le dossier sont relus (état du mandat, nom affiché). */
function useInvalidate() {
  const queryClient = useQueryClient()
  return () => queryClient.invalidateQueries({ queryKey: beneficiaryKeys.all })
}

export function useCreateBeneficiary() {
  const invalidate = useInvalidate()
  return useMutation({ mutationFn: (input: BeneficiaryInput) => createBeneficiary(input), onSuccess: invalidate })
}

export function useUpdateBeneficiary(id: number) {
  const invalidate = useInvalidate()
  return useMutation({ mutationFn: (input: BeneficiaryInput) => updateBeneficiary(id, input), onSuccess: invalidate })
}

export function useDeleteBeneficiary() {
  const invalidate = useInvalidate()
  return useMutation({ mutationFn: (id: number) => deleteBeneficiary(id), onSuccess: invalidate })
}

export function useUploadMandate(beneficiaryId: number) {
  const invalidate = useInvalidate()
  return useMutation({ mutationFn: (input: MandateInput) => uploadMandate(beneficiaryId, input), onSuccess: invalidate })
}

export function useRevokeMandate(beneficiaryId: number) {
  const invalidate = useInvalidate()
  return useMutation({ mutationFn: (mandateId: number) => revokeMandate(beneficiaryId, mandateId), onSuccess: invalidate })
}
