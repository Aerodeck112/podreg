<?php

namespace App\Enums;

/** Stadiile din configuratorul vechi v1.0.2, păstrate. */
enum ProjectStage: string
{
    case LandAndProject = 'land_and_project';
    case LandNoProject = 'land_no_project';
    case Sketch = 'sketch';
    case FullConsulting = 'full_consulting';
    case Exploring = 'exploring';

    public function label(): string
    {
        return match ($this) {
            self::LandAndProject => 'Am teren și proiect',
            self::LandNoProject => 'Am teren, dar nu am proiect',
            self::Sketch => 'Am deja o schiță sau o idee',
            self::FullConsulting => 'Doresc consultanță completă',
            self::Exploring => 'Analizez momentan opțiunile',
        };
    }

    public static function fromLegacyLabel(?string $label): ?self
    {
        foreach (self::cases() as $c) {
            if ($label !== null && mb_strtolower(trim($label)) === mb_strtolower($c->label())) {
                return $c;
            }
        }

        return null;
    }

    public function hasLand(): bool
    {
        return in_array($this, [self::LandAndProject, self::LandNoProject], true);
    }

    public function hasProjectOrSketch(): bool
    {
        return in_array($this, [self::LandAndProject, self::Sketch], true);
    }
}
