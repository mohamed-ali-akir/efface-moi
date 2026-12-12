import { Card } from '../../components/ui/Card'
import { PageHeader } from '../../components/ui/PageHeader'
import type { LegalDocuments } from '../../types/api'
import { countryName } from './useLegal'

/**
 * Politique de confidentialité d'une instance de structure (art. 13 et 14 RGPD) : responsable, DPO, traitements avec
 * leur base légale, sous-traitants et transferts hors UE, tous calculés depuis la configuration (GET /api/legal).
 */
export function StructurePrivacy({ legal }: { legal: LegalDocuments }) {
  const { operator } = legal
  return (
    <>
      <PageHeader title="Données personnelles" description={`Comment ${operator.name ?? 'la structure'} traite vos données dans cette application.`} />
      <Card>
        <div className="space-y-5 text-sm leading-relaxed text-slate-700">
          <section>
            <h2 className="font-semibold text-slate-900">Responsable du traitement</h2>
            <p className="mt-2">
              {operator.name}, {operator.address}. Contact :{' '}
              <a className="text-indigo-600 hover:underline" href={`mailto:${operator.contact_email}`}>{operator.contact_email}</a>.
              Délégué à la protection des données ou référent RGPD :{' '}
              <a className="text-indigo-600 hover:underline" href={`mailto:${operator.dpo_email}`}>{operator.dpo_email}</a>.
            </p>
          </section>

          <section>
            <h2 className="font-semibold text-slate-900">Traitements</h2>
            <div className="mt-2 space-y-3">
              {legal.processings.map((p) => (
                <article key={p.purpose} className="rounded border border-slate-200 p-3">
                  <h3 className="font-medium text-slate-900">{p.purpose}</h3>
                  <dl className="mt-1 grid gap-x-3 gap-y-1 sm:grid-cols-[10rem_1fr]">
                    <dt className="text-slate-500">Base légale</dt><dd>{p.legal_basis}</dd>
                    <dt className="text-slate-500">Données</dt><dd>{p.data}</dd>
                    <dt className="text-slate-500">Conservation</dt><dd>{p.retention}</dd>
                    <dt className="text-slate-500">Destinataires</dt><dd>{p.recipients.join(' ; ')}</dd>
                  </dl>
                </article>
              ))}
            </div>
          </section>

          <section>
            <h2 className="font-semibold text-slate-900">Sous-traitants</h2>
            <ul className="mt-2 list-disc space-y-1 pl-5">
              {legal.subprocessors.map((s) => (
                <li key={s.name}>{s.name} ({countryName(s.country)}) : {s.role}.</li>
              ))}
            </ul>
          </section>

          <section>
            <h2 className="font-semibold text-slate-900">Transferts hors de l'Union européenne</h2>
            {legal.transfers.length === 0 ? (
              <p className="mt-2">Aucun : toutes les données restent dans l'Espace économique européen.</p>
            ) : (
              <ul className="mt-2 list-disc space-y-1 pl-5">
                {legal.transfers.map((t, i) => (
                  <li key={`${t.name}-${i}`}>{t.name} ({countryName(t.country)}) : {t.safeguard}</li>
                ))}
              </ul>
            )}
          </section>

          <section>
            <h2 className="font-semibold text-slate-900">Vos droits</h2>
            <p className="mt-2">
              Vous pouvez demander l'accès à vos données, leur rectification, leur effacement, la limitation du traitement ou
              vous y opposer, et retirer votre mandat à tout moment, en écrivant à {operator.dpo_email}. Vous pouvez aussi
              introduire une réclamation auprès de la CNIL (www.cnil.fr).
            </p>
          </section>
        </div>
      </Card>
    </>
  )
}
