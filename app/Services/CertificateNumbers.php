<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Certificate numbers are a serial: 000001, 000002 ... Each kind of certificate has its own series and every
 * year starts again at 000001. They are not registration numbers. Staff can set where a series stands
 * (Certificate downloads > Certificate serial numbers), so numbers carry on from the last one issued elsewhere.
 */
class CertificateNumbers
{
    public const LENGTH = 6;

    public const TYPES = [
        'practising' => 'Practising certificate',
        'registration' => 'Registration certificate',
        'student' => 'Student certificate',
        'other' => 'Other services and institutions',
        'scmlt' => 'State Certified Medical Laboratory Technician',
        'scbtt' => 'State Certified Blood Transfusion Technician',
    ];

    /** The series a registration certificate's number comes from, by who it is for. */
    public static function registrationType($profession): string
    {
        $name = strtoupper(trim(preg_replace('/\s+/', ' ', (string) ($profession->profession->name ?? ''))));
        if (str_contains($name, 'STATE CERTIFIED') && str_contains($name, 'MEDICAL LABORATORY TECHNICIAN')) {
            return 'scmlt';
        }
        if (str_contains($name, 'STATE CERTIFIED') && str_contains($name, 'BLOOD TRANSFUSION TECHNICIAN')) {
            return 'scbtt';
        }

        return (int) $profession->customertype_id === 3 ? 'student' : 'registration';
    }

    public static function next($year = null, string $type = 'practising'): string
    {
        $type = array_key_exists($type, self::TYPES) ? $type : 'practising';
        $year = (int) ($year ?: date('Y'));
        if ($year < 2000 || $year > 2200) {
            $year = (int) date('Y');
        }

        return DB::transaction(function () use ($year, $type) {
            $row = DB::table('certificate_serials')->where('type', $type)->where('year', $year)->lockForUpdate()->first();
            if ($row) {
                $number = $row->last_number + 1;
                DB::table('certificate_serials')->where('id', $row->id)->update(['last_number' => $number, 'updated_at' => now()]);
            } else {
                $number = 1;
                DB::table('certificate_serials')->insert(['type' => $type, 'year' => $year, 'last_number' => 1, 'created_at' => now(), 'updated_at' => now()]);
            }

            return str_pad((string) $number, self::LENGTH, '0', STR_PAD_LEFT);
        });
    }

    public static function last(string $type, int $year): int
    {
        return (int) DB::table('certificate_serials')->where('type', $type)->where('year', $year)->value('last_number');
    }

    /** Where a series stands: the next certificate is this number plus one. */
    public static function set(string $type, int $year, int $last, ?int $userId = null): void
    {
        abort_unless(array_key_exists($type, self::TYPES), 422);
        DB::transaction(function () use ($type, $year, $last, $userId) {
            $row = DB::table('certificate_serials')->where('type', $type)->where('year', $year)->lockForUpdate()->first();
            if ($row) {
                DB::table('certificate_serials')->where('id', $row->id)->update(['last_number' => $last, 'updated_at' => now()]);
            } else {
                DB::table('certificate_serials')->insert(['type' => $type, 'year' => $year, 'last_number' => $last, 'created_at' => now(), 'updated_at' => now()]);
            }
            if ($row && (int) $row->last_number !== $last) {
                \Illuminate\Support\Facades\Log::info('Certificate serial changed', ['type' => $type, 'year' => $year, 'from' => $row->last_number, 'to' => $last, 'by' => $userId]);
            }
        });
    }

    /** True for a serial made here, e.g. 000399 */
    public static function isSerial($value): bool
    {
        return (bool) preg_match('/^\d{'.self::LENGTH.'}$/', trim((string) $value));
    }
}
