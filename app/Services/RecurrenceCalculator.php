<?php

namespace App\Services;

use App\Enums\ScheduleFrequency;
use App\Support\DateHelper;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class RecurrenceCalculator
{
    public function nextOccurrence(
        CarbonInterface $anchorUtc,
        CarbonInterface $currentOccurrenceUtc,
        ScheduleFrequency $frequency,
        ?CarbonInterface $endDateLocal = null
    ): ?CarbonImmutable {
        if ($frequency === ScheduleFrequency::Once) {
            return null;
        }

        $tz = DateHelper::displayTimezone();
        $anchorLocal = CarbonImmutable::instance($anchorUtc)->setTimezone($tz);
        $currentLocal = CarbonImmutable::instance($currentOccurrenceUtc)->setTimezone($tz);

        $nextLocal = match ($frequency) {
            ScheduleFrequency::Daily => $currentLocal->addDay(),
            ScheduleFrequency::Weekly => $currentLocal->addWeek(),
            ScheduleFrequency::Monthly => $this->nextMonthlyLocal($anchorLocal, $currentLocal),
        };

        if ($endDateLocal !== null) {
            $endStr = CarbonImmutable::instance($endDateLocal)->format('Y-m-d');
            if ($nextLocal->format('Y-m-d') > $endStr) {
                return null;
            }
        }

        return $nextLocal->setTimezone('UTC');
    }

    public function firstOccurrenceOnOrAfter(
        CarbonInterface $anchorUtc,
        ScheduleFrequency $frequency,
        CarbonInterface $fromUtc,
        ?CarbonInterface $endDateLocal = null
    ): ?CarbonImmutable {
        $fromRounded = CarbonImmutable::instance($fromUtc)->setTimezone('UTC')->second(0);
        $candidate = CarbonImmutable::instance($anchorUtc)->setTimezone('UTC')->second(0);

        if ($endDateLocal !== null) {
            $tz = DateHelper::displayTimezone();
            $endStr = CarbonImmutable::instance($endDateLocal)->format('Y-m-d');
            if ($candidate->setTimezone($tz)->format('Y-m-d') > $endStr) {
                return null;
            }
        }

        if ($candidate->greaterThanOrEqualTo($fromRounded)) {
            return $candidate;
        }

        if ($frequency === ScheduleFrequency::Once) {
            return null;
        }

        $guard = 0;
        while ($candidate->lessThan($fromRounded) && $guard < 5000) {
            $guard++;
            $next = $this->nextOccurrence($anchorUtc, $candidate, $frequency, $endDateLocal);
            if ($next === null) {
                return null;
            }
            $candidate = $next;
        }

        return $candidate->greaterThanOrEqualTo($fromRounded) ? $candidate : null;
    }

    private function nextMonthlyLocal(CarbonImmutable $anchorLocal, CarbonImmutable $currentLocal): CarbonImmutable
    {
        $targetMonth = $currentLocal->startOfMonth()->addMonthNoOverflow();
        $clampedDay = min($anchorLocal->day, $targetMonth->daysInMonth);

        return $targetMonth
            ->day($clampedDay)
            ->setTime($anchorLocal->hour, $anchorLocal->minute, 0);
    }
}
