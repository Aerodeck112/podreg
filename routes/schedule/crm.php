<?php

use App\Domain\Offers\QuoteApproval;
use Illuminate\Support\Facades\Schedule;

// Plasă de siguranță: pregătește ciornele de deviz care n-au apucat să fie create la primirea cererii.
// Nu trimite nimic — trimiterea cere „Aprob trimiterea” apăsat de un om.
Schedule::call(fn () => app(QuoteApproval::class)->prepareMissing())
    ->name('crm:prepare-missing-quotes')->everyFiveMinutes()->withoutOverlapping(5);
