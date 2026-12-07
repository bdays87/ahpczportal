<?php

namespace App\Services;

use App\Models\Mycdp;

/** Whether a practitioner has enough CPD points, backed by evidence, to have a renewal approved. */
class CpdRequirement
{
    public static function minimum(): int
    {
        return (int) config('certificates.cpd_minimum_points', 25);
    }

    /**
     * Points counted are the ones staff have assessed (PROCESSED) and that have evidence attached,
     * for the renewal year and the year before it.
     *
     * @return array{points: float, required: int, met: bool, missing: float, entries: int}
     */
    public static function check(int $customerprofessionId, int|string $year): array
    {
        $entries = Mycdp::where('customerprofession_id', $customerprofessionId)
            ->whereIn('year', [(int) $year - 1, (int) $year])
            ->where('status', 'PROCESSED')
            ->whereHas('attachments')
            ->get();

        $points = (float) $entries->sum('points');
        $required = self::minimum();

        return [
            'points' => $points,
            'required' => $required,
            'met' => $points >= $required,
            'missing' => max(0, $required - $points),
            'entries' => $entries->count(),
        ];
    }

    public static function message(array $check): string
    {
        return 'CPD requirement not met: '.rtrim(rtrim(number_format($check['points'], 1), '0'), '.').' of '.$check['required']
            .' points with evidence. The practitioner must submit evidence of at least '.$check['required'].' CPD points before the subscription can be approved.';
    }
}
