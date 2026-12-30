<?php

namespace App\Http\Requests\Shop;

/** Mesaje generice în limba paginii pentru regulile fără text dedicat (proiectul nu are lang/ro/validation.php). */
trait GenericMessages
{
    /** @return array<string,string> */
    protected function generic(): array
    {
        return [
            'required' => __('Completează câmpul „:attribute”.'),
            'required_without' => __('Completează câmpul „:attribute”.'),
            'accepted' => __('Bifează „:attribute”.'),
            'email' => __('Adresa de e-mail nu pare completă. Verifică formatul: nume@domeniu.ro'),
            'in' => __('Alege o variantă din listă pentru „:attribute”.'),
            'integer' => __('Scrie un număr întreg la „:attribute”.'),
            'string' => __('Câmpul „:attribute” trebuie să fie text.'),
            'regex' => __('Câmpul „:attribute” nu are formatul așteptat.'),
            'min.string' => __('Câmpul „:attribute” este prea scurt (minimum :min caractere).'),
            'max.string' => __('Câmpul „:attribute” este prea lung (maximum :max caractere).'),
            'min.numeric' => __('Valoarea minimă pentru „:attribute” este :min.'),
            'max.numeric' => __('Valoarea maximă pentru „:attribute” este :max.'),
            'size.string' => __('Câmpul „:attribute” trebuie să aibă :size caractere.'),
            'exists' => __('Valoarea aleasă pentru „:attribute” nu mai este valabilă. Reîncarcă pagina.'),
            'file' => __('Alege un fișier.'),
            'uploaded' => __('Fișierul nu a putut fi încărcat.'),
        ];
    }
}
