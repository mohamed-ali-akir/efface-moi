import { fireEvent, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { Route, Routes } from 'react-router'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import * as authApi from '../../api/auth'
import * as beneficiariesApi from '../../api/beneficiaries'
import * as metaApi from '../../api/meta'
import * as organizationsApi from '../../api/organizations'
import * as requestsApi from '../../api/requests'
import * as scannerApi from '../../api/scanner'
import { BeneficiariesPage } from '../../pages/BeneficiariesPage'
import { BeneficiaryDetailPage } from '../../pages/BeneficiaryDetailPage'
import { ScannerPage } from '../../pages/ScannerPage'
import { makeOrganization, makeRequest, renderWithProviders } from '../../test/utils'
import type { Beneficiary, Mandate } from '../../types/api'
import { NewRequestWizard } from '../requests/wizard/NewRequestWizard'

vi.mock('../../api/auth')
vi.mock('../../api/beneficiaries', async (importOriginal) => ({
  ...(await importOriginal<typeof import('../../api/beneficiaries')>()),
  fetchBeneficiaries: vi.fn(),
  fetchBeneficiary: vi.fn(),
  createBeneficiary: vi.fn(),
  updateBeneficiary: vi.fn(),
  deleteBeneficiary: vi.fn(),
  uploadMandate: vi.fn(),
  revokeMandate: vi.fn(),
}))
vi.mock('../../api/meta')
vi.mock('../../api/organizations')
vi.mock('../../api/requests')
vi.mock('../../api/scanner')

const validMandate: Mandate = { id: 5, original_name: 'mandat.pdf', signed_on: '2026-11-01', expires_on: '2027-11-01', revoked_at: null, state: 'valid' }

function makeBeneficiary(overrides: Partial<Beneficiary> = {}): Beneficiary {
  return {
    id: 7,
    first_name: 'Lina',
    last_name: 'Usagère',
    email: null,
    postal_address: null,
    phone: null,
    has_valid_mandate: true,
    can_manage: true,
    mandates: [validMandate],
    ...overrides,
  }
}

beforeEach(() => {
  vi.mocked(authApi.fetchUser).mockResolvedValue({ id: 1, name: 'Camille Agent', email: 'c@test', email_verified: true, role: 'agent', google_email: null })
  vi.mocked(metaApi.fetchMeta).mockResolvedValue({ demo: false, mode: 'structure', registration_open: false, sender: { channel: 'smtp', address: 'contact@asso.test' } })
  vi.mocked(beneficiariesApi.fetchBeneficiaries).mockResolvedValue([makeBeneficiary(), makeBeneficiary({ id: 8, first_name: 'Sans', last_name: 'Mandat', has_valid_mandate: false, mandates: [] })])
  vi.mocked(beneficiariesApi.fetchBeneficiary).mockResolvedValue(makeBeneficiary())
})

function renderDetail() {
  return renderWithProviders(
    <Routes>
      <Route path="/beneficiaries/:id" element={<BeneficiaryDetailPage />} />
      <Route path="/beneficiaries" element={<p>Liste des usagers</p>} />
    </Routes>,
    { route: '/beneficiaries/7' },
  )
}

describe('Usagers (mode structure)', () => {
  it('[E2] liste les usagers avec l\'état de leur mandat', async () => {
    renderWithProviders(<BeneficiariesPage />)

    expect(await screen.findByRole('link', { name: 'Lina Usagère' })).toHaveAttribute('href', '/beneficiaries/7')
    expect(screen.getByText('Mandat en vigueur')).toBeInTheDocument()
    expect(screen.getByText('Pas de mandat en vigueur')).toBeInTheDocument()
  })

  it('[E2] crée un dossier puis ouvre sa page pour téléverser le mandat', async () => {
    const user = userEvent.setup()
    vi.mocked(beneficiariesApi.createBeneficiary).mockResolvedValue(makeBeneficiary({ id: 9, has_valid_mandate: false, mandates: [] }))
    renderWithProviders(
      <Routes>
        <Route path="/" element={<BeneficiariesPage />} />
        <Route path="/beneficiaries/:id" element={<p>Dossier ouvert</p>} />
      </Routes>,
    )

    await user.click(await screen.findByRole('button', { name: 'Nouvel usager' }))
    await user.type(screen.getByLabelText('Prénom'), 'Noé')
    await user.type(screen.getByLabelText('Nom'), 'Martin')
    await user.click(screen.getByRole('button', { name: 'Créer le dossier' }))

    expect(await screen.findByText('Dossier ouvert')).toBeInTheDocument()
    expect(beneficiariesApi.createBeneficiary).toHaveBeenCalledWith({ first_name: 'Noé', last_name: 'Martin', email: null, postal_address: null, phone: null })
  })

  it('[E2] exige prénom et nom', async () => {
    const user = userEvent.setup()
    renderWithProviders(<BeneficiariesPage />)

    await user.click(await screen.findByRole('button', { name: 'Nouvel usager' }))
    await user.click(screen.getByRole('button', { name: 'Créer le dossier' }))

    expect(await screen.findAllByText('Champ obligatoire.')).toHaveLength(2)
    expect(beneficiariesApi.createBeneficiary).not.toHaveBeenCalled()
  })

  it('[E2] téléverse un mandat PDF avec ses dates', async () => {
    const user = userEvent.setup()
    vi.mocked(beneficiariesApi.fetchBeneficiary).mockResolvedValue(makeBeneficiary({ has_valid_mandate: false, mandates: [] }))
    vi.mocked(beneficiariesApi.uploadMandate).mockResolvedValue(validMandate)
    renderDetail()

    const file = new File(['%PDF-1.4'], 'mandat-lina.pdf', { type: 'application/pdf' })
    await user.upload(await screen.findByLabelText('Fichier PDF'), file)
    fireEvent.change(screen.getByLabelText("Valable jusqu'au"), { target: { value: '2027-12-01' } })
    await user.click(screen.getByRole('button', { name: 'Téléverser le mandat' }))

    await waitFor(() => expect(beneficiariesApi.uploadMandate).toHaveBeenCalledTimes(1))
    const [id, input] = vi.mocked(beneficiariesApi.uploadMandate).mock.calls[0]
    expect(id).toBe(7)
    expect(input.file.name).toBe('mandat-lina.pdf')
    expect(input.expires_on).toBe('2027-12-01')
  })

  it('[E2] révoque un mandat en vigueur après confirmation', async () => {
    const user = userEvent.setup()
    vi.spyOn(window, 'confirm').mockReturnValue(true)
    vi.mocked(beneficiariesApi.revokeMandate).mockResolvedValue({ ...validMandate, state: 'revoked', revoked_at: '2026-12-13T10:00:00Z' })
    renderDetail()

    await user.click(await screen.findByRole('button', { name: 'Révoquer' }))

    await waitFor(() => expect(beneficiariesApi.revokeMandate).toHaveBeenCalledWith(7, 5))
  })

  it('[E2] propose demande et recherche au nom de l\'usager sous mandat', async () => {
    renderDetail()

    expect(await screen.findByRole('link', { name: 'Nouvelle demande' })).toHaveAttribute('href', '/requests/new?beneficiary=7')
    expect(screen.getByRole('link', { name: 'Rechercher ses données' })).toHaveAttribute('href', '/scanner?beneficiary=7')
  })

  it('[E2] dossier consulté par un admin : aucune action de modification', async () => {
    vi.mocked(beneficiariesApi.fetchBeneficiary).mockResolvedValue(makeBeneficiary({ can_manage: false }))
    renderDetail()

    expect(await screen.findByText(/Consultation seulement/)).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Révoquer' })).not.toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Effacer le dossier' })).not.toBeInTheDocument()
    expect(screen.queryByRole('link', { name: 'Nouvelle demande' })).not.toBeInTheDocument()
  })

  it('[E2] l\'assistant crée la demande au nom de l\'usager choisi, sans case « mes propres données »', async () => {
    const user = userEvent.setup()
    const organization = makeOrganization()
    vi.mocked(organizationsApi.resolveOrganization).mockResolvedValue({ domain: 'annuaire.test', organization })
    vi.mocked(requestsApi.createRequest).mockResolvedValue(makeRequest())
    vi.mocked(requestsApi.fetchRequest).mockResolvedValue(makeRequest())
    renderWithProviders(<NewRequestWizard />, { route: '/requests/new?beneficiary=7' })

    expect(await screen.findByLabelText('Usager concerné')).toHaveValue('7')
    expect(screen.queryByRole('option', { name: 'Sans Mandat' })).not.toBeInTheDocument()
    await user.type(screen.getByLabelText(/adresse de la page/i), 'https://annuaire.test/lina')
    await user.click(screen.getByRole('button', { name: 'Suivant' }))
    await user.click(await screen.findByRole('button', { name: 'Choisir cet organisme' }))
    await user.click(await screen.findByLabelText('Nom et prénom'))
    expect(screen.queryByLabelText(/mes propres données/)).not.toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: 'Générer la lettre' }))

    await waitFor(() => expect(requestsApi.createRequest).toHaveBeenCalledTimes(1))
    expect(vi.mocked(requestsApi.createRequest).mock.calls[0][0]).toMatchObject({ beneficiary_id: 7, url: 'https://annuaire.test/lina' })
  })

  it('[E2] la recherche en ligne porte sur l\'usager choisi', async () => {
    const user = userEvent.setup()
    vi.mocked(scannerApi.fetchScans).mockResolvedValue([])
    vi.mocked(scannerApi.fetchFindings).mockResolvedValue([])
    vi.mocked(scannerApi.fetchGuidedChecks).mockResolvedValue([])
    vi.mocked(scannerApi.startScan).mockResolvedValue({ id: 1, status: 'queued', report: {}, new_findings_count: 0, created_at: '2026-12-13T10:00:00Z', finished_at: null } as never)
    renderWithProviders(<ScannerPage />)

    const button = await screen.findByRole('button', { name: 'Lancer la recherche' })
    expect(button).toBeDisabled()
    await user.selectOptions(await screen.findByLabelText('Usager concerné'), '7')
    await user.click(button)

    await waitFor(() => expect(scannerApi.startScan).toHaveBeenCalledWith(7))
  })
})
