<?php

namespace App\Support\Export;

use App\Models\Otherservice;
use App\Models\SageItemCode;

/** What is particular to importing other services: yes/no wording, defaults and the Sage item code. */
class OtherserviceImport
{
    private const EXPIRY = ['MONTHLY', 'QUARTERLY', 'ANNUAL', 'LIFETIME'];

    /** The Council's Sage items that are not already billed by another part of the portal. */
    private const SUGGESTED = [
        '1000/102/012' => 'Reg Of Health Institutions / Change Of Reg. Conditions', '1000/102/013' => 'Reg Of Collection Points',
        '1000/102/017' => 'Registration Of Medical Research', '1000/102/018' => 'Building Levy - New registrations',
        '1000/102/097' => 'Multi Discip Lab Reg fee', '1000/102/098' => 'Training Institution registration',
        '1000/103/020' => 'Penalties - Med.Lab', '1000/103/0201' => 'Penalties - Med.Lab.Practitioners',
        '1000/103/021' => 'Members Collaborating With Unregistered Person', '1000/103/022' => 'Non Compliance - Employment Of Unregistered Persons',
        '1000/103/023' => 'Non Compliance - Operating Before Registration', '1000/103/024' => 'Disciplinary Fees (Unethical Conduct)',
        '1000/104/026' => 'Provisional Registration Examination Fees', '1000/104/027' => 'SCMLT Examination Fees',
        '1000/105/028' => 'Rapid HIV training workshops', '1000/105/029' => 'My-CPD Workshops', '1000/105/030' => 'Rapid HIV training workshops (Council)',
        '1002' => 'Counsellors - Letter of competence', '1003' => 'National Certification Audit Fees',
        '1004' => 'Application For Designated Health Institution (DHI)', '1005' => 'Training Institution Inspections',
        '1006' => 'Transfer From Provisional To Permanent', '1007' => 'Open Practising Certificate', '1008' => 'Certificate Of Good Standing',
        '1009' => 'Qualifying Certificate - SCMLT', '1010' => 'Other resource mobilization sundry income',
        '1011' => 'Additional Qualification Certificate Fee', '1012' => 'Donations Fee', '1013' => 'Facility Hire', '1014' => 'Inspection Fee',
    ];

    /** Rows for the template: suggested services not yet captured, waiting for an amount. */
    public static function templateRows(array $columns): array
    {
        $have = Otherservice::pluck('name')->map(fn ($n) => mb_strtolower(trim($n)))->all();
        $rows = [];
        foreach (self::SUGGESTED as $code => $name) {
            if (in_array(mb_strtolower($name), $have, true)) {
                continue;
            }
            $values = ['name' => $name, 'currency_id' => 'USD', 'generalledger' => (string) $code, 'sageitemcode' => (string) $code,
                'generatecertificate' => 'NO', 'requireapproval' => 'NO', 'expiretype' => 'LIFETIME', 'practisingonly' => 'NO',
                'requiretradename' => 'NO', 'isinstitution' => 'NO'];
            $rows[] = array_map(fn ($c) => $values[$c] ?? '', $columns);
        }

        return $rows;
    }

    /** @return array{0: array, 1: ?string} the values to save, and what is wrong with the row */
    public static function prepare(array $values, bool $new): array
    {
        foreach (['generatecertificate' => ['YES', 'NO'], 'requireapproval' => ['YES', 'NO'], 'practisingonly' => ['YES', 'NO'],
            'requiretradename' => ['Y', 'N'], 'isinstitution' => ['Y', 'N']] as $column => [$yes, $no]) {
            if (isset($values[$column])) {
                $values[$column] = str_starts_with(strtoupper((string) $values[$column]), 'Y') ? $yes : $no;
            } elseif ($new) {
                $values[$column] = $no;
            }
        }
        if (isset($values['expiretype'])) {
            $values['expiretype'] = strtoupper((string) $values['expiretype']);
            if (! in_array($values['expiretype'], self::EXPIRY, true)) {
                return [$values, 'Expire type must be one of '.implode(', ', self::EXPIRY)];
            }
        } elseif ($new) {
            $values['expiretype'] = 'LIFETIME';
        }
        if (isset($values['amount'])) {
            $amount = str_replace([',', ' '], '', (string) $values['amount']);
            if (! is_numeric($amount) || $amount < 0) {
                return [$values, 'Amount must be a number'];
            }
            $values['amount'] = $amount;
        } elseif ($new) {
            return [$values, 'Amount is empty'];
        }
        if ($new && ! isset($values['currency_id'])) {
            return [$values, 'Currency is empty'];
        }

        return [$values, null];
    }

    /** Sets the service's code on the Sage items page. True if it changed. */
    public static function sageCode(Otherservice $service, string $code): bool
    {
        if (! auth()->user()?->can('sageitems.modify')) {
            return false;
        }
        $row = SageItemCode::firstOrNew(['kind' => 'service', 'profession_id' => null, 'otherservice_id' => $service->id]);
        if ($row->item_code === $code) {
            return false;
        }
        $row->item_code = mb_substr($code, 0, 60);
        $row->save();

        return true;
    }
}
