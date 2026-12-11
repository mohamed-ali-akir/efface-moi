import { render, screen } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import type { RequestEvent } from '../../types/api'
import { Timeline } from './Timeline'

function sendFailed(reason: string): RequestEvent {
  return { id: 1, type: 'send_failed', label: 'Échec de l\'envoi', payload: { kind: 'initial', reason }, occurred_at: '2026-10-18T09:00:00+00:00' }
}

describe('Historique : échecs d\'envoi', () => {
  it('envoi interrompu : demande de vérifier Gmail avant de renvoyer', () => {
    render(<Timeline events={[sendFailed('uncertain')]} />)

    expect(screen.getByText(/Vérifiez vos messages envoyés dans Gmail avant de réessayer/)).toBeInTheDocument()
  })

  it('accès Gmail retiré : demande de reconnecter Gmail', () => {
    render(<Timeline events={[sendFailed('google_disconnected')]} />)

    expect(screen.getByText(/reconnectez Gmail/)).toBeInTheDocument()
  })

  it('refus SMTP définitif : message et code SMTP affichés', () => {
    const event = sendFailed('smtp_rejected')
    event.payload.smtp_code = 550
    render(<Timeline events={[event]} />)

    expect(screen.getByText(/Envoi refusé définitivement/)).toHaveTextContent('(code SMTP 550)')
  })

  it('raison inconnue : message d\'erreur Gmail générique', () => {
    render(<Timeline events={[sendFailed('autre')]} />)

    expect(screen.getByText('Gmail n\'a pas pu envoyer le message. Réessayez plus tard.')).toBeInTheDocument()
  })
})

describe('Historique : mode démo', () => {
  const sent = (payload: Record<string, unknown>): RequestEvent => ({ id: 2, type: 'sent', label: 'Envoyée', payload, occurred_at: '2026-10-18T09:00:00+00:00' })

  it('envoi simulé : précise qu\'aucun e-mail n\'est parti', () => {
    render(<Timeline events={[sent({ channel: 'gmail', simulated: true })]} />)

    expect(screen.getByText(/envoi simulé \(démo\) : aucun e-mail n'est parti/)).toBeInTheDocument()
  })

  it('envoi réel : aucune mention de simulation', () => {
    render(<Timeline events={[sent({ channel: 'gmail' })]} />)

    expect(screen.queryByText(/simulé/)).not.toBeInTheDocument()
  })
})
