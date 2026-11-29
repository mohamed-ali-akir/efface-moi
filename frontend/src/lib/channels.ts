import type { Organization } from '../types/api'

/**
 * Le canal Gmail n'est possible que si l'organisme a une adresse e-mail fiable (gmail_allowed, décidé
 * par l'API) et n'est pas un moteur de recherche.
 */
export function gmailPossible(organization: Organization): boolean {
  return organization.privacy_email !== null && organization.gmail_allowed && organization.category !== 'search_engine'
}

/** Adresse connue mais saisie par un autre utilisateur et jamais vérifiée : envoi manuel seulement. */
export function contactUntrusted(organization: Organization): boolean {
  return organization.privacy_email !== null && !organization.gmail_allowed
}
