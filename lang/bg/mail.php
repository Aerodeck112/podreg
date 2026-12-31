<?php

// Теми на имейлите и общи редове — български (учтива форма). Същите ключове като в lang/ro/mail.php.
// ⚠ Необходима е редакция от носител на езика (авансово плащане, оферта, без ДДС).
return [
    'lead' => [
        'client_confirmation' => ['subject' => 'Регистрирахме Вашето запитване към PODREG – :reference'],
        'internal_notification' => ['subject' => 'Ново запитване :reference'],
    ],
    'offer' => [
        'sent' => ['subject' => 'Оферта от PODREG :reference'],
        'client_response_internal' => ['subject' => 'Отговор на клиента по оферта :reference'],
    ],
    'order' => [
        'placed_client' => ['subject' => 'Вашата поръчка от PODREG :reference – инструкции за плащане'],
        'placed_internal' => ['subject' => 'Нова поръчка :reference (в очакване на плащане)'],
        'proof_received_internal' => ['subject' => 'Качено доказателство за превод – :reference (за проверка по извлечението)'],
        'payment_confirmed' => ['subject' => 'Потвърдихме постъпването на плащането за поръчка :reference'],
        'reservation_expired' => ['subject' => 'Резервацията за поръчка :reference изтече'],
        'reservation_expired_internal' => ['subject' => 'Изтекла резервация – :reference (наличността е освободена)'],
        'cancelled' => ['subject' => 'Поръчка :reference е анулирана'],
        'status_changed' => ['subject' => 'Новини за поръчка :reference'],
        'logistics_quoted' => ['subject' => 'Разходът за доставка е потвърден – можете да продължите поръчката (:reference)'],
        'exception_internal' => ['subject' => 'ВНИМАНИЕ: плащане след изтичане на резервацията – :reference'],
        'bank_account_changed' => ['subject' => 'ПРЕДУПРЕЖДЕНИЕ: банковата сметка за постъпления е променена (:reference)'],
    ],
    'common' => [
        'greeting' => 'Здравейте, :name.',
        'reference' => 'Референция на запитването',
        'call' => 'Обадете се',
        'not_contract' => 'Оценката е ориентировъчна и не представлява договорна оферта. За окончателната оферта е необходим анализ на проекта и на условията на мястото.',
        'kit_scope' => 'Получавате дървените елементи, подготвени за самостоятелен монтаж. Транспортът и монтажът на място се изчисляват отделно.',
        'generic_scope' => 'Оценката включва материалите и труда за предварителен монтаж при производителя. Транспортът и монтажът на мястото не са включени.',
        'estimate' => 'Ориентировъчна стойност',
        'vat_excluded' => 'без ДДС',
        'vat_included' => 'с включен ДДС',
        'vat_unknown' => 'режимът на ДДС се потвърждава в офертата',
        'requires_offer' => 'Избраната конфигурация изисква оферта. Консултант на PODREG ще се свърже с Вас с подробности.',
        'from' => 'от',
    ],
];
