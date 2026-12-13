import { useQuery } from '@tanstack/react-query'
import { activityCsvUrl, fetchAdminDashboard } from '../api/admin'
import { Card } from '../components/ui/Card'
import { PageHeader } from '../components/ui/PageHeader'
import { Spinner } from '../components/ui/Spinner'
import { useUser } from '../features/auth/useAuth'
import { ModerationPanel } from '../features/admin/ModerationPanel'
import { TeamPanel } from '../features/admin/TeamPanel'
import { formatDate } from '../lib/dates'

/**
 * Tableau de bord de la structure (admins) : charge par agent, délais dépassés, mandats qui expirent, contacts à
 * revérifier. Les dossiers n'apparaissent que par leur numéro : aucun nom d'usager ici.
 */
export function AdminDashboardPage() {
  const { data, isPending, isError } = useQuery({ queryKey: ['admin-dashboard'], queryFn: fetchAdminDashboard })
  const { data: user } = useUser()

  if (isPending) return <Spinner />
  if (isError || !data) return <Card><p className="text-sm text-red-700">Le tableau de bord n'a pas pu être chargé.</p></Card>

  const agentName = (id: number) => data.agents.find((a) => a.id === id)?.name ?? `Agent n° ${id}`

  return (
    <>
      <PageHeader
        title="Tableau de bord de la structure"
        description="Charge de l'équipe et points à traiter. Les dossiers n'apparaissent que par leur numéro."
      />
      <div className="space-y-4">
        <Card>
          <div className="flex flex-wrap items-center justify-between gap-3">
            <h2 className="font-semibold text-slate-900">Équipe</h2>
            <a href={activityCsvUrl} className="text-sm font-medium text-indigo-700 hover:underline" download>
              Exporter l'activité (CSV)
            </a>
          </div>
          <table className="mt-3 w-full text-left text-sm">
            <caption className="sr-only">Dossiers et demandes par agent</caption>
            <thead className="text-slate-600">
              <tr>
                <th scope="col" className="py-1">Agent</th>
                <th scope="col" className="py-1">Dossiers</th>
                <th scope="col" className="py-1">Demandes en cours</th>
                <th scope="col" className="py-1">Délais dépassés</th>
              </tr>
            </thead>
            <tbody>
              {data.agents.map((a) => (
                <tr key={a.id} className="border-t border-slate-100">
                  <th scope="row" className="py-1 font-normal">
                    {a.name}
                    {a.role === 'admin' && <span className="ml-1 text-slate-600">(admin)</span>}
                    {!a.active && <span className="ml-1 text-slate-600">(désactivé)</span>}
                  </th>
                  <td className="py-1">{a.beneficiaries}</td>
                  <td className="py-1">{a.open_requests}</td>
                  <td className="py-1">{a.overdue_requests}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </Card>

        <Card>
          <h2 className="font-semibold text-slate-900">Délais dépassés ({data.overdue.length})</h2>
          {data.overdue.length === 0 ? (
            <p className="mt-2 text-sm text-slate-700">Aucune demande en retard.</p>
          ) : (
            <ul className="mt-2 space-y-1 text-sm">
              {data.overdue.map((r) => (
                <li key={r.request_id}>
                  Demande n° {r.request_id} (dossier n° {r.beneficiary_id ?? '—'}, {agentName(r.agent_id)}) auprès de {r.organization}
                  {r.due_at && <>, échéance le {formatDate(r.due_at)}</>}
                </li>
              ))}
            </ul>
          )}
        </Card>

        <Card>
          <h2 className="font-semibold text-slate-900">Mandats qui expirent sous {data.expiring_days} jours ({data.expiring_mandates.length})</h2>
          {data.expiring_mandates.length === 0 ? (
            <p className="mt-2 text-sm text-slate-700">Aucun mandat à renouveler.</p>
          ) : (
            <ul className="mt-2 space-y-1 text-sm">
              {data.expiring_mandates.map((m) => (
                <li key={m.mandate_id}>Dossier n° {m.beneficiary_id} ({agentName(m.agent_id)}) : mandat valable jusqu'au {formatDate(m.expires_on)}</li>
              ))}
            </ul>
          )}
        </Card>

        <Card>
          <h2 className="font-semibold text-slate-900">Contacts à revérifier ({data.contacts_to_reverify.length})</h2>
          {data.contacts_to_reverify.length === 0 ? (
            <p className="mt-2 text-sm text-slate-700">Tous les contacts de l'annuaire sont à jour.</p>
          ) : (
            <ul className="mt-2 space-y-1 text-sm">
              {data.contacts_to_reverify.map((o) => (
                <li key={o.id}>{o.name} : vérifié le {o.verified_at ? formatDate(o.verified_at) : '—'}</li>
              ))}
            </ul>
          )}
        </Card>

        {user && <TeamPanel currentUserId={user.id} />}
        <ModerationPanel />
      </div>
    </>
  )
}
