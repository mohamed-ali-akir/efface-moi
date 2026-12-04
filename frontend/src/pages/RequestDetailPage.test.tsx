import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { act, render, screen } from '@testing-library/react'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { MemoryRouter, Route, Routes } from 'react-router'
import * as requestsApi from '../api/requests'
import { WAIT_TIMEOUT_MS } from '../features/requests/verifyWait'
import { makeRequest } from '../test/utils'
import { RequestDetailPage } from './RequestDetailPage'

vi.mock('../api/requests')

/** Page de détail ouverte juste après un envoi lancé depuis l'assistant (état de navigation). */
function renderAfterSend() {
  const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  return render(
    <QueryClientProvider client={queryClient}>
      <MemoryRouter initialEntries={[{ pathname: '/requests/42', state: { failuresAtSend: 0 } }]}>
        <Routes>
          <Route path="/requests/:id" element={<RequestDetailPage />} />
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>,
  )
}

beforeEach(() => vi.useFakeTimers({ shouldAdvanceTime: true }))
afterEach(() => vi.useRealTimers())

describe('Envoi Gmail en attente du worker', () => {
  it('arrête de relire la demande au bout de 2 minutes et le dit, si le worker ne passe pas', async () => {
    // Le worker est arrêté : la demande reste un brouillon sans échec d'envoi.
    vi.mocked(requestsApi.fetchRequest).mockResolvedValue(makeRequest())
    renderAfterSend()

    expect(await screen.findByText('Envoi en cours depuis Gmail…')).toBeInTheDocument()

    await act(async () => {
      await vi.advanceTimersByTimeAsync(WAIT_TIMEOUT_MS)
    })

    expect(screen.queryByText('Envoi en cours depuis Gmail…')).not.toBeInTheDocument()
    expect(screen.getByText(/L'envoi n'est pas encore confirmé au bout de 2 minutes/)).toBeInTheDocument()

    // Plus aucune relecture après le délai.
    const calls = vi.mocked(requestsApi.fetchRequest).mock.calls.length
    await act(async () => {
      await vi.advanceTimersByTimeAsync(20_000)
    })
    expect(vi.mocked(requestsApi.fetchRequest).mock.calls.length).toBe(calls)
  })
})

describe('Brouillon', () => {
  it('propose de supprimer un brouillon, comme le permet le back', async () => {
    vi.mocked(requestsApi.fetchRequest).mockResolvedValue(makeRequest({ status: 'draft', available_actions: ['edit', 'send', 'delete'] }))
    renderAfterSend()

    expect(await screen.findByRole('button', { name: 'Supprimer la demande' })).toBeInTheDocument()
  })
})
