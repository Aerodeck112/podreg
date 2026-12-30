<?php

namespace App\Http\Requests\Shop;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Checkout fără cont. Clientul NU trimite prețuri: doar date de identificare, alegeri și hash-ul rezumatului văzut. */
class CheckoutRequest extends FormRequest
{
    use GenericMessages;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $company = $this->input('customer_type') === 'company';

        return [
            'customer_type' => ['required', Rule::in(['person', 'company'])],
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'phone' => ['required', 'string', 'max:40', 'regex:/^[0-9+().\/\s-]{6,40}$/'],
            'company_name' => [$company ? 'required' : 'nullable', 'string', 'max:190'],
            'company_tax_id' => [$company ? 'required' : 'nullable', 'string', 'max:40'],
            'company_reg_no' => ['nullable', 'string', 'max:40'],
            'billing.street' => ['required', 'string', 'max:190'],
            'billing.city' => ['required', 'string', 'max:120'],
            'billing.county' => ['required', 'string', 'max:120'],
            'billing.postal_code' => ['nullable', 'string', 'max:12'],
            'billing.country' => ['required', Rule::in(array_keys(DeliveryCheckRequest::COUNTRIES))],
            'site.address' => ['required', 'string', 'max:255'],
            'site.county' => ['nullable', 'string', 'max:120'],
            'site.notes' => ['nullable', 'string', 'max:1000'],
            'payment_choice' => ['required', Rule::in(['deposit', 'full'])],
            'terms_accepted' => ['accepted'],
            'terms_version_id' => ['required', 'integer'],
            'price_hash' => ['required', 'string', 'size:64'],
            'idempotency_key' => ['required', 'string', 'min:8', 'max:60'],
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => __('numele și prenumele'), 'email' => __('adresa de e-mail'), 'phone' => __('telefonul'),
            'company_name' => __('denumirea firmei'), 'company_tax_id' => __('codul fiscal (CUI)'),
            'billing.street' => __('strada și numărul'), 'billing.city' => __('localitatea'), 'billing.county' => __('județul'),
            'billing.country' => __('țara'), 'site.address' => __('adresa amplasamentului'), 'payment_choice' => __('modul de plată'),
        ];
    }

    public function messages(): array
    {
        return [
            'terms_accepted.accepted' => __('Pentru a plasa comanda trebuie să accepți termenii și condițiile.'),
            'phone.regex' => __('Scrie telefonul doar cu cifre, spații și +, de exemplu 0752 000 000.'),
            'payment_choice.required' => __('Alege cum plătești: avans sau integral.'),
        ] + $this->generic();
    }
}
