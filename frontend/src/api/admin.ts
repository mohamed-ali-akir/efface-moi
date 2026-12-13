import { apiPath } from '../lib/basePath'
import type { AdminDashboard, Organization, UserRole } from '../types/api'
import { api } from './client'

/** Tableau de bord de la structure (admins seulement). */
export async function fetchAdminDashboard(): Promise<AdminDashboard> {
  const { data } = await api.get<AdminDashboard>('/admin/dashboard')
  return data
}

/** Lien de téléchargement de l'export CSV de l'activité (la session suffit : même domaine). */
export const activityCsvUrl = apiPath('/api/admin/dashboard/activity.csv')

export interface TeamMember {
  id: number
  name: string
  email: string
  role: UserRole
  active: boolean
  deactivated_at: string | null
  anonymized: boolean
}

export async function fetchTeam(): Promise<TeamMember[]> {
  const { data } = await api.get<TeamMember[]>('/admin/users')
  return data
}

/** Invitation par e-mail : le lien (valable 7 jours) n'est envoyé qu'au destinataire. */
export async function inviteMember(input: { email: string; role: UserRole }): Promise<void> {
  await api.post('/admin/invitations', input)
}

export async function setMemberActive(id: number, active: boolean): Promise<TeamMember> {
  const { data } = await api.post<TeamMember>(`/admin/users/${id}/${active ? 'reactivate' : 'deactivate'}`)
  return data
}

export async function setMemberRole(id: number, role: UserRole): Promise<TeamMember> {
  const { data } = await api.patch<TeamMember>(`/admin/users/${id}`, { role })
  return data
}

export interface VerifyContactInput {
  privacy_email: string | null
  privacy_form_url: string | null
  dpo_name: string | null
  contact_source_url: string
}

/** Contacts d'organismes saisis par les agents, en attente de vérification. */
export async function fetchPendingOrganizations(): Promise<Organization[]> {
  const { data } = await api.get<Organization[]>('/admin/organizations', { params: { status: 'pending' } })
  return data
}

export async function verifyOrganization(id: number, input: VerifyContactInput): Promise<Organization> {
  const { data } = await api.post<Organization>(`/admin/organizations/${id}/verify`, input)
  return data
}

export async function rejectOrganization(id: number): Promise<Organization> {
  const { data } = await api.post<Organization>(`/admin/organizations/${id}/reject`)
  return data
}
