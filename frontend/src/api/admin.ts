import { apiPath } from '../lib/basePath'
import type { AdminDashboard } from '../types/api'
import { api } from './client'

/** Tableau de bord de la structure (admins seulement). */
export async function fetchAdminDashboard(): Promise<AdminDashboard> {
  const { data } = await api.get<AdminDashboard>('/admin/dashboard')
  return data
}

/** Lien de téléchargement de l'export CSV de l'activité (la session suffit : même domaine). */
export const activityCsvUrl = apiPath('/api/admin/dashboard/activity.csv')
