<?php

/*
 | Texte structurate ale magazinului (Tiny House 22 m²). Textele scurte de interfață folosesc __('text RO').
 | Nimic de aici nu descrie dotări, dimensiuni, prețuri sau garanții: acestea vin numai din fișa aprobată a produsului.
 */
return [
    'steps' => [
        ['key' => 'access', 'title' => 'Accesul camionului', 'text' => 'Casa ajunge pe camion. Verificăm împreună drumul până la locul ei: lățimea, curbele strânse, pantele, podurile, cablurile și crengile joase. Dacă nu ești sigur, alege „Nu știu” și trimite-ne fotografii — stabilim soluția înainte de programare.'],
        ['key' => 'ground', 'title' => 'Terenul și suportul', 'text' => 'Locul casei trebuie pregătit înainte de livrare. Tipul de suport și cotele lui sunt cele din fișa produsului și se confirmă în scris înainte de programarea transportului.'],
        ['key' => 'unloading', 'title' => 'Descărcarea', 'text' => 'Descărcarea se face cu utilajul stabilit la verificarea livrării. Costul ei apare separat în calcul, nu ascuns în prețul casei.'],
        ['key' => 'placing', 'title' => 'Amplasarea', 'text' => 'Casa se așază pe suportul pregătit, în poziția stabilită împreună. Spune-ne din timp orientarea dorită și pe unde vin racordurile.'],
        ['key' => 'water', 'title' => 'Apa', 'text' => 'Racordarea la apă se pregătește pe teren. Dacă nu apare explicit la „Vine cu casa”, este în sarcina ta. Îți spunem unde este punctul de racord al casei.'],
        ['key' => 'power', 'title' => 'Curentul', 'text' => 'Alimentarea cu energie electrică până la casă se pregătește pe teren, cu un electrician autorizat. Cerințele de racordare sunt cele din fișa produsului.'],
        ['key' => 'drain', 'title' => 'Evacuarea', 'text' => 'Evacuarea apelor uzate (canalizare sau altă soluție permisă local) se pregătește pe teren. Verifică la primărie ce avize sunt necesare pentru amplasare și racorduri.'],
        ['key' => 'handover', 'title' => 'Predarea', 'text' => 'La predare verificăm împreună casa și semnăm procesul-verbal. Condițiile de garanție sunt cele din documentele comenzii.'],
    ],
    'no_promises' => [
        'Nu promitem locuire imediată: depinde de racorduri și de avizele locale.',
        'Nu livrăm oriunde fără verificare: accesul și zona se confirmă pentru fiecare amplasament.',
        'Nu putem garanta că amplasarea nu cere autorizații: regulile diferă de la o localitate la alta.',
        'Racordările la utilități nu sunt incluse dacă nu apar explicit în lista cu ce include prețul.',
    ],
    'guide_photos' => [
        'Drumul de acces, de la șoseaua principală până la teren (porțiunile înguste, curbele, pantele).',
        'Intrarea pe teren: poarta, gardul, lățimea liberă.',
        'Locul casei, din două-trei unghiuri, cu un reper de mărime (o persoană sau o mașină).',
        'Ce este deasupra traseului și a locului casei: cabluri, crengi, streșini.',
        'Punctele de apă, curent și evacuare, dacă există.',
        'Panta terenului și suportul pregătit (dacă există deja).',
    ],
    'guide_responsibilities' => [
        'with_house' => 'Vine cu casa',
        'you_prepare' => 'Pregătești tu',
        'confirm_together' => 'Confirmăm împreună',
    ],
];
