import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import * as requestsApi from '../api/requests'
import { makeOrganization, renderWithProviders } from '../test/utils'
import type { Dashboard, ErasureRequest, Paginated, RequestStatus } from '../types/api'
import { DashboardPage } from './DashboardPage'

vi.mock('../api/requests')

function makeRequest(id: number, status: RequestStatus = 'draft'): ErasureRequest {
  return {
    id,
    url: `https://annuaire.test/fiche/${id}`,
    status,
    created_at: '2026-10-10T08:00:00+00:00',
    sent_at: null,
    due_at: null,
    organization: makeOrganization({ name: `Organisme ${id}` }),
  } as ErasureRequest
}

function page(ids: number[], current: number, last: number): Paginated<ErasureRequest> {
  return { data: ids.map((id) => makeRequest(id)), meta: { current_page: current, last_page: last, per_page: 25, total: 27 } }
}

const counts = { draft: 0, sent: 0, extended: 0, accepted: 0, refused: 0, overdue: 0, complaint: 0, closed: 0 }

beforeEach(() => {
  vi.mocked(requestsApi.fetchDashboard).mockResolvedValue({ counts: { ...counts, draft: 27 }, overdue: [] } satisfies Dashboard)
})

describe('Tableau de bord', () => {
  it('charge la page suivante de demandes avec « Afficher plus »', async () => {
    vi.mocked(requestsApi.fetchRequests).mockImplementation(async (_status, pageNumber = 1) =>
      pageNumber === 1 ? page([1, 2], 1, 2) : page([3], 2, 2),
    )
    const user = userEvent.setup()
    renderWithProviders(<DashboardPage />)

    expect(await screen.findByText('Organisme 2')).toBeInTheDocument()
    expect(screen.queryByText('Organisme 3')).not.toBeInTheDocument()

    await user.click(screen.getByRole('button', { name: 'Afficher plus' }))

    expect(await screen.findByText('Organisme 3')).toBeInTheDocument()
    expect(screen.getByText('Organisme 1')).toBeInTheDocument()
    expect(requestsApi.fetchRequests).toHaveBeenLastCalledWith(undefined, 2)
    // Dernière page atteinte : plus de bouton.
    expect(screen.queryByRole('button', { name: 'Afficher plus' })).not.toBeInTheDocument()
  })

  it('les compteurs sont des boutons-filtres dans une liste valide (pas de <button> dans un <dl>)', async () => {
    vi.mocked(requestsApi.fetchRequests).mockResolvedValue(page([], 1, 1))
    const user = userEvent.setup()
    const { container } = renderWithProviders(<DashboardPage />)

    const draft = await screen.findByRole('button', { name: /Brouillon\s*27/ })
    expect(container.querySelector('dl button')).toBeNull()
    expect(draft.closest('li')).not.toBeNull()

    await user.click(draft)
    expect(draft).toHaveAttribute('aria-pressed', 'true')
    expect(requestsApi.fetchRequests).toHaveBeenLastCalledWith('draft', 1)
  })

  it('signale les demandes en retard qui ne tiennent pas dans l\'encadré', async () => {
    vi.mocked(requestsApi.fetchDashboard).mockResolvedValue({
      counts: { ...counts, overdue: 21 },
      overdue: Array.from({ length: 20 }, (_, i) => makeRequest(100 + i, 'overdue')),
    })
    vi.mocked(requestsApi.fetchRequests).mockResolvedValue(page([], 1, 1))
    renderWithProviders(<DashboardPage />)

    expect(await screen.findByText(/Les 20 plus anciennes sur 21/)).toBeInTheDocument()
  })
})
