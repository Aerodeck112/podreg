<?php

// Objets des e-mails et lignes communes — français (vouvoiement). Mêmes clés que lang/ro/mail.php.
// ⚠ Nécessite une relecture native (acompte, offre / devis, HT).
return [
    'lead' => [
        'client_confirmation' => ['subject' => 'Nous avons enregistré votre demande PODREG – :reference'],
        'internal_notification' => ['subject' => 'Nouvelle demande :reference'],
    ],
    'offer' => [
        'sent' => ['subject' => 'Offre PODREG :reference'],
        'client_response_internal' => ['subject' => 'Réponse du client à l’offre :reference'],
    ],
    'order' => [
        'placed_client' => ['subject' => 'Votre commande PODREG :reference – instructions de paiement'],
        'placed_internal' => ['subject' => 'Nouvelle commande :reference (en attente de paiement)'],
        'proof_received_internal' => ['subject' => 'Justificatif de virement téléversé – :reference (à vérifier sur le relevé)'],
        'payment_confirmed' => ['subject' => 'Nous avons confirmé l’encaissement pour la commande :reference'],
        'reservation_expired' => ['subject' => 'La réservation pour la commande :reference a expiré'],
        'reservation_expired_internal' => ['subject' => 'Réservation expirée – :reference (stock libéré)'],
        'cancelled' => ['subject' => 'La commande :reference a été annulée'],
        'status_changed' => ['subject' => 'Des nouvelles de la commande :reference'],
        'logistics_quoted' => ['subject' => 'Le coût de livraison est confirmé – vous pouvez reprendre la commande (:reference)'],
        'exception_internal' => ['subject' => 'ATTENTION : paiement après l’expiration de la réservation – :reference'],
        'bank_account_changed' => ['subject' => 'ALERTE : le compte bancaire d’encaissement a été modifié (:reference)'],
    ],
    'common' => [
        'greeting' => 'Bonjour :name,',
        'reference' => 'Référence de la demande',
        'call' => 'Appeler',
        'not_contract' => 'L’estimation est indicative et ne constitue pas une offre contractuelle. L’offre finale nécessite l’analyse du projet et des conditions du site.',
        'kit_scope' => 'Vous recevez les éléments en bois préparés pour l’auto-montage. Le transport et le montage sur site sont calculés séparément.',
        'generic_scope' => 'L’estimation comprend les matériaux et la main-d’œuvre de prémontage dans les locaux du fabricant. Le transport et le montage sur le site ne sont pas inclus.',
        'estimate' => 'Valeur estimative',
        'vat_excluded' => 'HT',
        'vat_included' => 'TVA incluse',
        'vat_unknown' => 'régime de TVA à confirmer dans l’offre',
        'requires_offer' => 'La configuration choisie nécessite une offre. Un conseiller PODREG reviendra vers vous avec les détails.',
        'from' => 'à partir de',
    ],
];
