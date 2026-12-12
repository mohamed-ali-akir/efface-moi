import { screen } from '@testing-library/react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import * as adminApi from '../api/admin'
import { adminDashboard } from '../test/adminDashboard'
import { renderWithProviders } from '../test/utils'
import { AdminDashboardPage } from './AdminDashboardPage'

vi.mock('../api/admin', async (importOriginal) => ({
  ...(await importOriginal<typeof import('../api/admin')>()),
  fetchAdminDashboard: vi.fn(),
}))

beforeEach(() => {
  vi.mocked(adminApi.fetchAdminDashboard).mockResolvedValue(adminDashboard)
})

describe('Tableau de bord de la structure', () => {
  it('[A7.a] charge par agent, délais dépassés, mandats qui expirent et contacts à revérifier', async () => {
    renderWithProviders(<AdminDashboardPage />)

    const camille = await screen.findByRole('rowheader', { name: 'Camille Agent' })
    expect(camille.parentElement).toHaveTextContent('Camille Agent231')
    expect(screen.getByRole('rowheader', { name: /Sacha Agent.*\(désactivé\)/ })).toBeInTheDocument()
    expect(screen.getByText(/Demande n° 41 \(dossier n° 7, Camille Agent\) auprès de Annuaire Exemple/)).toBeInTheDocument()
    expect(screen.getByRole('heading', { name: 'Mandats qui expirent sous 30 jours (1)' })).toBeInTheDocument()
    expect(screen.getByText(/Dossier n° 7 \(Camille Agent\) : mandat valable jusqu'au/)).toBeInTheDocument()
    expect(screen.getByText(/Vieux Contact : vérifié le/)).toBeInTheDocument()
  })

  it('[A7.b] propose l\'export CSV de l\'activité', async () => {
    renderWithProviders(<AdminDashboardPage />)

    expect(await screen.findByRole('link', { name: "Exporter l'activité (CSV)" })).toHaveAttribute('href', '/api/admin/dashboard/activity.csv')
  })

  it('[A7.a] listes vides : la page le dit', async () => {
    vi.mocked(adminApi.fetchAdminDashboard).mockResolvedValue({ ...adminDashboard, overdue: [], expiring_mandates: [], contacts_to_reverify: [] })
    renderWithProviders(<AdminDashboardPage />)

    expect(await screen.findByText('Aucune demande en retard.')).toBeInTheDocument()
    expect(screen.getByText('Aucun mandat à renouveler.')).toBeInTheDocument()
    expect(screen.getByText("Tous les contacts de l'annuaire sont à jour.")).toBeInTheDocument()
  })
})
