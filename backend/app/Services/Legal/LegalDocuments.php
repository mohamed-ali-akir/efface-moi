<?php

namespace App\Services\Legal;

/**
 * Contenu des mentions légales et de la politique de confidentialité d'une instance de structure, calculé depuis
 * la configuration (identité, hébergeur, SMTP, moteurs du scanner, durées de conservation) : changer un réglage
 * change la page, sans texte à recopier à la main.
 */
class LegalDocuments
{
    /** Pays de l'Union européenne et de l'Espace économique européen (aucun transfert au sens du chapitre V). */
    private const EEA = ['AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'HU', 'IE', 'IT',
        'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK', 'IS', 'LI', 'NO'];

    /**
     * @return array{
     *   operator: array{name: ?string, address: ?string, contact_email: ?string, dpo_email: ?string, publication_director: string},
     *   hosting: array{name: ?string, address: ?string, country: string},
     *   processings: list<array{purpose: string, legal_basis: string, data: string, retention: string, recipients: list<string>}>,
     *   subprocessors: list<array{name: string, role: string, country: string}>,
     *   transfers: list<array{name: string, country: string, safeguard: string}>
     * }
     */
    public function build(): array
    {
        $name = config('structure.name');
        $subprocessors = $this->subprocessors();

        return [
            'operator' => [
                'name' => $name,
                'address' => config('structure.address'),
                'contact_email' => config('structure.contact_email'),
                'dpo_email' => config('structure.dpo_email'),
                'publication_director' => (string) (config('structure.publication_director') ?: 'Le représentant légal de '.($name ?? 'la structure')),
            ],
            'hosting' => [
                'name' => config('structure.hosting.name'),
                'address' => config('structure.hosting.address'),
                'country' => strtoupper((string) config('structure.hosting.country')),
            ],
            'processings' => $this->processings(),
            'subprocessors' => $subprocessors,
            'transfers' => array_values(array_map(fn (array $s) => [
                'name' => $s['name'],
                'country' => $s['country'],
                'safeguard' => $s['country'] === 'US'
                    ? 'Décision d\'adéquation « Data Privacy Framework » (10 juillet 2023) si le fournisseur y est certifié, sinon clauses contractuelles types de la Commission européenne.'
                    : 'Clauses contractuelles types de la Commission européenne, ou décision d\'adéquation pour ce pays.',
            ], array_filter($subprocessors, fn (array $s) => ! in_array($s['country'], self::EEA, true)))),
        ];
    }

    /** @return list<array{purpose: string, legal_basis: string, data: string, retention: string, recipients: list<string>}> */
    private function processings(): array
    {
        $structure = (string) (config('structure.name') ?? 'la structure');
        $smtp = $this->smtpName();
        $searches = array_map(fn (array $s) => $s['name'], array_values(array_filter($this->subprocessors(), fn (array $s) => $s['kind'] === 'search')));

        return [
            [
                'purpose' => 'Préparer, envoyer et suivre les demandes RGPD (effacement, accès, rectification…) au nom des usagers',
                'legal_basis' => 'Exécution du mandat signé par l\'usager (art. 6.1.b RGPD)',
                'data' => 'Identité et coordonnées de l\'usager, adresse des pages concernées, lettres, réponses des organismes, historique',
                'retention' => config('retention.requests_months').' mois après la clôture de la demande, puis suppression automatique',
                'recipients' => ['Agents habilités de '.$structure, 'Organismes destinataires de chaque demande', $smtp.' (envoi des e-mails)'],
            ],
            [
                'purpose' => 'Conserver la preuve du mandat donné par l\'usager',
                'legal_basis' => 'Exécution du mandat (art. 6.1.b) et preuve du pouvoir d\'agir (art. 6.1.c, art. 1984 du Code civil)',
                'data' => 'Mandat signé (PDF chiffré), dates de validité, éventuelle révocation',
                'retention' => config('retention.mandates_months').' mois après son expiration ou sa révocation, et au plus tard avec le dossier de l\'usager ; '
                    .'dossier sans demande en cours ni mandat conservé : '.config('retention.beneficiaries_months').' mois sans activité',
                'recipients' => ['Agents habilités de '.$structure, 'Organismes destinataires, sur demande, comme preuve du mandat'],
            ],
            [
                'purpose' => 'Rechercher en ligne les pages qui citent l\'usager',
                'legal_basis' => 'Exécution du mandat (art. 6.1.b), recherche demandée par l\'usager',
                'data' => 'Prénom, nom, adresse e-mail et téléphone de l\'usager ; adresse, titre et extrait des pages trouvées',
                'retention' => 'Résultats écartés : '.config('scanner.scan.dismissed_findings_retention_months').' mois ; historique des recherches : '
                    .config('scanner.scan.scans_retention_months').' mois',
                'recipients' => array_merge(['Agents habilités de '.$structure], $searches),
            ],
            [
                'purpose' => 'Gérer les comptes des agents et la sécurité de l\'application',
                'legal_basis' => 'Obligation légale (art. 6.1.c) : obligation de sécurité de l\'art. 32 ; à défaut, intérêt légitime de '.$structure.' à protéger les données qu\'elle traite (art. 6.1.f)',
                'data' => 'Nom et adresse e-mail des agents, rôle, journal des événements de sécurité (connexions, refus, exports)',
                'retention' => 'Comptes : désactivés ou sans connexion depuis '.config('retention.agents_inactive_months').' mois, signalés aux admins puis anonymisés '
                    .config('retention.agents_anonymize_after_days').' jours plus tard ; journal de sécurité : '.config('security.log_retention_days').' jours',
                'recipients' => ['Administrateurs de '.$structure],
            ],
            [
                'purpose' => 'Sauvegarder les données pour pouvoir les restaurer après un incident',
                'legal_basis' => 'Obligation légale (art. 6.1.c) : l\'art. 32.1.c impose de pouvoir rétablir les données après un incident',
                'data' => 'Toutes les données ci-dessus, chiffrées',
                'retention' => 'Les '.config('backup.keep').' dernières sauvegardes quotidiennes',
                'recipients' => [(string) (config('structure.hosting.name') ?? 'Hébergeur').' (stockage)'],
            ],
        ];
    }

