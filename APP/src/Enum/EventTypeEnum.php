<?php

namespace App\Enum;

/**
 * What a production appointment is: rehearsal, main and dress rehearsals, set-up,
 * lighting, programming, photos or an event.
 */
enum EventTypeEnum: string
{
    case REHEARSAL = 'rehearsal';
    case MAIN_REHEARSAL_1 = 'hp1';
    case MAIN_REHEARSAL_2 = 'hp2';
    case DRESS_REHEARSAL = 'gp';
    case SETUP_TEARDOWN = 'setup_teardown';
    case LIGHTING = 'lighting';
    case PROGRAMMING = 'programming';
    case PHOTOS = 'photos';
    case EVENT = 'event';

    public function label(): string
    {
        return match ($this) {
            self::REHEARSAL => 'Probe',
            self::MAIN_REHEARSAL_1 => 'HP1',
            self::MAIN_REHEARSAL_2 => 'HP2',
            self::DRESS_REHEARSAL => 'GP',
            self::SETUP_TEARDOWN => 'Aufbau/Abbau',
            self::LIGHTING => 'Leuchten',
            self::PROGRAMMING => 'Programmieren',
            self::PHOTOS => 'Fotos',
            self::EVENT => 'Veranstaltung',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::REHEARSAL => 'lucide:music',
            self::MAIN_REHEARSAL_1, self::MAIN_REHEARSAL_2, self::DRESS_REHEARSAL => 'lucide:drama',
            self::SETUP_TEARDOWN => 'lucide:package',
            self::LIGHTING => 'lucide:lamp',
            self::PROGRAMMING => 'lucide:sliders-horizontal',
            self::PHOTOS => 'lucide:camera',
            self::EVENT => 'lucide:flag',
        };
    }
}
