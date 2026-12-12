import { screen } from '@testing-library/react'
import type { ReactElement } from 'react'
import { Route, Routes } from 'react-router'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import * as adminApi from '../api/admin'
import * as authApi from '../api/auth'
import * as metaApi from '../api/meta'
import * as requestsApi from '../api/requests'
import { Layout } from '../components/Layout'
import { AdminDashboardPage } from '../pages/AdminDashboardPage'
import { DashboardPage } from '../pages/DashboardPage'
import { adminDashboard } from '../test/adminDashboard'
import { renderWithProviders } from '../test/utils'
import type { ErasureRequest, User } from '../types/api'
import { axeViolations } from './axe'

vi.mock('../api/auth')
vi.mock('../api/meta')
vi.mock('../api/requests')
vi.mock('../api/admin', async (importOriginal) => ({
  ...(await importOriginal<typeof import('../api/admin')>()),
  fetchAdminDashboard: vi.fn(),
}))

const agent: User = { id: 2, name: 'Camille Agent', email: 'camille@asso.test', email_verified: true, role: 'agent', google_email: null }
const counts = { draft: 1, sent: 1, extended: 0, accepted: 0, refused: 0, overdue: 1, complaint: 0, closed: 0 }
const request = {
  id: 41, url: 'https://annuaire.test/fiche/41', status: 'overdue', created_at: '2026-10-10T08:00:00+00:00',
  sent_at: '2026-10-11T08:00:00+00:00', due_at: '2026-11-11T08:00:00+00:00',
  organization: { id: 1, name: 'Annuaire Exemple' },
} as ErasureRequest

/** Page rendue dans la mise en page connectée (menu, pied de page) : c'est ce que voit l'agent. */
function inLayout(path: string, page: ReactElement) {
  return renderWithProviders(
    <Routes>
      <Route element={<Layout />}>
        <Route path={path} element={page} />
      </Route>
    </Routes>,
    { route: path },
  )
}

beforeEach(() => {
  vi.mocked(metaApi.fetchMeta).mockResolvedValue({ demo: false, mode: 'structure', registration_open: false })
  vi.mocked(requestsApi.fetchDashboard).mockResolvedValue({ counts, overdue: [request] })
  vi.mocked(requestsApi.fetchRequests).mockResolvedValue({ data: [request], meta: { current_page: 1, last_page: 1, per_page: 25, total: 1 } })
  vi.mocked(adminApi.fetchAdminDashboard).mockResolvedValue(adminDashboard)
})

describe('Accessibilité (axe, WCAG 2.1 A et AA, contraste exclu)', () => {
  it('[A7.c] page d\'accueil de l\'agent : aucune violation', async () => {
    vi.mocked(authApi.fetchUser).mockResolvedValue(agent)
    const { container } = inLayout('/', <DashboardPage />)

    expect(await screen.findAllByText('Annuaire Exemple')).not.toHaveLength(0)
    expect(screen.queryByRole('link', { name: 'Structure' })).not.toBeInTheDocument()
    expect(await axeViolations(container)).toEqual([])
  })

  it('[A7.c] tableau de bord de l\'admin : aucune violation, lien « Structure » dans le menu', async () => {
    vi.mocked(authApi.fetchUser).mockResolvedValue({ ...agent, id: 1, name: 'Alix Admin', role: 'admin' })
    const { container } = inLayout('/admin', <AdminDashboardPage />)

    expect(await screen.findByRole('rowheader', { name: 'Camille Agent' })).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Structure' })).toHaveAttribute('href', '/admin')
    expect(await axeViolations(container)).toEqual([])
  })

  it('[A7.c] le contrôle détecte bien une violation (témoin)', async () => {
    const { container } = renderWithProviders(<div><img src="x.png" /><button type="button" /></div>)

    expect((await axeViolations(container)).map((v) => v.split(' ')[0])).toEqual(['button-name', 'image-alt'])
  })
})
