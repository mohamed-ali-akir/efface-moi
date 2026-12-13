import { screen, waitFor } from '@testing-library/react'
import type { ReactElement } from 'react'
import { Route, Routes } from 'react-router'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import * as accountApi from '../api/account'
import * as adminApi from '../api/admin'
import * as authApi from '../api/auth'
import * as beneficiariesApi from '../api/beneficiaries'
import * as metaApi from '../api/meta'
import * as organizationsApi from '../api/organizations'
import * as requestsApi from '../api/requests'
import * as scannerApi from '../api/scanner'
import { Layout } from '../components/Layout'
import { AdminDashboardPage } from '../pages/AdminDashboardPage'
import { BeneficiariesPage } from '../pages/BeneficiariesPage'
import { BeneficiaryDetailPage } from '../pages/BeneficiaryDetailPage'
import { ForgotPasswordPage } from '../pages/ForgotPasswordPage'
import { InvitationPage } from '../pages/InvitationPage'
import { LoginPage } from '../pages/LoginPage'
import { NewRequestPage } from '../pages/NewRequestPage'
import { OrganizationsPage } from '../pages/OrganizationsPage'
import { RequestDetailPage } from '../pages/RequestDetailPage'
import { ScannerPage } from '../pages/ScannerPage'
import { SettingsPage } from '../pages/SettingsPage'
import { adminDashboard } from '../test/adminDashboard'
import { makeOrganization, makeRequest, renderWithProviders } from '../test/utils'
import type { Beneficiary, User } from '../types/api'
import { axeViolations } from './axe'

vi.mock('../api/account')
vi.mock('../api/auth')
vi.mock('../api/meta')
vi.mock('../api/organizations')
vi.mock('../api/requests', async (importOriginal) => ({
  ...(await importOriginal<typeof import('../api/requests')>()),
  fetchRequest: vi.fn(),
  fetchRequests: vi.fn(),
  fetchDashboard: vi.fn(),
}))
vi.mock('../api/scanner')
vi.mock('../api/beneficiaries', async (importOriginal) => ({
  ...(await importOriginal<typeof import('../api/beneficiaries')>()),
  fetchBeneficiaries: vi.fn(),
  fetchBeneficiary: vi.fn(),
}))
vi.mock('../api/admin', async (importOriginal) => ({
  ...(await importOriginal<typeof import('../api/admin')>()),
  fetchAdminDashboard: vi.fn(),
  fetchTeam: vi.fn(),
  fetchPendingOrganizations: vi.fn(),
}))

const agent: User = { id: 2, name: 'Camille Agent', email: 'camille@asso.test', email_verified: true, role: 'agent', google_email: null }
const beneficiary: Beneficiary = {
  id: 7, first_name: 'Lina', last_name: 'Usagère', email: null, postal_address: null, phone: null, has_valid_mandate: true, can_manage: true,
  mandates: [{ id: 5, original_name: 'mandat.pdf', signed_on: '2026-11-01', expires_on: '2027-11-01', revoked_at: null, state: 'valid' }],
}

beforeEach(() => {
  vi.mocked(authApi.fetchUser).mockResolvedValue(agent)
  vi.mocked(authApi.fetchInvitation).mockResolvedValue({ role: 'agent', expires_at: '2026-12-20T10:00:00Z' } as never)
  vi.mocked(metaApi.fetchMeta).mockResolvedValue({ demo: false, mode: 'structure', registration_open: false, sender: { channel: 'smtp', address: 'contact@asso.test' } })
  vi.mocked(accountApi.fetchProfile).mockResolvedValue({ first_name: 'Camille', last_name: 'Agent', postal_address: null, phone: null, auto_scan: false })
  vi.mocked(organizationsApi.searchOrganizations).mockResolvedValue([makeOrganization()])
  vi.mocked(requestsApi.fetchRequest).mockResolvedValue(makeRequest())
  vi.mocked(scannerApi.fetchScans).mockResolvedValue([])
  vi.mocked(scannerApi.fetchFindings).mockResolvedValue([])
  vi.mocked(scannerApi.fetchGuidedChecks).mockResolvedValue([])
  vi.mocked(beneficiariesApi.fetchBeneficiaries).mockResolvedValue([beneficiary])
  vi.mocked(beneficiariesApi.fetchBeneficiary).mockResolvedValue(beneficiary)
  vi.mocked(adminApi.fetchAdminDashboard).mockResolvedValue(adminDashboard)
  vi.mocked(adminApi.fetchTeam).mockResolvedValue([
    { id: 1, name: 'Alix Admin', email: 'alix@asso.test', role: 'admin', active: true, deactivated_at: null, anonymized: false },
    { id: 2, name: 'Camille Agent', email: 'camille@asso.test', role: 'agent', active: true, deactivated_at: null, anonymized: false },
  ])
  vi.mocked(adminApi.fetchPendingOrganizations).mockResolvedValue([makeOrganization({ id: 3, name: 'Annuaire Ajouté', verified: false, user_created: true })])
})