    /** @return list<array{name: string, role: string, country: string, kind: string}> */
    private function subprocessors(): array
    {
        $list = [[
            'name' => (string) (config('structure.hosting.name') ?? 'Hébergeur non renseigné'),
            'role' => 'Hébergement du site, de la base de données, des mandats et des sauvegardes',
            'country' => strtoupper((string) config('structure.hosting.country')),
            'kind' => 'hosting',
        ]];

        if (config('services.mail_sender') === 'gmail') {
            $list[] = ['name' => 'Google LLC (Gmail)', 'role' => 'Envoi des lettres depuis le compte Gmail de l\'agent', 'country' => 'US', 'kind' => 'mail'];
        } else {
            $list[] = ['name' => $this->smtpName(), 'role' => 'Envoi des lettres et des e-mails du service (SMTP)',
                'country' => strtoupper((string) config('structure.smtp_provider.country')), 'kind' => 'mail'];
        }

        if (config('scanner.search.provider') === 'searxng') {
            $host = (string) parse_url((string) config('scanner.search.searxng_url'), PHP_URL_HOST);
            $list[] = ['name' => 'Métamoteur SearXNG ('.($host !== '' ? $host : 'serveur de la structure').')',
                // Mêmes requêtes que WebSearchSource::collectResults() : nom, puis chaque e-mail et le téléphone du dossier.
                'role' => 'Recherche web : transmet les requêtes (nom de l\'usager entre guillemets, puis son adresse e-mail et son numéro de téléphone s\'ils figurent au dossier) à des moteurs publics, sans adresse IP ni compte de l\'usager',
                'country' => strtoupper((string) config('structure.hosting.country')), 'kind' => 'search'];
        }
        $registry = (string) parse_url((string) config('scanner.company_registry.url'), PHP_URL_HOST);
        if ($registry !== '') {
            $list[] = ['name' => 'API Recherche d\'entreprises de l\'État ('.$registry.')',
                'role' => 'Recherche des mandats de dirigeant d\'entreprise de l\'usager (prénom et nom)', 'country' => 'FR', 'kind' => 'search'];
        }

        $webhook = (string) parse_url((string) config('monitoring.webhook_url'), PHP_URL_HOST);
        if ($webhook !== '') {
            $list[] = ['name' => 'Service d\'alerte ('.$webhook.')', 'role' => 'Alertes techniques aux administrateurs, sans donnée d\'usager',
                'country' => strtoupper((string) config('structure.hosting.country')), 'kind' => 'monitoring'];
        }

        return $list;
    }

    private function smtpName(): string
    {
        return (string) (config('structure.smtp_provider.name') ?: 'Serveur SMTP '.(config('mail.mailers.smtp.host') ?: 'de la structure'));
    }
}
