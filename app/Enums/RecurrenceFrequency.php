<?php

namespace App\Enums;

use Carbon\CarbonImmutable;

enum RecurrenceFrequency: string
{
    case Weekly = 'weekly';
    case Monthly = 'monthly';
    case Yearly = 'yearly';

    public function label(): string
    {
        return match ($this) {
            self::Weekly => 'Weekly',
            self::Monthly => 'Monthly',
            self::Yearly => 'Yearly',
        };
    }

    /**
     * The due date following $due. Months and years are counted from the
     * anchor, so a 31st that fell on 28 February returns to the 31st.
     */
    public function dateAfter(CarbonImmutable $anchor, CarbonImmutable $due): CarbonImmutable
    {
        return match ($this) {
            self::Weekly => $due->addWeek(),
            self::Monthly => $anchor->addMonthsNoOverflow(($due->year - $anchor->year) * 12 + $due->month - $anchor->month + 1),
            self::Yearly => $anchor->addYearsNoOverflow($due->year - $anchor->year + 1),
        };
    }
}
