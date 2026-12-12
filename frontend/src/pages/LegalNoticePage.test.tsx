import { screen } from '@testing-library/react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import * as authApi from '../api/auth'
import * as legalApi from '../api/legal'
import * as metaApi from '../api/meta'
import { renderWithProviders } from '../test/utils'
import type { LegalDocuments } from '../types/api'
import { LegalNoticePage } from './LegalNoticePage'
import { PrivacyPage } from './PrivacyPage'

vi.mock('../api/auth')
vi.mock('../api/meta')
vi.mock('../api/legal')

export const legal: LegalDocuments = {
  operator: {
    name: 'Asso Exemple', address: '3 rue des Lilas, 71100 Chalon-sur-Saône', contact_email: 'contact@asso-exemple.test',
    dpo_email: 'dpo@asso-exemple.test', publication_director: 'Claire Martin, présidente',
  },
  hosting: { name: 'Hébergeur Exemple SAS', address: '1 rue des Serveurs, 75000 Paris', country: 'FR' },
  processings: [{
    purpose: 'Préparer, envoyer et suivre les demandes RGPD', legal_basis: 'Exécution du mandat signé par l\'usager (art. 6.1.b RGPD)',
    data: 'Identité de l\'usager', retention: '12 mois après la clôture de la demande', recipients: ['Agents habilités', 'Courrier Exemple (envoi des e-mails)'],
  }],
  subprocessors: [
    { name: 'Hébergeur Exemple SAS', role: 'Hébergement', country: 'FR' },
    { name: 'Google LLC (Gmail)', role: 'Envoi des lettres', country: 'US' },
  ],
  transfers: [{ name: 'Google LLC (Gmail)', country: 'US', safeguard: 'Décision d\'adéquation « Data Privacy Framework »' }],
}

function structureMode() {
  vi.mocked(metaApi.fetchMeta).mockResolvedValue({ demo: false, mode: 'structure', registration_open: false })
  vi.mocked(legalApi.fetchLegal).mockResolvedValue(legal)
}

beforeEach(() => {
  vi.mocked(authApi.fetchUser).mockResolvedValue(null)
})

describe('Mentions légales', () => {
  it('[C4.a] éditeur, directeur de la publication et hébergeur viennent de la configuration de l\'instance', async () => {
    structureMode()
    renderWithProviders(<LegalNoticePage />)

    expect(await screen.findByText(/Asso Exemple/)).toBeInTheDocument()
    expect(screen.getByText(/3 rue des Lilas/)).toBeInTheDocument()
    expect(screen.getByText('Directeur de la publication : Claire Martin, présidente')).toBeInTheDocument()
    expect(screen.getByText(/Hébergeur Exemple SAS/)).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'dpo@asso-exemple.test' })).toHaveAttribute('href', 'mailto:dpo@asso-exemple.test')
  })

  it('[C4.a] instance d\'un particulier : pas d\'éditeur inventé, pas d\'appel à /api/legal', async () => {
    vi.mocked(metaApi.fetchMeta).mockResolvedValue({ demo: false, mode: 'particulier', registration_open: true })
    renderWithProviders(<LegalNoticePage />)

    expect(await screen.findByText(/n'a pas d'éditeur déclaré/)).toBeInTheDocument()
    expect(legalApi.fetchLegal).not.toHaveBeenCalled()
  })
})

describe('Politique de confidentialité', () => {
  it('[C4.b] mode structure : traitements avec base légale, sous-traitants et transferts hors UE', async () => {
    structureMode()
    renderWithProviders(<PrivacyPage />)

    expect(await screen.findByText('Exécution du mandat signé par l\'usager (art. 6.1.b RGPD)')).toBeInTheDocument()
    expect(screen.getByText('12 mois après la clôture de la demande')).toBeInTheDocument()
    expect(screen.getByText('Agents habilités ; Courrier Exemple (envoi des e-mails)')).toBeInTheDocument()
    expect(screen.getByText(/Hébergeur Exemple SAS \(France\) : Hébergement/)).toBeInTheDocument()
    expect(screen.getByText(/Google LLC \(Gmail\) \(États-Unis\) : Décision d'adéquation/)).toBeInTheDocument()
  })

  it('[C4.b] sans transfert hors UE, la page le dit', async () => {
    structureMode()
    vi.mocked(legalApi.fetchLegal).mockResolvedValue({ ...legal, transfers: [] })
    renderWithProviders(<PrivacyPage />)

    expect(await screen.findByText(/Aucun : toutes les données restent dans l'Espace économique européen/)).toBeInTheDocument()
  })

  it('[C4.b] mode particulier : la page d\'origine, sans appel à /api/legal', async () => {
    vi.mocked(metaApi.fetchMeta).mockResolvedValue({ demo: false, mode: 'particulier', registration_open: true })
    renderWithProviders(<PrivacyPage />)

    expect(await screen.findByText('Ce que nous faisons de vos données')).toBeInTheDocument()
    expect(legalApi.fetchLegal).not.toHaveBeenCalled()
  })
})
