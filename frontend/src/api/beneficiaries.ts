import { apiPath } from '../lib/basePath'
import type { Beneficiary, Mandate } from '../types/api'
import { api } from './client'

export interface BeneficiaryInput {
  first_name: string
  last_name: string
  email: string | null
  postal_address: string | null
  phone: string | null
}

export interface MandateInput {
  file: File
  signed_on: string
  expires_on: string
}

export async function fetchBeneficiaries(): Promise<Beneficiary[]> {
  const { data } = await api.get<Beneficiary[]>('/beneficiaries')
  return data
}

export async function fetchBeneficiary(id: number): Promise<Beneficiary> {
  const { data } = await api.get<Beneficiary>(`/beneficiaries/${id}`)
  return data
}

export async function createBeneficiary(input: BeneficiaryInput): Promise<Beneficiary> {
  const { data } = await api.post<Beneficiary>('/beneficiaries', input)
  return data
}

export async function updateBeneficiary(id: number, input: BeneficiaryInput): Promise<Beneficiary> {
  const { data } = await api.patch<Beneficiary>(`/beneficiaries/${id}`, input)
  return data
}

export async function deleteBeneficiary(id: number): Promise<void> {
  await api.delete(`/beneficiaries/${id}`)
}

/** Téléversement du PDF signé : multipart, le navigateur fixe lui-même l'en-tête Content-Type. */
export async function uploadMandate(beneficiaryId: number, input: MandateInput): Promise<Mandate> {
  const form = new FormData()
  form.append('file', input.file)
  form.append('signed_on', input.signed_on)
  form.append('expires_on', input.expires_on)
  const { data } = await api.post<Mandate>(`/beneficiaries/${beneficiaryId}/mandates`, form)
  return data
}

export async function revokeMandate(beneficiaryId: number, mandateId: number): Promise<Mandate> {
  const { data } = await api.post<Mandate>(`/beneficiaries/${beneficiaryId}/mandates/${mandateId}/revoke`)
  return data
}

/** Lien de téléchargement (cookie de session envoyé par le navigateur ; consultation journalisée côté serveur). */
export function mandateUrl(beneficiaryId: number, mandateId: number): string {
  return apiPath(`/api/beneficiaries/${beneficiaryId}/mandates/${mandateId}`)
}

export function beneficiaryExportUrl(beneficiaryId: number): string {
  return apiPath(`/api/beneficiaries/${beneficiaryId}/export`)
}
