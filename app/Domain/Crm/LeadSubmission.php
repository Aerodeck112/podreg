<?php

namespace App\Domain\Crm;

/** Validated, server-built description of a request. Built by controllers / chat / checkout / legacy API. */
final class LeadSubmission
{
    public function __construct(
        public string $source,                 // contact|model_form|configurator|chat|checkout|logistics|legacy_api|manual
        public string $name,
        public ?string $email = null,
        public ?string $phone = null,
        public ?string $preferredChannel = null,
        public ?string $location = null,
        public ?string $country = null,
        public ?string $message = null,
        public ?int $catalogItemId = null,
        public ?int $quoteId = null,
        public ?string $sqm = null,
        public ?string $projectStage = null,
        public ?int $levels = null,
        public ?string $structureType = null,
        public ?int $budgetMinMinor = null,
        public ?int $budgetMaxMinor = null,
        public ?string $budgetCurrency = null,
        public bool $budgetUnknown = false,
        public ?string $timeline = null,
        public ?string $landStatus = null,
        public ?string $accessNotes = null,
        public ?array $utilities = null,
        public bool $wantsCall = false,
        public string $locale = 'ro',
        public ?string $pageUrl = null,
        public array $utm = [],
        public bool $privacyAcknowledged = false,
        public bool $marketingConsent = false,
        public ?string $idempotencyKey = null,
        public bool $suspectedSpam = false,
        public ?int $estimateTotalMinor = null,
        public ?string $estimateCurrency = null,
        public array $extraOutbox = [],        // additional outbox rows: [['type'=>..., 'recipient'=>..., 'payload'=>[...]]]
        public bool $notifyClient = true,
        public ?string $intent = null,         // send_quote|modify (public model form); stored on the lead, shown in CRM
    ) {}

    public const INTENTS = ['send_quote', 'modify'];

    public const ALLOWED_UTM = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'];

    public static function cleanUtm(array $in): array
    {
        $out = [];
        foreach (self::ALLOWED_UTM as $k) {
            if (isset($in[$k]) && is_string($in[$k]) && $in[$k] !== '') {
                $out[$k] = mb_substr(strip_tags($in[$k]), 0, 190);
            }
        }

        return $out;
    }
}
