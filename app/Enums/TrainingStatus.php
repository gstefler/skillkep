<?php

namespace App\Enums;

/** Where the learner stands in the course, as shown on billing reports. */
enum TrainingStatus: string
{
    case Enrolled = 'enrolled';
    case Started = 'started';
    case Completed = 'completed';
    case Unenrolled = 'unenrolled';

    public function label(): string
    {
        return match ($this) {
            self::Enrolled => 'Aktivált',
            self::Started => 'Megkezdett',
            self::Completed => 'Teljesített',
            self::Unenrolled => 'Megszüntetett',
        };
    }
}
