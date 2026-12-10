<?php

namespace App\Enums;

/**
 * Base légale du traitement (art. 6.1 du RGPD), DÉCLARÉE par l'utilisateur ou l'agent.
 * L'application ne la devine jamais : elle en dépend pour choisir les motifs de la lettre.
 */
enum ProcessingBasis: string
{
    case Consent = 'consent';                     // 6.1.a
    case Contract = 'contract';                   // 6.1.b
    case LegalObligation = 'legal_obligation';    // 6.1.c
    case PublicInterest = 'public_interest';      // 6.1.e
    case LegitimateInterest = 'legitimate_interest'; // 6.1.f
    case Unknown = 'unknown';

    /** L'opposition de l'article 21.1 ne vaut que pour les traitements fondés sur l'art. 6.1.e ou 6.1.f. */
    public function allowsObjection(): bool
    {
        return $this === self::PublicInterest || $this === self::LegitimateInterest;
    }

    public function label(): string
    {
        return match ($this) {
            self::Consent => 'Consentement (art. 6.1.a)',
            self::Contract => 'Contrat, par exemple un compte sur le site (art. 6.1.b)',
            self::LegalObligation => 'Obligation légale (art. 6.1.c)',
            self::PublicInterest => 'Mission d\'intérêt public (art. 6.1.e)',
            self::LegitimateInterest => 'Intérêt légitime de l\'organisme (art. 6.1.f)',
            self::Unknown => 'Je ne sais pas',
        };
    }
}
