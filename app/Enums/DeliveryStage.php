<?php

namespace App\Enums;

/** Stadiul livrării e separat de tipul construcției. O fotografie din portofoliu NU înseamnă stoc. */
enum DeliveryStage: string
{
    case Kit = 'kit';                       // elemente pregătite pentru automontaj
    case ExecutedProject = 'executed_project'; // lucrare realizată (portofoliu / model de pornire)
    case FinishedProduct = 'finished_product'; // produs finit cu SKU și stoc

    public function label(): string
    {
        return match ($this) {
            self::Kit => 'Kit pentru automontaj',
            self::ExecutedProject => 'Proiect executat',
            self::FinishedProduct => 'Produs finit',
        };
    }
}
