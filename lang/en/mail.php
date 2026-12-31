<?php

// E-mail subjects and shared lines — English (British). Same keys as lang/ro/mail.php.
return [
    'lead' => [
        'client_confirmation' => ['subject' => 'We have recorded your PODREG request – :reference'],
        'internal_notification' => ['subject' => 'New request :reference'],
    ],
    'offer' => [
        'sent' => ['subject' => 'PODREG quotation :reference'],
        'client_response_internal' => ['subject' => 'Client response to quotation :reference'],
    ],
    'order' => [
        'placed_client' => ['subject' => 'Your PODREG order :reference – payment instructions'],
        'placed_internal' => ['subject' => 'New order :reference (awaiting payment)'],
        'proof_received_internal' => ['subject' => 'Proof of transfer uploaded – :reference (to be checked against the statement)'],
        'payment_confirmed' => ['subject' => 'We have confirmed receipt of payment for order :reference'],
        'reservation_expired' => ['subject' => 'The reservation for order :reference has expired'],
        'reservation_expired_internal' => ['subject' => 'Reservation expired – :reference (stock released)'],
        'cancelled' => ['subject' => 'Order :reference has been cancelled'],
        'status_changed' => ['subject' => 'News about order :reference'],
        'logistics_quoted' => ['subject' => 'The delivery cost is confirmed – you can resume your order (:reference)'],
        'exception_internal' => ['subject' => 'ATTENTION: payment after the reservation expired – :reference'],
        'bank_account_changed' => ['subject' => 'ALERT: the bank account for receipts has been changed (:reference)'],
    ],
    'common' => [
        'greeting' => 'Hello, :name.',
        'reference' => 'Request reference',
        'call' => 'Call',
        'not_contract' => 'The estimate is indicative and is not a contractual quotation. The final quotation requires a review of the project and of the site conditions.',
        'kit_scope' => 'You receive the timber elements prepared for self-assembly. Transport and on-site assembly are calculated separately.',
        'generic_scope' => 'The estimate includes the materials and the pre-assembly labour at the manufacturer’s premises. Transport and assembly at the site are not included.',
        'estimate' => 'Estimated value',
        'vat_excluded' => 'excl. VAT',
        'vat_included' => 'VAT included',
        'vat_unknown' => 'VAT treatment to be confirmed in the quotation',
        'requires_offer' => 'The configuration you chose requires a quotation. A PODREG consultant will come back to you with the details.',
        'from' => 'from',
    ],
];
