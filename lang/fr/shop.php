<?php

/*
 | Textes structurés de la boutique (Tiny House 22 m²) — français (vouvoiement). Mêmes clés que lang/ro/shop.php.
 | Rien ici ne décrit des équipements, des dimensions, des prix ou des garanties : ils proviennent uniquement de la fiche produit approuvée.
 | ⚠ Nécessite une relecture native.
 */
return [
    'steps' => [
        ['key' => 'access', 'title' => 'L’accès du camion', 'text' => 'La maison arrive sur un camion. Nous vérifions ensemble la route jusqu’à son emplacement : largeur, virages serrés, pentes, ponts, câbles et branches basses. En cas de doute, choisissez « Je ne sais pas » et envoyez-nous des photos — nous arrêtons la solution avant la programmation.'],
        ['key' => 'ground', 'title' => 'Le terrain et le support', 'text' => 'L’emplacement de la maison doit être préparé avant la livraison. Le type de support et ses cotes sont ceux de la fiche produit et sont confirmés par écrit avant la programmation du transport.'],
        ['key' => 'unloading', 'title' => 'Le déchargement', 'text' => 'Le déchargement se fait avec l’engin défini lors de la vérification de livraison. Son coût apparaît séparément dans le calcul, il n’est pas caché dans le prix de la maison.'],
        ['key' => 'placing', 'title' => 'La mise en place', 'text' => 'La maison est posée sur le support préparé, dans la position convenue ensemble. Indiquez-nous à l’avance l’orientation souhaitée et l’arrivée des raccordements.'],
        ['key' => 'water', 'title' => 'L’eau', 'text' => 'Le raccordement à l’eau se prépare sur le terrain. S’il ne figure pas explicitement dans « Livré avec la maison », il est à votre charge. Nous vous indiquons où se trouve le point de raccordement de la maison.'],
        ['key' => 'power', 'title' => 'L’électricité', 'text' => 'L’alimentation électrique jusqu’à la maison se prépare sur le terrain, avec un électricien habilité. Les exigences de raccordement sont celles de la fiche produit.'],
        ['key' => 'drain', 'title' => 'L’évacuation', 'text' => 'L’évacuation des eaux usées (tout-à-l’égout ou autre solution autorisée localement) se prépare sur le terrain. Vérifiez auprès de la mairie quelles autorisations sont nécessaires pour l’implantation et les raccordements.'],
        ['key' => 'handover', 'title' => 'La remise', 'text' => 'À la remise, nous vérifions la maison ensemble et signons le procès-verbal. Les conditions de garantie sont celles des documents de la commande.'],
    ],
    'no_promises' => [
        'Nous ne promettons pas une occupation immédiate : elle dépend des raccordements et des autorisations locales.',
        'Nous ne livrons pas partout sans vérification : l’accès et la zone sont confirmés pour chaque emplacement.',
        'Nous ne pouvons pas garantir que l’implantation ne nécessite pas d’autorisation : les règles diffèrent d’une commune à l’autre.',
        'Les raccordements aux réseaux ne sont pas inclus s’ils ne figurent pas explicitement dans la liste de ce que le prix comprend.',
    ],
    'guide_photos' => [
        'La voie d’accès, de la route principale jusqu’au terrain (passages étroits, virages, pentes).',
        'L’entrée du terrain : le portail, la clôture, la largeur libre.',
        'L’emplacement de la maison, sous deux ou trois angles, avec un repère d’échelle (une personne ou une voiture).',
        'Ce qui se trouve au-dessus du trajet et de l’emplacement de la maison : câbles, branches, débords de toit.',
        'Les points d’eau, d’électricité et d’évacuation, s’ils existent.',
        'La pente du terrain et le support préparé (s’il existe déjà).',
    ],
    'guide_responsibilities' => [
        'with_house' => 'Livré avec la maison',
        'you_prepare' => 'Vous préparez',
        'confirm_together' => 'Nous confirmons ensemble',
    ],
];