function inLayout(pattern: string, route: string, page: ReactElement) {
  return renderWithProviders(
    <Routes>
      <Route element={<Layout />}>
        <Route path={pattern} element={page} />
      </Route>
    </Routes>,
    { route },
  )
}

/** Attend la fin des chargements, puis lance axe. */
async function violations(container: HTMLElement, ready: string | RegExp): Promise<string[]> {
  expect(await screen.findAllByText(ready)).not.toHaveLength(0)
  await waitFor(() => expect(screen.queryByText('Chargement…')).not.toBeInTheDocument())
  return axeViolations(container)
}

describe('Accessibilité de chaque page de l\'agent et de l\'admin (axe, WCAG 2.1 A et AA, contraste exclu)', () => {
  const connected: [string, string, string, () => ReactElement, string | RegExp][] = [
    ['nouvelle demande', '/requests/new', '/requests/new', () => <NewRequestPage />, 'Usager concerné'],
    ['détail d\'une demande', '/requests/:id', '/requests/42', () => <RequestDetailPage />, /Annuaire Exemple/],
    ['organismes', '/organizations', '/organizations', () => <OrganizationsPage />, /Annuaire Exemple/],
    ['recherche en ligne', '/scanner', '/scanner', () => <ScannerPage />, 'Usager concerné'],
    ['paramètres', '/settings', '/settings', () => <SettingsPage />, /Paramètres/],
    ['usagers', '/beneficiaries', '/beneficiaries', () => <BeneficiariesPage />, 'Lina Usagère'],
    ['dossier d\'un usager', '/beneficiaries/:id', '/beneficiaries/7', () => <BeneficiaryDetailPage />, 'mandat.pdf'],
  ]

  it.each(connected)('[A7.c] %s : aucune violation', async (_name, pattern, route, page, ready) => {
    const { container } = inLayout(pattern, route, page())
    expect(await violations(container, ready)).toEqual([])
  })

  it('[A7.c] tableau de bord de l\'admin avec équipe et modération : aucune violation', async () => {
    vi.mocked(authApi.fetchUser).mockResolvedValue({ ...agent, id: 1, name: 'Alix Admin', role: 'admin' })
    const { container } = inLayout('/admin', '/admin', <AdminDashboardPage />)
    expect(await violations(container, 'Annuaire Ajouté')).toEqual([])
  })

  const guest: [string, string, string, () => ReactElement, string | RegExp][] = [
    ['connexion', '/login', '/login', () => <LoginPage />, /Mot de passe/],
    ['mot de passe oublié', '/forgot-password', '/forgot-password', () => <ForgotPasswordPage />, /adresse e-mail/i],
    ['invitation', '/invitations/:token', '/invitations/abc', () => <InvitationPage />, /Mot de passe/],
  ]

  it.each(guest)('[A7.c] %s : aucune violation', async (_name, pattern, route, page, ready) => {
    const { container } = renderWithProviders(
      <Routes>
        <Route path={pattern} element={page()} />
      </Routes>,
      { route },
    )
    expect(await violations(container, ready)).toEqual([])
  })
})
