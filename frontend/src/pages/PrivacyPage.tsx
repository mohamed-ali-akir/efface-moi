import { Card } from '../components/ui/Card'
import { PageHeader } from '../components/ui/PageHeader'
import { Spinner } from '../components/ui/Spinner'
import { StructurePrivacy } from '../features/legal/StructurePrivacy'
import { useLegal } from '../features/legal/useLegal'
import { useMeta } from '../features/meta/useMeta'

/**
 * « Ce que nous faisons de vos données » : le RGPD appliqué à l'application elle-même.
 * Les durées viennent du code de purge (prunable() des modèles ErasureRequest, Finding et Scan,
 * config/scanner.php) : à mettre à jour ensemble.
 */
export function PrivacyPage() {
  const meta = useMeta()
  const structure = meta.data?.mode === 'structure'
  const legal = useLegal(structure)

  if (meta.isPending || (structure && legal.isPending)) return <Spinner />
  // Instance d'une structure : sa propre politique, calculée depuis sa configuration (GET /api/legal).
  if (structure) {
    return legal.data
      ? <StructurePrivacy legal={legal.data} />
      : <Card><p className="text-sm text-red-700">La politique de confidentialité n'a pas pu être chargée. Réessayez plus tard.</p></Card>
  }

  return <PersonalPrivacy />
}

