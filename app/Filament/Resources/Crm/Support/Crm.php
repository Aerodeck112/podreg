<?php

namespace App\Filament\Resources\Crm\Support;

use App\Domain\Crm\LeadPipeline;
use App\Enums\LeadStatus;
use App\Models\CatalogItem;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/** Shared labels, colours and option lists for the CRM screens (Romanian UI). */
final class Crm
{
    public const GROUP = 'Vânzări';

    public const SOURCES = [
        'contact' => 'Formular contact', 'model_form' => 'Formular model', 'configurator' => 'Configurator', 'chat' => 'Asistent AI', 'checkout' => 'Comandă',
        'logistics' => 'Logistică', 'manual' => 'Introdus manual', 'legacy_api' => 'API vechi', 'website' => 'Site vechi (WordPress)',
    ];

    public const TIMELINES = ['under_90_days' => 'Sub 90 de zile', '3_6_months' => '3–6 luni', '6_12_months' => '6–12 luni', 'later' => 'Mai târziu', 'unknown' => 'Nu știe încă'];

    public const LAND = ['confirmed' => 'Teren confirmat', 'searching' => 'Caută teren', 'none' => 'Fără teren', 'unknown' => 'Necunoscut'];

    public const CHANNELS = ['phone' => 'Telefon', 'email' => 'E-mail', 'whatsapp' => 'WhatsApp'];

    public const STATUS_COLORS = [
        'new' => 'info', 'to_contact' => 'warning', 'contacted' => 'gray', 'qualified' => 'primary', 'offer_draft' => 'gray',
        'offer_sent' => 'primary', 'negotiation' => 'warning', 'won' => 'success', 'lost' => 'danger',
    ];

    public const PRIORITY_COLORS = ['priority' => 'danger', 'normal' => 'gray', 'explore' => 'info'];

    public const OFFER_STATUS_COLORS = ['draft' => 'gray', 'sent' => 'primary', 'accepted' => 'success', 'rejected' => 'danger', 'expired' => 'warning', 'superseded' => 'gray'];

    public const OUTBOX_STATUSES = ['pending' => 'În așteptare', 'sending' => 'Se trimite', 'sent' => 'Trimis', 'failed' => 'Eșuat (se reîncearcă)', 'dead' => 'Abandonat', 'cancelled' => 'Anulat'];

    public const OUTBOX_COLORS = ['pending' => 'gray', 'sending' => 'info', 'sent' => 'success', 'failed' => 'warning', 'dead' => 'danger', 'cancelled' => 'gray'];

    public const OUTBOX_TYPES = ['lead.client_confirmation' => 'Confirmare către client', 'lead.internal_notification' => 'Notificare internă', 'offer.sent' => 'Ofertă către client', 'offer.client_response_internal' => 'Răspunsul clientului la ofertă (intern)'];

    public const INTENTS = ['send_quote' => 'Cere devizul pe e-mail', 'modify' => 'Vrea să modifice proiectul'];

    public const LOCALES = ['ro' => 'Română', 'en' => 'English', 'fr' => 'Français', 'bg' => 'Български'];

    public static function can(string $ability): bool
    {
        return Gate::allows($ability);
    }

    public static function source(?string $s): string
    {
        return self::SOURCES[$s] ?? (string) $s;
    }

    public static function priority(?string $p): string
    {
        return LeadPipeline::PRIORITIES[$p] ?? (string) $p;
    }

    public static function statusLabel(LeadStatus|string|null $s): string
    {
        return $s instanceof LeadStatus ? $s->label() : (LeadStatus::tryFrom((string) $s)?->label() ?? (string) $s);
    }

    /** @return array<int,string> active staff who can work on requests */
    public static function staffOptions(): array
    {
        return User::where('is_active', true)->orderBy('name')->get()->filter(fn (User $u) => $u->allows('crm.view'))->pluck('name', 'id')->all();
    }

    /** @return array<int,string> */
    public static function modelOptions(): array
    {
        return CatalogItem::query()->orderBy('code')->get()->mapWithKeys(fn (CatalogItem $i) => [$i->id => (string) ($i->t('title', 'ro') ?: $i->code)])->all();
    }

    public static function dt(mixed $date, string $format = 'd.m.Y H:i'): string
    {
        return $date ? $date->timezone(config('podreg.display_timezone'))->format($format) : '—';
    }
}
