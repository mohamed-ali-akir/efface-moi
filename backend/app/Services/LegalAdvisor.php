<?php

namespace App\Services;

use App\Enums\Channel;
use App\Enums\LegalGround;
use App\Enums\OrganizationCategory;
use App\Enums\ProcessingBasis;
use App\Enums\RequestKind;
use App\Models\Organization;

/**
 * Règles déterministes (aucune IA) : organisme + origine des données
 * → fondements juridiques suggérés, avertissements, canal conseillé.
 *
 * Les avertissements informent mais ne bloquent JAMAIS l'envoi.
 */
class LegalAdvisor
{
    public function advise(
        Organization $organization,
        RequestKind $kind = RequestKind::Erasure,
        ProcessingBasis $basis = ProcessingBasis::Unknown,
        bool $marketing = false,
    ): LegalAdvice {
        return new LegalAdvice(
            legalGrounds: $kind === RequestKind::Erasure ? $this->erasureGrounds($basis, $marketing) : [],
            warnings: $this->warnings($organization, $kind),
            suggestedChannel: $this->suggestedChannel($organization),
        );
    }

    /**
     * Les motifs de l'article 17.1 ne concernent que l'effacement.
     *
     * @return list<LegalGround>
     */
    private function erasureGrounds(ProcessingBasis $basis, bool $marketing): array
    {
        // Chaque motif n'est proposé que si la base légale DÉCLARÉE le permet (voir docs/juridique/lettres.md).
        $grounds = match (true) {
            $basis === ProcessingBasis::Consent => [LegalGround::ConsentWithdrawn],
            $basis->allowsObjection() => [LegalGround::Objection],
            // Contrat, obligation légale ou base inconnue : ni retrait du consentement ni opposition de l'art. 21.1.
            default => [LegalGround::NoLongerNecessary],
        };

        // L'opposition à la prospection (art. 21.2) vaut quelle que soit la base.
        if ($marketing) {
            $grounds[] = LegalGround::MarketingObjection;
        }

        return $grounds;
    }

    /**
     * Motifs incompatibles avec la base déclarée (pour refuser une modification de la lettre).
     *
     * @param  list<LegalGround>  $grounds
     * @return list<LegalGround>
     */
    public function incompatibleGrounds(array $grounds, ProcessingBasis $basis, bool $marketing): array
    {
        return array_values(array_filter($grounds, fn (LegalGround $g) => match ($g) {
            LegalGround::ConsentWithdrawn => $basis !== ProcessingBasis::Consent,
            LegalGround::Objection => ! $basis->allowsObjection(),
            LegalGround::MarketingObjection => ! $marketing,
            default => false,
        }));
    }

    /**
     * Ne dépend que de l'organisme et du droit exercé : recalculé à chaque affichage, donc jamais stocké.
     *
     * @return list<array{code: string, message: string}>
     */
    public function warnings(Organization $organization, RequestKind $kind = RequestKind::Erasure): array
    {
        // Les exceptions de l'art. 17.3 et le déréférencement ne concernent que l'effacement.
        $warnings = $kind !== RequestKind::Erasure ? [] : match ($organization->category) {
            OrganizationCategory::LegalRegistry => [[
                'code' => 'legal_publication',
                'message' => 'Publication légale : un refus est probable (exception de l\'art. 17.3.b, obligation légale de publication).',
            ]],
            OrganizationCategory::Press => [[
                'code' => 'freedom_of_expression',
                'message' => 'Liberté d\'expression et d\'information (art. 17.3.a) : l\'organe de presse peut refuser. Une demande de déréférencement auprès des moteurs de recherche est souvent plus efficace.',
            ]],
            OrganizationCategory::SearchEngine => [[
                'code' => 'dereferencing_form',
                'message' => 'Les moteurs de recherche traitent les demandes de déréférencement via leur propre formulaire : envoyez la demande vous-même depuis ce formulaire.',
            ]],
            default => [],
        };

        if (! $organization->isVerified()) {
            $warnings[] = [
                'code' => 'unverified_contact',
                'message' => 'Les coordonnées de cet organisme n\'ont pas été vérifiées. Vérifiez l\'adresse sur sa politique de confidentialité avant d\'envoyer.',
            ];
        }

        return $warnings;
    }

    public function suggestedChannel(Organization $organization): Channel
    {
        if ($organization->category === OrganizationCategory::SearchEngine || $organization->privacy_email === null) {
            return Channel::Manual;
        }

        return Channel::Gmail;
    }
}