/** Instance d'un particulier (et démo publique). */
function PersonalPrivacy() {
  return (
    <>
      <PageHeader title="Ce que nous faisons de vos données" description="Une application RGPD se doit d'être exemplaire avec vos propres données." />
      <Card>
        <div className="space-y-5 text-sm leading-relaxed text-slate-700">
          <section>
            <h2 className="font-semibold text-slate-900">Ce que nous conservons</h2>
            <ul className="mt-2 list-disc space-y-1 pl-5">
              <li>Votre compte : nom, adresse e-mail, mot de passe (haché, jamais lisible).</li>
              <li>Votre identité pour les lettres : prénom et nom, et si vous le souhaitez adresse postale et téléphone (facultatifs).</li>
              <li>
                Vos demandes : adresse de la page concernée, types de données, texte de la lettre et historique, ainsi que le résultat
                de chaque vérification d'effacement (date, réponse du site, types de données encore trouvés ; pas le contenu de la page).
              </li>
              <li>
                Vos recherches : pour chaque page trouvée, son adresse, son titre et un court extrait, les types de données repérés,
                un indice de confiance et votre décision ; pour chaque recherche, sa date et le nombre de résultats par source. Le texte
                complet des pages lues n'est pas gardé.
              </li>
              <li>Si vous connectez Gmail : votre adresse Gmail et un jeton d'autorisation limité à l'envoi d'e-mails.</li>
              <li>
                Les organismes que vous ajoutez à l'annuaire (nom, site, adresses de contact) : ils servent à tous les utilisateurs et
                restent dans l'annuaire après la suppression de votre compte, sans lien avec vous.
              </li>
            </ul>
          </section>
          <section>
            <h2 className="font-semibold text-slate-900">La recherche de vos données en ligne</h2>
            <ul className="mt-2 list-disc space-y-1 pl-5">
              <li>
                Elle porte uniquement sur votre profil : prénom et nom, adresse e-mail du compte (et adresse Gmail si vous l'avez
                connectée), téléphone s'il est renseigné. Elle a lieu quand vous la lancez, ou tous les 30 jours si vous avez activé la
                recherche automatique dans votre profil.
              </li>
              <li>
                Recherche web : ces éléments, entre guillemets, sont envoyés à notre métamoteur SearXNG, installé sur notre serveur, qui
                interroge à son tour des moteurs de recherche publics (DuckDuckGo, Google… selon sa configuration). Ces moteurs reçoivent
                les recherches, mais ni votre adresse IP ni votre compte.
              </li>
              <li>
                Registre des entreprises : votre prénom et votre nom sont envoyés à l'API Recherche d'entreprises de l'État
                (recherche-entreprises.api.gouv.fr), pour trouver les entreprises dont vous êtes ou avez été dirigeant.
              </li>
              <li>
                Notre robot (EffaceMoiBot) relit ensuite les pages trouvées pour confirmer que vos données y figurent, dans le respect
                de leur fichier robots.txt. Il ne fait que lire la page : il n'envoie rien vous concernant au site.
              </li>
              <li>
                Vérification de l'effacement : après une réponse favorable d'un organisme, le robot relit la page concernée quelques
                jours plus tard, puis chaque semaine tant que vos données y figurent (quatre fois au plus) ; vous pouvez aussi la
                demander vous-même depuis la demande.
              </li>
              <li>
                Vérifications guidées : les liens proposés ouvrent une recherche DuckDuckGo de votre nom dans votre propre navigateur.
                C'est vous qui l'envoyez à DuckDuckGo ; notre serveur ne contacte pas ces sites.
              </li>
              <li>Après une recherche lancée par vous, votre nom et votre téléphone ne peuvent plus être modifiés pendant 30 jours, pour que l'outil ne serve pas à chercher quelqu'un d'autre.</li>
              <li>Sur la démonstration publique, les recherches et vérifications sont simulées : aucune requête ne part.</li>
            </ul>
          </section>
          <section>
            <h2 className="font-semibold text-slate-900">Comment nous les protégeons</h2>
            <ul className="mt-2 list-disc space-y-1 pl-5">
              <li>
                Votre nom, votre profil, vos lettres, leur historique, les titres et extraits des résultats de recherche et le jeton
                Google sont chiffrés en base de données.
              </li>
              <li>L'accès Gmail est limité à l'envoi : l'application ne lit jamais votre boîte de réception.</li>
              <li>Aucune donnée personnelle n'est écrite dans les journaux techniques.</li>
              <li>La connexion utilise un cookie de session sécurisé, sans jeton stocké dans le navigateur.</li>
            </ul>
          </section>
          <section>
            <h2 className="font-semibold text-slate-900">Combien de temps</h2>
            <ul className="mt-2 list-disc space-y-1 pl-5">
              <li>Demandes clôturées : supprimées automatiquement 12 mois après leur clôture, avec leur historique et leurs vérifications.</li>
              <li>Résultats de recherche écartés (« Ce n'est pas moi » ou « Ignorer ») : supprimés 6 mois après votre décision.</li>
              <li>Historique des recherches : supprimé 12 mois après chaque recherche (les résultats que vous avez gardés restent).</li>
              <li>Liens de réinitialisation du mot de passe : supprimés une fois expirés.</li>
              <li>Le reste (compte, profil, demandes en cours, résultats non écartés) est conservé tant que votre compte existe.</li>
            </ul>
          </section>
          <section>
            <h2 className="font-semibold text-slate-900">Vos droits</h2>
            <ul className="mt-2 list-disc space-y-1 pl-5">
              <li>Accès et portabilité : « Exporter mes données » dans les paramètres (fichier JSON).</li>
              <li>Rectification : modifiez votre profil à tout moment (sauf le nom et le téléphone pendant 30 jours après une recherche lancée par vous).</li>
              <li>
                Effacement : « Supprimer mon compte » efface immédiatement votre compte, votre profil, vos demandes, vos recherches et
                leurs résultats, et révoque l'accès Gmail.
              </li>
              <li>Vous pouvez aussi introduire une réclamation auprès de la CNIL.</li>
            </ul>
          </section>
          <section>
            <h2 className="font-semibold text-slate-900">Ce que nous ne faisons pas</h2>
            <p className="mt-2">
              Pas de publicité, pas de revente, pas d'analyse par intelligence artificielle : les lettres sont construites à
              partir de modèles fixes, et les résultats de recherche sont triés par des règles simples, que vous confirmez toujours.
              Cette application n'est pas un service de conseil juridique.
            </p>
          </section>
        </div>
      </Card>
    </>
  )
}
