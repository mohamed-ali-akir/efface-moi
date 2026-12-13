<?php

namespace App\Enums;

/**
 * Motifs d'effacement de l'article 17.1 du RGPD.
 */
enum LegalGround: string
{
    case NoLongerNecessary = 'art17_1_a';
    case ConsentWithdrawn = 'art17_1_b';
    case Objection = 'art17_1_c'; // va de pair avec l'opposition au titre de l'art. 21.1 (bases 6.1.e et 6.1.f)
    case MarketingObjection = 'art17_1_c_prospection'; // opposition à la prospection (art. 21.2), sans condition
    case UnlawfulProcessing = 'art17_1_d';
    case LegalObligation = 'art17_1_e';
    case ChildData = 'art17_1_f';

    public function article(): string
    {
        return match ($this) {
            self::NoLongerNecessary => 'art. 17.1.a',
            self::ConsentWithdrawn => 'art. 17.1.b',
            self::Objection => 'art. 17.1.c',
            self::MarketingObjection => 'art. 17.1.c et 21.2',
            self::UnlawfulProcessing => 'art. 17.1.d',
            self::LegalObligation => 'art. 17.1.e',
            self::ChildData => 'art. 17.1.f',
        };
    }

    /**
     * Formulation reprise dans la lettre, à la première personne.
     */
    public function letterText(): string
    {
        return match ($this) {
            self::NoLongerNecessary => 'ces données ne sont plus nécessaires au regard des finalités pour lesquelles elles ont été collectées ou traitées',
            // Art. 17.1.b : l'effacement suit le retrait du consentement « lorsqu'il n'existe pas d'autre fondement
            // juridique ». L'utilisateur ne peut pas le savoir : la lettre le pose comme condition, pas comme fait.
            self::ConsentWithdrawn => 'je retire le consentement sur lequel repose ce traitement (art. 7.3 du RGPD) ; en l\'absence d\'autre fondement juridique, ces données doivent être effacées',
            // Art. 21.1 : c'est au responsable de démontrer des motifs légitimes impérieux, pas à la personne de nier qu'il y en ait.
            self::Objection => 'je m\'oppose à ce traitement en vertu de l\'article 21.1 du RGPD ; à défaut pour vous de démontrer des motifs légitimes et impérieux qui prévalent sur mes intérêts, droits et libertés, ces données doivent être effacées',
            self::MarketingObjection => 'je m\'oppose au traitement de ces données à des fins de prospection (art. 21.2 du RGPD), ce qui vous oblige à cesser ce traitement (art. 21.3)',
            self::UnlawfulProcessing => 'ces données ont fait l\'objet d\'un traitement illicite',
            self::LegalObligation => 'ces données doivent être effacées pour respecter une obligation légale à laquelle vous êtes soumis',
            self::ChildData => 'ces données ont été collectées dans le cadre de l\'offre de services de la société de l\'information visée à l\'article 8.1 du RGPD, alors que j\'étais mineur ; l\'article 51 II de la loi Informatique et Libertés impose alors leur effacement dans les meilleurs délais',
        };
    }
}
