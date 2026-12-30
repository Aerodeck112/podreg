<?php

namespace App\Enums;

/** Pipeline preserved 1:1 from legacy CRM v0.3.1. */
enum LeadStatus: string
{
    case New = 'new';
    case ToContact = 'to_contact';
    case Contacted = 'contacted';
    case Qualified = 'qualified';
    case OfferDraft = 'offer_draft';
    case OfferSent = 'offer_sent';
    case Negotiation = 'negotiation';
    case Won = 'won';
    case Lost = 'lost';

    public function label(): string
    {
        return match ($this) {
            self::New => 'Nou',
            self::ToContact => 'De contactat',
            self::Contacted => 'Contactat',
            self::Qualified => 'Calificat',
            self::OfferDraft => 'Ofertă în lucru',
            self::OfferSent => 'Ofertă trimisă',
            self::Negotiation => 'Negociere',
            self::Won => 'Câștigat',
            self::Lost => 'Pierdut',
        };
    }

    public static function options(): array
    {
        return array_column(array_map(fn (self $s) => ['k' => $s->value, 'v' => $s->label()], self::cases()), 'v', 'k');
    }
}
