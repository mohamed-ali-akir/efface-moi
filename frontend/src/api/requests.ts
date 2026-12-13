import type {
  Channel,
  Dashboard,
  DataType,
  ErasureRequest,
  ErasureRequestDetail,
  LegalGround,
  Paginated,
  ProcessingBasis,
  RequestKind,
  RequestStatus,
  ResponseOutcome,
  SendMethod,
} from '../types/api'
import { apiPath } from '../lib/basePath'
import { api } from './client'

export interface CreateRequestInput {
  url: string
  organization_id: number
  kind: RequestKind
  details?: string
  data_types: DataType[]
  self_published: boolean
  has_account: boolean
  processing_basis: ProcessingBasis
  marketing: boolean
  identity_block: boolean
  channel: Channel
  own_data_confirmed: boolean
  /** Mode structure : usager au nom duquel la demande est faite (mandat en vigueur exigé). */
  beneficiary_id?: number
}

export interface UpdateRequestInput {
  subject?: string
  body?: string
  data_types?: DataType[]
  legal_grounds?: LegalGround[]
  details?: string
  channel?: Channel
  regenerate_letter?: boolean
}

export async function fetchDashboard(): Promise<Dashboard> {
  const { data } = await api.get<Dashboard>('/dashboard')
  return data
}

/** Une page de 25 demandes, les plus récentes d'abord. */
export async function fetchRequests(status?: RequestStatus, page = 1): Promise<Paginated<ErasureRequest>> {
  const { data } = await api.get<Paginated<ErasureRequest>>('/requests', { params: status ? { status, page } : { page } })
  return data
}

export async function fetchRequest(id: number): Promise<ErasureRequestDetail> {
  const { data } = await api.get<ErasureRequestDetail>(`/requests/${id}`)
  return data
}

export async function createRequest(input: CreateRequestInput): Promise<ErasureRequestDetail> {
  const { data } = await api.post<ErasureRequestDetail>('/requests', input)
  return data
}

export async function updateRequest(id: number, input: UpdateRequestInput): Promise<ErasureRequestDetail> {
  const { data } = await api.patch<ErasureRequestDetail>(`/requests/${id}`, input)
  return data
}

export async function deleteRequest(id: number): Promise<void> {
  await api.delete(`/requests/${id}`)
}

/*
 * Actions de la machine à états : chacune renvoie la demande à jour.
 */

export async function sendRequest(id: number): Promise<ErasureRequestDetail> {
  const { data } = await api.post<ErasureRequestDetail>(`/requests/${id}/send`)
  return data
}

export async function markSent(id: number, sentAt: string, sendMethod: SendMethod): Promise<ErasureRequestDetail> {
  const { data } = await api.post<ErasureRequestDetail>(`/requests/${id}/mark-sent`, { sent_at: sentAt || null, send_method: sendMethod })
  return data
}

/** Courrier : date de l'accusé de réception, qui fait courir le délai d'un mois. */
export async function recordReception(id: number, receivedAt: string): Promise<ErasureRequestDetail> {
  const { data } = await api.post<ErasureRequestDetail>(`/requests/${id}/reception`, { received_at: receivedAt })
  return data
}

export async function sendReminder(id: number): Promise<ErasureRequestDetail> {
  const { data } = await api.post<ErasureRequestDetail>(`/requests/${id}/reminder`)
  return data
}

export async function recordResponse(id: number, outcome: ResponseOutcome, note: string): Promise<ErasureRequestDetail> {
  const { data } = await api.post<ErasureRequestDetail>(`/requests/${id}/responses`, { outcome, note: note || null })
  return data
}

export async function prepareComplaint(id: number): Promise<ErasureRequestDetail> {
  const { data } = await api.post<ErasureRequestDetail>(`/requests/${id}/complaint`)
  return data
}

export async function closeRequest(id: number): Promise<ErasureRequestDetail> {
  const { data } = await api.post<ErasureRequestDetail>(`/requests/${id}/close`)
  return data
}

/** Vérification immédiate de l'effacement (en arrière-plan : la page est relue par le serveur). */
export async function verifyRequest(id: number): Promise<ErasureRequestDetail> {
  const { data } = await api.post<ErasureRequestDetail>(`/requests/${id}/verify`)
  return data
}

/** Lien direct (téléchargement par le navigateur, pas par axios). */
export function complaintPdfUrl(id: number): string {
  return apiPath(`/api/requests/${id}/complaint.pdf`)
}
