<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Certificate numbers are a serial: 000001, 000002 ... counted separately for each year, so every
 * year starts again at 000001. One series is shared by every kind of certificate. They are not
 * registration numbers.
 */
class CertificateNumbers
{
    public const LENGTH = 6;

    public static function next($year = null): string
    {
        $year = (int) ($year ?: date('Y'));
        if ($year < 2000 || $year > 2200) {
            $year = (int) date('Y');
        }

        return DB::transaction(function () use ($year) {
            $row = DB::table('certificate_sequences')->where('year', $year)->lockForUpdate()->first();
            if ($row) {
                $number = $row->last_number + 1;
                DB::table('certificate_sequences')->where('year', $year)->update(['last_number' => $number, 'updated_at' => now()]);
            } else {
                $number = 1;
                DB::table('certificate_sequences')->insert(['year' => $year, 'last_number' => 1, 'created_at' => now(), 'updated_at' => now()]);
            }

            return str_pad((string) $number, self::LENGTH, '0', STR_PAD_LEFT);
        });
    }

    /** True for a serial made here, e.g. 000399 */
    public static function isSerial($value): bool
    {
        return (bool) preg_match('/^\d{'.self::LENGTH.'}$/', trim((string) $value));
    }
}
