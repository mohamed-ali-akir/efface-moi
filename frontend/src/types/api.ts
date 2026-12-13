/*
 * Types qui reflètent les API Resources Laravel (backend/app/Http/Resources).
 * Si une Resource change côté back, ce fichier doit changer aussi :
 * TypeScript signalera alors tous les endroits du front à adapter.
 */

export type RequestStatus = 'draft' | 'sent' | 'extended' | 'accepted' | 'refused' | 'overdue' | 'complaint' | 'closed'

export type Channel = 'gmail' | 'manual'

export type DataType = 'name' | 'email' | 'phone' | 'postal_address' | 'photo' | 'birth_date' | 'employer' | 'other'

export type LegalGround =
  | 'art17_1_a'
  | 'art17_1_b'
  | 'art17_1_c'
  | 'art17_1_c_prospection'
  | 'art17_1_d'
  | 'art17_1_e'
  | 'art17_1_f'

/** Base légale du traitement déclarée par l'utilisateur (art. 6.1) : elle décide des motifs de la lettre. */
export type ProcessingBasis = 'consent' | 'contract' | 'legal_obligation' | 'public_interest' | 'legitimate_interest' | 'unknown'

/** Moyen d'envoi : e-mail et formulaire sont reçus le jour même, un courrier à la date de l'accusé. */
export type SendMethod = 'email' | 'form' | 'post'

export type OrganizationCategory =
  | 'directory'
  | 'people_search'
  | 'social_network'
  | 'forum'
  | 'press'
  | 'legal_registry'
  | 'search_engine'
  | 'other'

export type EventType =
  | 'created'
  | 'sent'
  | 'send_failed'
  | 'reminder_sent'
  | 'extended'
  | 'response_accepted'
  | 'response_refused'
  | 'overdue'
  | 'complaint_generated'
  | 'closed'
  | 'erasure_verified'
  | 'erasure_still_present'
  | 'verification_impossible'
  | 'reception_recorded'
  | 'reception_reminder'
  | 'alert_failed'

/** Droit exercé (V2) : la V1 ne gérait que l'effacement. */
export type RequestKind = 'erasure' | 'access' | 'rectification' | 'restriction'

/** Vérification que les données ont disparu après un effacement accepté. */
export type VerificationStatus = 'pending' | 'cleared' | 'still_present' | 'unverifiable'

export type CheckOutcome = 'gone' | 'absent' | 'present' | 'unreachable' | 'blocked'

/** Actions proposées par le back selon le statut (ErasureRequest::availableActions()). */
export type RequestAction =
  | 'edit'
  | 'send'
  | 'mark_sent'
  | 'record_reception'
  | 'reminder'
  | 'respond'
  | 'complaint'
  | 'close'
  | 'download_complaint'
  | 'verify'
  | 'delete'

export type ResponseOutcome = 'accepted' | 'refused' | 'extended'

export interface User {
  id: number
  name: string
  email: string
  email_verified: boolean
  /** Rôle dans l'instance (mode structure) ; « agent » en mode particulier. */
  role: UserRole
  google_email: string | null
}

export interface Profile {
  first_name: string
  last_name: string
  postal_address: string | null
  phone: string | null
  auto_scan: boolean
}

export interface Organization {
  id: number
  name: string
  domain: string
  category: OrganizationCategory
  category_label: string
  privacy_email: string | null
  privacy_form_url: string | null
  dpo_name: string | null
  verified: boolean
  /** Date de vérification du contact par un admin (ou par l'import CSV). */
  verified_at?: string | null
  /** Page officielle où le contact a été relevé. */
  contact_source_url?: string | null
  /** Vérifié depuis plus de 12 mois (réglable) : à revérifier. */
  needs_reverification?: boolean
  user_created: boolean
  /** false : adresse saisie par un autre utilisateur et non vérifiée, l'application n'y écrit pas seule. */
  gmail_allowed: boolean
  /** Coordonnées saisies par un autre utilisateur, non vérifiées : masquées par le serveur. */
  contacts_hidden: boolean
}

export interface ResolveResult {
  domain: string
  organization: Organization | null
}

export interface RequestEvent {
  id: number
  type: EventType
  label: string
  payload: Record<string, unknown>
  occurred_at: string
}

export interface LegalWarning {
  code: string
  message: string
}

/** Demande telle qu'elle apparaît dans une liste. */
export interface ErasureRequest {
  id: number
  kind: RequestKind
  /** Correction demandée (rectification) ou motif (limitation). */
  details: string | null
  url: string
  status: RequestStatus
  channel: Channel
  data_types: DataType[]
  legal_grounds: LegalGround[]
  // Mode structure : usager au nom duquel la demande est faite.
  beneficiary_id?: number | null
  processing_basis: ProcessingBasis
  marketing: boolean
  identity_block: boolean
  subject: string
  body: string
  sent_at: string | null
  send_method: SendMethod | null
  /** Date de réception par l'organisme : point de départ du délai. Null pour un courrier sans accusé saisi. */
  received_at: string | null
  due_at: string | null
  verification: VerificationStatus | null
  next_check_at: string | null
  created_at: string
  organization?: Organization
}

