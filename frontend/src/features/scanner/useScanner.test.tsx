import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { act, renderHook, waitFor } from '@testing-library/react'
import type { ReactNode } from 'react'
import { describe, expect, it, vi } from 'vitest'
import * as scannerApi from '../../api/scanner'
import type { Scan } from '../../types/api'
import { scannerKeys, useFindings, useScans } from './useScanner'

vi.mock('../../api/scanner')

function scan(id: number, status: Scan['status']): Scan {
  return { id, trigger: 'manual', status, report: {}, new_findings_count: 0, created_at: '2026-10-10T08:00:00+00:00', started_at: null, finished_at: null }
}

function setup() {
  const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  const wrapper = ({ children }: { children: ReactNode }) => <QueryClientProvider client={queryClient}>{children}</QueryClientProvider>
  renderHook(() => [useScans(), useFindings()], { wrapper })
  return queryClient
}

describe('useScans', () => {
  it('ne recharge pas les résultats à chaque relecture d\'un historique inchangé', async () => {
    vi.mocked(scannerApi.fetchScans).mockResolvedValue([scan(7, 'completed')])
    vi.mocked(scannerApi.fetchFindings).mockResolvedValue([])
    const queryClient = setup()
    await waitFor(() => expect(scannerApi.fetchFindings).toHaveBeenCalledTimes(1))

    // Relecture de l'historique (retour sur l'onglet, par exemple) : rien n'a changé.
    await act(() => queryClient.refetchQueries({ queryKey: scannerKeys.scans }))

    expect(scannerApi.fetchFindings).toHaveBeenCalledTimes(1)
  })

  it('recharge les résultats quand la recherche en cours se termine', async () => {
    vi.mocked(scannerApi.fetchScans).mockResolvedValue([scan(8, 'running')])
    vi.mocked(scannerApi.fetchFindings).mockResolvedValue([])
    const queryClient = setup()
    await waitFor(() => expect(scannerApi.fetchFindings).toHaveBeenCalledTimes(1))

    vi.mocked(scannerApi.fetchScans).mockResolvedValue([scan(8, 'completed')])
    await act(() => queryClient.refetchQueries({ queryKey: scannerKeys.scans }))

    await waitFor(() => expect(scannerApi.fetchFindings).toHaveBeenCalledTimes(2))
  })
})
