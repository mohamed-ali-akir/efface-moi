<?php

namespace App\Services\Letters;

use App\Enums\DataType;
use App\Enums\LegalGround;
use App\Enums\ProcessingBasis;
use App\Enums\RequestKind;
use App\Models\Beneficiary;
use App\Models\ErasureRequest;
use App\Models\Organization;
use App\Models\User;
use Carbon\CarbonImmutable;
use LogicException;

/**
 * Tout ce qu'il faut pour écrire une lettre, et rien d'autre.
 * LetterGenerator ne lit jamais la base : même LetterData = même lettre.
 */
final readonly class LetterData
{
    /**
     * @param  list<DataType>  $dataTypes
     * @param  list<LegalGround>  $legalGrounds
     */
    public function __construct(
        public string $firstName,
        public string $lastName,
        public string $email,
        public ?string $postalAddress,
        public ?string $phone,
        public string $organizationName,
        public ?string $dpoName,
        public string $url,
        public array $dataTypes,
        public array $legalGrounds,
        public CarbonImmutable $date,
        public RequestKind $kind = RequestKind::Erasure,
        public ?string $details = null,
        public ProcessingBasis $processingBasis = ProcessingBasis::Unknown,
        public bool $identityBlock = false,
        // Mode structure : l'agent écrit au nom de l'usager (identité ci-dessus = celle de l'usager).
        public ?MandateInfo $mandate = null,
    ) {}

    /**
     * @param  list<DataType>  $dataTypes
     * @param  list<LegalGround>  $legalGrounds
     */
    public static function make(
        User $user,
        Organization $organization,
        string $url,
        array $dataTypes,
        array $legalGrounds,
        ?CarbonImmutable $date = null,
        RequestKind $kind = RequestKind::Erasure,
        ?string $details = null,
        ProcessingBasis $processingBasis = ProcessingBasis::Unknown,
        bool $identityBlock = false,
        ?Beneficiary $beneficiary = null,
        // Qui écrit au nom de l'usager : l'agent propriétaire, ou l'admin qui reprend la demande d'un agent désactivé.
        ?User $mandataire = null,
    ): self {
        // Au nom d'un usager : son identité et ses coordonnées, et le mandat qui autorise l'agent.
        $mandate = $beneficiary?->validMandate();
        $holder = $beneficiary ?? $user->profile ?? throw new LogicException('Un profil est nécessaire pour rédiger une lettre.');

        return new self(
            firstName: $holder->first_name,
            lastName: $holder->last_name,
            // Adresse de réponse citée dans la lettre. Par le SMTP de l'instance : celle de la structure (jamais l'adresse
            // personnelle de l'agent). Sinon celle de l'expéditeur : Gmail si connecté, sinon celle du compte.
            email: self::replyAddress($user),
            postalAddress: $holder->postal_address,
            phone: $holder->phone,
            organizationName: $organization->name,
            // Nom du DPO saisi par un autre utilisateur et non vérifié : jamais repris dans la lettre.
            dpoName: $organization->contactsTrustedBy($user) ? $organization->dpo_name : null,
            url: $url,
            dataTypes: $dataTypes,
            legalGrounds: $legalGrounds,
            date: $date ?? CarbonImmutable::now(),
            kind: $kind,
            details: $details,
            processingBasis: $processingBasis,
            identityBlock: $identityBlock,
            mandate: $mandate !== null ? MandateInfo::from($mandataire ?? $user, $mandate) : null,
        );
    }

    private static function replyAddress(User $user): string
    {
        if (config('services.mail_sender') === 'smtp' && ! config('app.demo')) {
            $replyTo = config('services.smtp_sender.reply_to');

            return is_string($replyTo) && $replyTo !== '' ? $replyTo : (string) config('mail.from.address');
        }

        return $user->googleAccount->email ?? $user->email;
    }

    public static function fromRequest(ErasureRequest $request, ?CarbonImmutable $date = null, ?User $mandataire = null): self
    {
        return self::make(
            $request->user,
            $request->organization,
            $request->url,
            $request->data_types->values()->all(),
            $request->legal_grounds->values()->all(),
            $date,
            $request->kind,
            $request->details,
            $request->processing_basis,
            $request->identity_block,
            $request->beneficiary,
            $mandataire,
        );
    }

    public function fullName(): string
    {
        return trim($this->firstName.' '.$this->lastName);
    }

    public function hasObjection(): bool
    {
        return in_array(LegalGround::Objection, $this->legalGrounds, true);
    }
}
