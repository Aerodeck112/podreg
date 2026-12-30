<?php

namespace App\Http\Requests\Shop;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Cerere de informare / pensiuni și comenzi multiple / confirmare logistică. */
class ContactRequest extends FormRequest
{
    use GenericMessages;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'kind' => ['nullable', Rule::in(['info', 'b2b', 'logistics'])],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required_without:phone', 'nullable', 'email', 'max:190'],
            'phone' => ['required_without:email', 'nullable', 'string', 'max:40', 'regex:/^[0-9+().\/\s-]{6,40}$/'],
            'company_name' => ['nullable', 'string', 'max:190'],
            'units' => ['nullable', 'integer', 'min:2', 'max:500'],
            'locality' => ['nullable', 'string', 'max:120'],
            'country' => ['nullable', Rule::in(array_keys(DeliveryCheckRequest::COUNTRIES))],
            'message' => ['nullable', 'string', 'max:3000'],
            'privacy' => ['accepted'],
            'marketing' => ['nullable', 'boolean'],
            'idempotency_key' => ['required', 'string', 'min:8', 'max:60'],
            'website' => ['nullable', 'string', 'max:200'], // honeypot
        ];
    }

    public function attributes(): array
    {
        return ['name' => __('numele'), 'email' => __('adresa de e-mail'), 'phone' => __('telefonul'), 'units' => __('numărul de unități'), 'message' => __('mesajul')];
    }

    public function messages(): array
    {
        return [
            'email.required_without' => __('Lasă-ne un e-mail sau un telefon ca să îți putem răspunde.'),
            'phone.required_without' => __('Lasă-ne un e-mail sau un telefon ca să îți putem răspunde.'),
            'phone.regex' => __('Scrie telefonul doar cu cifre, spații și +, de exemplu 0752 000 000.'),
            'privacy.accepted' => __('Confirmă că ai citit informarea despre prelucrarea datelor.'),
        ] + $this->generic();
    }
}
