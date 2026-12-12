import type { LegalDocuments } from '../types/api'
import { api } from './client'

/** Mentions légales et confidentialité de l'instance (mode structure seulement : 404 sinon). */
export async function fetchLegal(): Promise<LegalDocuments> {
  const { data } = await api.get<LegalDocuments>('/legal')
  return data
}
