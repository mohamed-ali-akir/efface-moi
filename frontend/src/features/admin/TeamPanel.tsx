import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useState, type FormEvent } from 'react'
import { fetchTeam, inviteMember, setMemberActive, setMemberRole, type TeamMember } from '../../api/admin'
import { Alert } from '../../components/ui/Alert'
import { Button } from '../../components/ui/Button'
import { Card } from '../../components/ui/Card'
import { InputField, SelectField } from '../../components/ui/Field'
import { Spinner } from '../../components/ui/Spinner'
import { errorMessage } from '../../lib/errors'
import type { UserRole } from '../../types/api'

const ROLE_LABELS: Record<UserRole, string> = { agent: 'Agent', admin: 'Administrateur' }

function status(member: TeamMember): string {
  if (member.anonymized) return 'Anonymisé'
  return member.active ? 'Actif' : 'Désactivé'
}

/** Comptes de l'équipe : inviter, changer le rôle, désactiver ou réactiver (le serveur garde toujours un admin actif). */
export function TeamPanel({ currentUserId }: { currentUserId: number }) {
  const queryClient = useQueryClient()
  const team = useQuery({ queryKey: ['admin-team'], queryFn: fetchTeam })
  const refresh = () => queryClient.invalidateQueries({ queryKey: ['admin-team'] })
  const invite = useMutation({ mutationFn: (input: { email: string; role: UserRole }) => inviteMember(input) })
  const toggle = useMutation({ mutationFn: (v: { id: number; active: boolean }) => setMemberActive(v.id, v.active), onSuccess: refresh })
  const role = useMutation({ mutationFn: (v: { id: number; role: UserRole }) => setMemberRole(v.id, v.role), onSuccess: refresh })
  const [email, setEmail] = useState('')
  const [newRole, setNewRole] = useState<UserRole>('agent')

  const submit = (event: FormEvent) => {
    event.preventDefault()
    invite.mutate({ email: email.trim().toLowerCase(), role: newRole }, { onSuccess: () => setEmail('') })
  }

  return (
    <Card title="Comptes de l'équipe">
      <div className="space-y-4 text-sm">
        <form onSubmit={submit} noValidate className="grid items-end gap-3 sm:grid-cols-[1fr_auto_auto]">
          <InputField label="Inviter une personne (adresse e-mail)" type="email" value={email} onChange={(e) => setEmail(e.currentTarget.value)} />
          <SelectField
            label="Rôle"
            value={newRole}
            onChange={(e) => setNewRole(e.currentTarget.value as UserRole)}
            options={(['agent', 'admin'] as const).map((value) => ({ value, label: ROLE_LABELS[value] }))}
          />
          <Button type="submit" loading={invite.isPending} disabled={email.trim() === ''}>
            Envoyer l'invitation
          </Button>
        </form>
        {invite.isSuccess && <Alert tone="success">Invitation envoyée : le lien est valable 7 jours.</Alert>}
        {invite.isError && <Alert tone="error">{errorMessage(invite.error)}</Alert>}
        {(toggle.isError || role.isError) && <Alert tone="error">{errorMessage(toggle.error ?? role.error)}</Alert>}

        {team.isPending && <Spinner />}
        {team.isError && <Alert tone="error">{errorMessage(team.error)}</Alert>}
        {team.data && (
          <table className="w-full text-left">
            <caption className="sr-only">Comptes de l'équipe</caption>
            <thead className="text-slate-600">
              <tr>
                <th scope="col" className="py-1">Nom</th>
                <th scope="col" className="py-1">Rôle</th>
                <th scope="col" className="py-1">État</th>
                <th scope="col" className="py-1"><span className="sr-only">Actions</span></th>
              </tr>
            </thead>
            <tbody>
              {team.data.map((member) => (
                <tr key={member.id} className="border-t border-slate-100">
                  <th scope="row" className="py-1.5 font-normal">
                    {member.name}
                    <span className="block text-xs text-slate-500">{member.email}</span>
                  </th>
                  <td className="py-1.5">{ROLE_LABELS[member.role]}</td>
                  <td className="py-1.5">{status(member)}</td>
                  <td className="py-1.5 text-right">
                    {!member.anonymized && member.id !== currentUserId && (
                      <div className="flex justify-end gap-2">
                        <Button
                          variant="ghost"
                          onClick={() => role.mutate({ id: member.id, role: member.role === 'admin' ? 'agent' : 'admin' })}
                          aria-label={`${member.role === 'admin' ? 'Passer agent' : 'Passer administrateur'} : ${member.name}`}
                        >
                          {member.role === 'admin' ? 'Passer agent' : 'Passer admin'}
                        </Button>
                        <Button
                          variant="secondary"
                          onClick={() => toggle.mutate({ id: member.id, active: !member.active })}
                          aria-label={`${member.active ? 'Désactiver' : 'Réactiver'} : ${member.name}`}
                        >
                          {member.active ? 'Désactiver' : 'Réactiver'}
                        </Button>
                      </div>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </div>
    </Card>
  )
}
