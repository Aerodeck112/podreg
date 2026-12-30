<?php

namespace App\Http\Requests\Shop;

use App\Domain\Shop\ProofUploader;
use Illuminate\Foundation\Http\FormRequest;

class ProofRequest extends FormRequest
{
    use GenericMessages;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['proof' => ['required', 'file', 'mimes:'.implode(',', ProofUploader::MIMES), 'max:'.ProofUploader::MAX_KB]];
    }

    public function messages(): array
    {
        return [
            'proof.required' => __('Alege fișierul cu dovada transferului.'),
            'proof.mimes' => __('Acceptăm PDF, JPG, PNG sau WEBP.'),
            'proof.max' => __('Fișierul este prea mare. Limita este de 8 MB.'),
            'proof.uploaded' => __('Fișierul nu a putut fi încărcat. Limita este de 8 MB.'),
        ] + $this->generic();
    }
}
