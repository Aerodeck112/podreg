@extends('mail.layouts.base')
@section('content')
@php
    use App\Domain\Offers\OfferDocumentData as D;
    $offer = \App\Models\Offer::find($payload['offer_id'] ?? 0);
    $l = app()->getLocale();
    $doc = $offer ? app(D::class)->for($offer) : null;
    $token = null;
    if (! empty($payload['link_token'])) {
        try { $token = \Illuminate\Support\Facades\Crypt::decryptString($payload['link_token']); } catch (\Throwable) { $token = null; }
    }
    // a reissued link invalidates older e-mails: only show the link if it is still the current one
    $linkOk = $offer && $token && hash_equals((string) $offer->public_token_hash, \App\Domain\Offers\OfferLink::hash($token)) && ! $offer->public_token_revoked_at;
@endphp
@if($offer && $doc)
<p>{{ __('offers.mail.greeting', ['name' => $lead?->name ?? '']) }}</p>
<p>{{ __('offers.mail.intro', ['number' => $doc['number'], 'version' => $doc['version_no'], 'title' => $doc['title']]) }}</p>
<div style="padding:18px 20px;background:#F4F0E7;border-radius:12px;margin:18px 0">
  <div style="font-size:12px;color:#68746B;text-transform:uppercase;letter-spacing:.6px">{{ __('offers.mail.total') }}</div>
  <div style="font-size:28px;font-weight:bold;color:#173F2D">{{ D::money($doc['totals']['total_minor'], $doc['currency'], $l) }}</div>
  <div style="font-size:13px;color:#68746B">{{ D::vatNote($doc) }}</div>
</div>
@if($doc['valid_until'])<p>{{ __('offers.mail.valid', ['date' => D::date($doc['valid_until'], $l)]) }}</p>@endif
@if($doc['type'] === 'quick_quote')<p>{{ __('offers.doc.orientative') }}</p>@endif
@if($doc['type'] === 'technical_study')<p>{{ __('offers.doc.study_deduction') }}</p>@endif
@if($linkOk)
<p>{{ __('offers.mail.link_intro') }}</p>
<p><a href="{{ \App\Domain\Offers\OfferLink::url($token) }}" style="display:inline-block;background:#2D6548;color:#fff;text-decoration:none;font-weight:bold;padding:12px 22px;border-radius:10px">{{ __('offers.mail.link_cta') }}</a></p>
<p style="font-size:13px;color:#68746B">{{ __('offers.mail.link_expiry', ['date' => D::date($offer->public_token_expires_at?->timezone(config('podreg.display_timezone'))->toDateString(), $l)]) }}</p>
@endif
<p><strong>{{ __('offers.mail.not_contract') }}</strong></p>
<p>{{ __('offers.mail.questions') }} <a href="tel:{{ config('podreg.company.phone') }}" style="color:#2D6548;font-weight:bold">{{ config('podreg.company.phone_display') }}</a></p>
@endif
@endsection
