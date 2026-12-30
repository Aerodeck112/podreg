<?php

namespace App\Enums;

enum ConstructionType: string
{
    case House = 'house';
    case Cabin = 'cabin';
    case GardenHouse = 'garden_house';
    case TinyHouse = 'tiny_house';
    case Stairs = 'stairs';
    case Terrace = 'terrace';
    case Gazebo = 'gazebo';
    case Carport = 'carport';
    case Observatory = 'observatory';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::House => 'Casă din lemn', self::Cabin => 'Cabană', self::GardenHouse => 'Căsuță de grădină',
            self::TinyHouse => 'Tiny House', self::Stairs => 'Scară interioară', self::Terrace => 'Terasă',
            self::Gazebo => 'Foișor', self::Carport => 'Carport', self::Observatory => 'Observator', self::Other => 'Altă construcție',
        };
    }
}
