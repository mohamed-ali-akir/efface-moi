import type { AdminDashboard } from '../types/api'

/** Tableau de bord de structure fictif, partagé par les tests de la page et d'accessibilité. */
export const adminDashboard: AdminDashboard = {
  agents: [
    { id: 1, name: 'Alix Admin', role: 'admin', active: true, beneficiaries: 0, open_requests: 0, overdue_requests: 0 },
    { id: 2, name: 'Camille Agent', role: 'agent', active: true, beneficiaries: 2, open_requests: 3, overdue_requests: 1 },
    { id: 3, name: 'Sacha Agent', role: 'agent', active: false, beneficiaries: 1, open_requests: 0, overdue_requests: 0 },
  ],
  overdue: [{ request_id: 41, beneficiary_id: 7, agent_id: 2, organization: 'Annuaire Exemple', due_at: '2026-12-01T00:00:00+00:00' }],
  expiring_mandates: [{ mandate_id: 5, beneficiary_id: 7, agent_id: 2, expires_on: '2026-12-24' }],
  contacts_to_reverify: [{ id: 9, name: 'Vieux Contact', verified_at: '2025-10-01' }],
  expiring_days: 30,
}
