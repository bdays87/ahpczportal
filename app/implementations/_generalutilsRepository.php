<?php

namespace App\implementations;

use App\Interfaces\igeneralutilsInterface;
use App\Models\Registrationnumber;

class _generalutilsRepository implements igeneralutilsInterface
{
    /**
     * Create a new class instance.
     */
    protected $registrationnumber;

    public function __construct(Registrationnumber $registrationnumber)
    {
        $this->registrationnumber = $registrationnumber;
    }

    public function generateregistrationnumber()
    {
        try {
            $registrationnumber = $this->registrationnumber->where('year', date('Y'))->first();
            $number = 0;
            $increment = config('generalutils.registration_increment');
            if ($registrationnumber == null) {
                $registrationnumber = $this->registrationnumber->create([
                    'year' => date('Y'),
                    'number' => $increment,
                ]);
                $number = 1;
            } else {
                $number = $registrationnumber->number + $increment;
                $registrationnumber->update([
                    'number' => $number,
                ]);
            }
            $generatednumber = $number;

            return ['status' => 'success', 'message' => '', 'data' => $generatednumber];
        } catch (\Throwable $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function getregistrationnumber()
    {
        try {

        } catch (\Throwable $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function generateinvoice($id)
    {
        // Placeholder only: Invoice::created() replaces it with INV20261114 + the next number in sequence.
        return \App\Models\Invoice::NUMBER_PREFIX.'0';

    }

    public function generatereceiptnumber($id)
    {
        $year = date('Y');
        $randomnumber = rand(1000, 9999);

        return 'REC-'.$year.'-'.$randomnumber.'-'.$id;
    }

    public function generatecertificatenumber($year, $prefix, $id, $type = 'practising')
    {
        // A serial for the year (000001, 000002 ...) in the series of that kind of certificate; the prefix and id are no longer part of it
        return \App\Services\CertificateNumbers::next($year, $type);
    }
}
