import { Card } from '../components/ui/Card'
import { PageHeader } from '../components/ui/PageHeader'
import { Spinner } from '../components/ui/Spinner'
import { countryName, useLegal } from '../features/legal/useLegal'
import { useMeta } from '../features/meta/useMeta'

/**
 * Mentions légales (LCEN, art. 6) : éditeur, directeur de la publication, hébergeur. Tout vient de la
 * configuration de l'instance (GET /api/legal), rien n'est écrit à la main ici.
 */
export function LegalNoticePage() {
  const meta = useMeta()
  const structure = meta.data?.mode === 'structure'
  const legal = useLegal(structure)

  if (meta.isPending || (structure && legal.isPending)) return <Spinner />

  if (!structure) {
    return (
      <>
        <PageHeader title="Mentions légales" />
        <Card>
          <p className="text-sm text-slate-700">
            Cette instance est utilisée à titre personnel : elle n'a pas d'éditeur déclaré. Les mentions légales sont
            publiées par les structures (associations, collectivités) qui installent l'application pour leurs usagers.
          </p>
        </Card>
      </>
    )
  }

  if (!legal.data) {
    return <Card><p className="text-sm text-red-700">Les mentions légales n'ont pas pu être chargées. Réessayez plus tard.</p></Card>
  }

  const { operator, hosting } = legal.data
  return (
    <>
      <PageHeader title="Mentions légales" />
      <Card>
        <div className="space-y-5 text-sm leading-relaxed text-slate-700">
          <section>
            <h2 className="font-semibold text-slate-900">Éditeur du site</h2>
            <p className="mt-2">{operator.name}<br />{operator.address}</p>
            <p>Contact : <a className="text-indigo-600 hover:underline" href={`mailto:${operator.contact_email}`}>{operator.contact_email}</a></p>
            <p>Directeur de la publication : {operator.publication_director}</p>
          </section>
          <section>
            <h2 className="font-semibold text-slate-900">Hébergeur</h2>
            <p className="mt-2">{hosting.name}<br />{hosting.address}<br />{countryName(hosting.country)}</p>
          </section>
          <section>
            <h2 className="font-semibold text-slate-900">Données personnelles</h2>
            <p className="mt-2">
              Délégué à la protection des données ou référent RGPD :{' '}
              <a className="text-indigo-600 hover:underline" href={`mailto:${operator.dpo_email}`}>{operator.dpo_email}</a>.
              Le détail des traitements est sur la page « Données personnelles ».
            </p>
          </section>
        </div>
      </Card>
    </>
  )
}
