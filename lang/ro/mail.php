<?php

return [
    'lead' => [
        'client_confirmation' => ['subject' => 'Am înregistrat solicitarea ta PODREG – :reference'],
        'internal_notification' => ['subject' => 'Cerere nouă :reference'],
    ],
    'offer' => [
        'sent' => ['subject' => 'Oferta PODREG :reference'],
        'client_response_internal' => ['subject' => 'Răspuns la oferta :reference din pagina privată'],
    ],
    'order' => [
        'placed_client' => ['subject' => 'Comanda ta PODREG :reference – instrucțiuni de plată'],
        'placed_internal' => ['subject' => 'Comandă nouă :reference (în așteptarea plății)'],
        'proof_received_internal' => ['subject' => 'Dovadă de transfer încărcată – :reference (de verificat în extras)'],
        'payment_confirmed' => ['subject' => 'Am confirmat încasarea pentru comanda :reference'],
        'reservation_expired' => ['subject' => 'Rezervarea pentru comanda :reference a expirat'],
        'reservation_expired_internal' => ['subject' => 'Rezervare expirată – :reference (stoc eliberat)'],
        'cancelled' => ['subject' => 'Comanda :reference a fost anulată'],
        'status_changed' => ['subject' => 'Noutăți despre comanda :reference'],
        'logistics_quoted' => ['subject' => 'Costul livrării este confirmat – poți relua comanda (:reference)'],
        'exception_internal' => ['subject' => 'ATENȚIE: plată după expirarea rezervării – :reference'],
        'bank_account_changed' => ['subject' => 'ALERTĂ: contul bancar pentru încasări a fost modificat (:reference)'],
    ],
    'common' => [
        'greeting' => 'Bună ziua, :name.',
        'reference' => 'Referința solicitării',
        'call' => 'Sună',
        'not_contract' => 'Estimarea este orientativă și nu reprezintă ofertă contractuală. Pentru oferta finală este necesară analiza proiectului și a condițiilor de amplasament.',
        'kit_scope' => 'Primești elementele din lemn pregătite pentru automontaj. Transportul și montajul pe teren se calculează separat.',
        'generic_scope' => 'Estimarea include materialele și manopera de premontaj la sediul producătorului. Transportul și montajul la amplasament nu sunt incluse.',
        'estimate' => 'Valoare estimativă',
        'vat_excluded' => 'fără TVA',
        'vat_included' => 'TVA inclus',
        'vat_unknown' => 'regim TVA de confirmat în ofertă',
        'requires_offer' => 'Configurația aleasă necesită ofertă. Un consultant PODREG revine cu detaliile.',
        'from' => 'de la',
    ],
];