export interface ErasureCheck {
  id: number
  outcome: CheckOutcome
  failure: string | null
  http_status: number | null
  matched: DataType[]
  manual: boolean
  checked_at: string
}

/** Demande complète (page de détail) : historique et règles métier calculées par le back. */
export interface ErasureRequestDetail extends ErasureRequest {
  organization: Organization
  events: RequestEvent[]
  warnings: LegalWarning[]
  available_actions: RequestAction[]
  response_outcomes: ResponseOutcome[]
  reminder: { subject: string; body: string } | null
  checks: ErasureCheck[]
}

export interface Dashboard {
  counts: Record<RequestStatus, number>
  /** Les 20 plus anciennes au plus : le total est dans counts.overdue. */
  overdue: ErasureRequest[]
}

/** Page d'une liste paginée par Laravel (paginate()). */
export interface Paginated<T> {
  data: T[]
  meta: { current_page: number; last_page: number; per_page: number; total: number }
}

/** Format des erreurs de validation Laravel (HTTP 422). */
export interface ValidationErrorBody {
  message: string
  errors?: Record<string, string[]>
}

/* --- Scanner (V2) --- */

export type ScanStatus = 'queued' | 'running' | 'completed' | 'failed'

export type FindingSource = 'company_registry' | 'web_search'

export type FindingStatus = 'new' | 'confirmed' | 'rejected' | 'ignored'

export interface SourceReport {
  status: 'ok' | 'failed' | 'skipped'
  found?: number
  error?: string
}

export interface Scan {
  id: number
  trigger: 'manual' | 'scheduled'
  status: ScanStatus
  report: Partial<Record<FindingSource, SourceReport>>
  new_findings_count: number
  created_at: string
  started_at: string | null
  finished_at: string | null
}

export interface Finding {
  id: number
  source: FindingSource
  url: string
  domain: string
  title: string | null
  snippet: string | null
  meta: {
    verified?: boolean
    unverified_reason?: string
    siren?: string
    company?: string
    role?: string
  }
  matched: DataType[]
  confidence: number
  status: FindingStatus
  organization?: Organization
  erasure_request_id: number | null
  first_seen_at: string
  last_seen_at: string
}

export type SkipReason = 'not_found' | 'not_confirmed' | 'already_created' | 'duplicate_request' | 'unknown_organization'

export interface CreateFromFindingsResult {
  created: { finding_id: number; request_id: number }[]
  skipped: { finding_id: number; reason: SkipReason; request_id?: number }[]
}

export interface GuidedCheck {
  organization: Pick<Organization, 'id' | 'name' | 'domain' | 'category' | 'category_label'>
  search_url: string
}

/** GET /api/meta : informations publiques (mode démo). */
export type UserRole = 'admin' | 'agent'

/** Tableau de bord de la structure (GET /api/admin/dashboard) : identifiants de dossiers seulement. */
export interface AdminDashboard {
  agents: { id: number; name: string; role: UserRole; active: boolean; beneficiaries: number; open_requests: number; overdue_requests: number }[]
  overdue: { request_id: number; beneficiary_id: number | null; agent_id: number; organization: string; due_at: string | null }[]
  expiring_mandates: { mandate_id: number; beneficiary_id: number; agent_id: number; expires_on: string }[]
  contacts_to_reverify: { id: number; name: string; verified_at: string | null }[]
  expiring_days: number
}

export interface Invitation {
  email: string
  role: UserRole
  expires_at: string
}

/** Mentions légales et confidentialité d'une instance de structure (GET /api/legal), calculées depuis sa configuration. */
export interface LegalDocuments {
  operator: { name: string | null; address: string | null; contact_email: string | null; dpo_email: string | null; publication_director: string }
  hosting: { name: string | null; address: string | null; country: string }
  processings: { purpose: string; legal_basis: string; data: string; retention: string; recipients: string[] }[]
  subprocessors: { name: string; role: string; country: string }[]
  transfers: { name: string; country: string; safeguard: string }[]
}

export interface Meta {
  demo: boolean
  mode: 'particulier' | 'structure'
  /** Fermée en démo et en mode structure (entrée par invitation seulement). */
  registration_open: boolean
  /** Envoi automatique : Gmail de chaque utilisateur, ou SMTP de l'instance depuis l'adresse de la structure. */
  sender?: { channel: 'gmail' | 'smtp'; address: string | null }
}

/** Mandat signé par un usager (mode structure) : le PDF reste sur le serveur, chiffré. */
export interface Mandate {
  id: number
  original_name: string
  signed_on: string
  expires_on: string
  revoked_at: string | null
  state: 'valid' | 'expired' | 'revoked' | 'pending'
}

/** Usager suivi par un agent (mode structure). */
export interface Beneficiary {
  id: number
  first_name: string
  last_name: string
  email: string | null
  postal_address: string | null
  phone: string | null
  has_valid_mandate: boolean
  /** Modification permise (agent qui suit l'usager) ; un admin consulte seulement. */
  can_manage: boolean
  mandates: Mandate[]
}
