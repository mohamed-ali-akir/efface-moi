import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import type { ReactNode } from 'react'
import { describe, expect, it, vi } from 'vitest'
import * as requestsApi from '../../api/requests'
import { makeRequest, renderWithProviders } from '../../test/utils'
import type { RequestAction } from '../../types/api'
import { RequestActions } from './RequestActions'
import { ResponseForm } from './ResponseForm'

vi.mock('../../api/requests', async (importOriginal) => ({
  // On garde complaintPdfUrl (simple fonction) et on remplace les appels HTTP.
  ...(await importOriginal<typeof requestsApi>()),
  recordResponse: vi.fn(),
  sendReminder: vi.fn(),
  prepareComplaint: vi.fn(),
  closeRequest: vi.fn(),
  deleteRequest: vi.fn(),
}))

function renderActions(actions: RequestAction[], overrides = {}) {
  return renderWithProviders(<RequestActions request={makeRequest({ status: 'sent', available_actions: actions, ...overrides })} />)
}

describe('Actions de la page de détail selon le statut', () => {
  it('demande envoyée : saisie de la réponse, sans relance ni plainte', () => {
    renderActions(['respond', 'delete'], { response_outcomes: ['extended', 'accepted', 'refused'] })

    expect(screen.getByRole('heading', { name: 'J\'ai reçu une réponse' })).toBeInTheDocument()
    expect(screen.queryByText('Relancer l\'organisme')).not.toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Préparer la plainte CNIL' })).not.toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Supprimer la demande' })).toBeInTheDocument()
  })

  it('ne propose que les réponses autorisées par le back', () => {
    renderActions(['respond', 'delete'], { response_outcomes: ['accepted', 'refused'] })

    const options = screen.getAllByRole('option').map((o) => o.getAttribute('value'))
    expect(options).toEqual(['accepted', 'refused'])
  })

  it('demande d\'accès : la réponse acceptée ne parle pas de données supprimées', () => {
    renderActions(['respond', 'delete'], { kind: 'access', response_outcomes: ['accepted', 'refused'] })

    expect(screen.getByRole('option', { name: /a fait droit à ma demande/ })).toBeInTheDocument()
    expect(screen.queryByRole('option', { name: /supprimées/ })).not.toBeInTheDocument()
  })

  it('après une prolongation, ne renvoie pas une réponse qui n\'est plus permise', async () => {
    vi.mocked(requestsApi.recordResponse).mockResolvedValue(makeRequest({ status: 'extended' }))
    const user = userEvent.setup()
    const queryClient = new QueryClient({ defaultOptions: { mutations: { retry: false } } })
    const wrapper = ({ children }: { children: ReactNode }) => <QueryClientProvider client={queryClient}>{children}</QueryClientProvider>
    const { rerender } = render(
      <ResponseForm request={makeRequest({ status: 'sent', response_outcomes: ['accepted', 'refused', 'extended'] })} />,
      { wrapper },
    )

    await user.selectOptions(screen.getByRole('combobox', { name: 'Réponse reçue' }), 'extended')
    // Le back a enregistré la prolongation : "extended" ne fait plus partie des réponses possibles.
    rerender(<ResponseForm request={makeRequest({ status: 'extended', response_outcomes: ['accepted', 'refused'] })} />)
    await user.click(screen.getByRole('button', { name: 'Enregistrer la réponse' }))

    expect(requestsApi.recordResponse).toHaveBeenLastCalledWith(42, 'accepted', '')
  })

  it('délai dépassé (canal manuel) : affiche le texte de relance à copier', () => {
    renderActions(['reminder', 'respond', 'complaint', 'delete'], {
      status: 'overdue',
      channel: 'manual',
      response_outcomes: ['accepted', 'refused'],
      reminder: { subject: 'Relance', body: 'Texte de relance' },
    })

    expect(screen.getByRole('textbox', { name: /texte de la relance/i })).toHaveValue('Texte de relance')
    expect(screen.getByRole('button', { name: 'J\'ai envoyé la relance' })).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Préparer la plainte CNIL' })).toBeInTheDocument()
  })

  it('délai dépassé (canal Gmail) : bouton d\'envoi de la relance', async () => {
    vi.mocked(requestsApi.sendReminder).mockResolvedValue(makeRequest({ status: 'overdue' }))
    const user = userEvent.setup()
    renderActions(['reminder', 'delete'], { status: 'overdue', channel: 'gmail' })

    await user.click(screen.getByRole('button', { name: 'Envoyer la relance depuis Gmail' }))

    expect(requestsApi.sendReminder).toHaveBeenCalledWith(42)
  })

  it('relance Gmail lancée : un message remplace le bouton, pas de seconde relance par un second clic', async () => {
    vi.mocked(requestsApi.sendReminder).mockResolvedValue(makeRequest({ status: 'overdue', channel: 'gmail' }))
    const user = userEvent.setup()
    renderActions(['reminder', 'delete'], { status: 'overdue', channel: 'gmail' })

    await user.click(screen.getByRole('button', { name: 'Envoyer la relance depuis Gmail' }))

    expect(await screen.findByText(/Relance confiée à Gmail/)).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Envoyer la relance depuis Gmail' })).not.toBeInTheDocument()
    expect(requestsApi.sendReminder).toHaveBeenCalledTimes(1)
  })

  it('relance manuelle notée : message de confirmation à la place du bouton', async () => {
    vi.mocked(requestsApi.sendReminder).mockResolvedValue(makeRequest({ status: 'overdue', channel: 'manual' }))
    const user = userEvent.setup()
    renderActions(['reminder', 'delete'], { status: 'overdue', channel: 'manual', reminder: { subject: 'Relance', body: 'Texte' } })

    await user.click(screen.getByRole('button', { name: 'J\'ai envoyé la relance' }))

    expect(await screen.findByText('Relance notée dans l\'historique.')).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'J\'ai envoyé la relance' })).not.toBeInTheDocument()
  })

  it('affiche la date de la dernière relance déjà envoyée', () => {
    // Midi UTC : le même jour dans tous les fuseaux d'Europe (la CI tourne en UTC).
    renderActions(['reminder', 'delete'], {
      status: 'overdue',
      channel: 'gmail',
      events: [
        { id: 1, type: 'reminder_sent', label: 'Relance envoyée', payload: {}, occurred_at: '2026-11-02T12:00:00Z' },
        { id: 2, type: 'reminder_sent', label: 'Relance envoyée', payload: {}, occurred_at: '2026-11-20T12:00:00Z' },
      ],
    })

    expect(screen.getByText(/Dernière relance le 20/)).toBeInTheDocument()
  })

  it('plainte préparée : lien de téléchargement du PDF et clôture', () => {
    renderActions(['close', 'download_complaint', 'delete'], { status: 'complaint' })

    expect(screen.getByRole('link', { name: 'Télécharger le dossier PDF' })).toHaveAttribute('href', '/api/requests/42/complaint.pdf')
    expect(screen.getByRole('button', { name: 'Clôturer la demande' })).toBeInTheDocument()
  })

  it('enregistre la réponse saisie', async () => {
    vi.mocked(requestsApi.recordResponse).mockResolvedValue(makeRequest({ status: 'refused' }))
    const user = userEvent.setup()
    renderActions(['respond', 'delete'], { response_outcomes: ['accepted', 'refused'] })

    await user.selectOptions(screen.getByLabelText('Réponse reçue'), 'refused')
    await user.type(screen.getByLabelText('Note (facultatif)'), 'Refus sans motif')
    await user.click(screen.getByRole('button', { name: 'Enregistrer la réponse' }))

    expect(requestsApi.recordResponse).toHaveBeenCalledWith(42, 'refused', 'Refus sans motif')
  })

  it('demande la confirmation avant de supprimer', async () => {
    const confirm = vi.spyOn(window, 'confirm').mockReturnValue(false)
    const user = userEvent.setup()
    renderActions(['delete'])

    await user.click(screen.getByRole('button', { name: 'Supprimer la demande' }))

    expect(confirm).toHaveBeenCalled()
    expect(requestsApi.deleteRequest).not.toHaveBeenCalled()
  })

  it('relance manuelle : dit quand le navigateur refuse la copie, au lieu de ne rien faire', async () => {
    const user = userEvent.setup()
    vi.spyOn(navigator.clipboard, 'writeText').mockRejectedValue(new Error('Permission refusée'))
    renderActions(['reminder', 'delete'], { status: 'overdue', channel: 'manual', reminder: { subject: 'Relance', body: 'Texte' } })

    await user.click(screen.getByRole('button', { name: 'Copier la relance' }))

    expect(await screen.findByText(/Copie impossible dans ce navigateur/)).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Copier la relance' })).toBeInTheDocument()
  })
})
