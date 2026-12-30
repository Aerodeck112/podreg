<?php

namespace App\Http\Requests\Shop;

use App\Domain\Shop\DeliveryResolver;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Verificare livrare: fără date personale. „Nu știu” este un răspuns valid. */
class DeliveryCheckRequest extends FormRequest
{
    use GenericMessages;

    /** Listă de selecție, nu promisiune de livrare: răspunsul vine din zonele aprobate. */
    public const COUNTRIES = [
        'RO' => 'România', 'BG' => 'Bulgaria', 'HU' => 'Ungaria', 'MD' => 'Republica Moldova', 'RS' => 'Serbia', 'AT' => 'Austria',
        'DE' => 'Germania', 'FR' => 'Franța', 'IT' => 'Italia', 'CH' => 'Elveția', 'BE' => 'Belgia', 'NL' => 'Țările de Jos', 'ES' => 'Spania', 'GB' => 'Marea Britanie',
    ];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'country' => ['required', Rule::in(array_keys(self::COUNTRIES))],
            'locality' => ['required', 'string', 'min:2', 'max:120'],
            'postal_code' => ['nullable', 'string', 'max:12', 'regex:/^[A-Za-z0-9 -]{3,12}$/'],
            'access' => ['required', Rule::in(array_keys(DeliveryResolver::ACCESS))],
            'ground' => ['required', Rule::in(array_keys(DeliveryResolver::GROUND))],
        ];
    }

    public function attributes(): array
    {
        return ['country' => __('țara'), 'locality' => __('localitatea'), 'postal_code' => __('codul poștal'), 'access' => __('accesul camionului'), 'ground' => __('starea terenului')];
    }

    public function messages(): array
    {
        return [
            'access.required' => __('Alege un răspuns despre acces. Dacă nu ești sigur, alege „Nu știu”.'),
            'ground.required' => __('Alege un răspuns despre teren. Dacă nu ești sigur, alege „Nu știu”.'),
            'postal_code.regex' => __('Codul poștal poate conține doar litere, cifre, spații și cratimă.'),
        ] + $this->generic();
    }
}
