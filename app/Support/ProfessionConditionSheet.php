<?php

namespace App\Support;

use App\Models\Customertype;
use App\Models\Profession;
use App\Models\Professioncondition;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Bulk profession conditions: an Excel template with one row per profession and
 * register (customer type), already holding any condition captured so far, and
 * the import that writes the filled-in sheet back.
 *
 * Rows are matched on the two id columns; the name columns are only there to read.
 */
class ProfessionConditionSheet
{
    public const HEADERS = ['Profession ID', 'Profession', 'Prefix', 'Register ID', 'Register', 'Condition'];

    /**
     * Build the template and return the path of a temporary .xlsx file.
     */
    public static function template(): string
    {
        $professions = Profession::orderBy('name')->get(['id', 'name', 'prefix']);
        $registers = Customertype::orderBy('id')->get(['id', 'name']);
        $existing = Professioncondition::all()->groupBy(fn ($c) => $c->profession_id.'-'.$c->customertype_id);

        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('Conditions');
        $sheet->fromArray(self::HEADERS, null, 'A1');

        $row = 2;
        foreach ($professions as $profession) {
            foreach ($registers as $register) {
                $sheet->setCellValue('A'.$row, $profession->id);
                $sheet->setCellValueExplicit('B'.$row, $profession->name, DataType::TYPE_STRING);
                $sheet->setCellValueExplicit('C'.$row, (string) $profession->prefix, DataType::TYPE_STRING);
                $sheet->setCellValue('D'.$row, $register->id);
                $sheet->setCellValueExplicit('E'.$row, $register->name, DataType::TYPE_STRING);
                $sheet->setCellValueExplicit('F'.$row, (string) $existing->get($profession->id.'-'.$register->id)?->first()?->condition, DataType::TYPE_STRING);
                $row++;
            }
        }

        // Header styling, widths, frozen header, wrapped condition column.
        $last = $row - 1;
        $sheet->getStyle('A1:F1')->getFont()->setBold(true);
        $sheet->getStyle('A1:F1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E8F3E0');
        $sheet->getStyle('A2:E'.$last)->getFont()->getColor()->setRGB('6B7280'); // read-only look
        $sheet->getStyle('F2:F'.$last)->getAlignment()->setWrapText(true);
        foreach (['A' => 13, 'B' => 38, 'C' => 11, 'D' => 12, 'E' => 30, 'F' => 80] as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }
        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:F'.$last);

        $help = $book->createSheet()->setTitle('How to use');
        $help->fromArray([
            ['How to fill in this template'],
            ['1. On the Conditions sheet, type the condition for each profession and register in column F (Condition).'],
            ['2. Do not change the Profession ID or Register ID columns: rows are matched on them.'],
            ['3. Conditions already in the system are filled in. Change one to update it.'],
            ['4. Leave a Condition empty to skip that row. Importing never deletes a condition.'],
            ['5. Use "Nil" where a register has no condition.'],
            ['6. Save the file and import it from Management > Professions > Import Conditions.'],
        ]);
        $help->getStyle('A1')->getFont()->setBold(true);
        $help->getColumnDimension('A')->setWidth(110);
        $book->setActiveSheetIndex(0);

        $path = tempnam(sys_get_temp_dir(), 'conditions').'.xlsx';
        (new Xlsx($book))->save($path);

        return $path;
    }

    /**
     * Import a filled-in template (.xlsx, .xls or .csv). Creates or updates one
     * condition per profession + register; empty conditions are skipped.
     *
     * @return array{created:int, updated:int, unchanged:int, skipped:int, errors:string[]}
     */
    public static function import(string $path): array
    {
        $rows = IOFactory::load($path)->getSheet(0)->toArray(null, true, true, false);
        $result = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'errors' => []];

        if (empty($rows)) {
            $result['errors'][] = 'The file is empty.';

            return $result;
        }

        // Find the columns by header name so a re-ordered sheet still imports.
        $header = array_map(fn ($h) => strtolower(trim((string) $h)), $rows[0]);
        $col = fn (string $name) => array_search(strtolower($name), $header, true);
        [$pcol, $rcol, $ccol] = [$col('Profession ID'), $col('Register ID'), $col('Condition')];
        if ($pcol === false || $rcol === false || $ccol === false) {
            $result['errors'][] = 'Columns "Profession ID", "Register ID" and "Condition" are required. Download a fresh template and fill that in.';

            return $result;
        }

        $professions = Profession::pluck('name', 'id');
        $registers = Customertype::pluck('name', 'id');

        DB::transaction(function () use ($rows, $pcol, $rcol, $ccol, $professions, $registers, &$result) {
            $seen = [];
            foreach (array_slice($rows, 1, null, true) as $i => $row) {
                $line = $i + 1;
                $condition = trim((string) ($row[$ccol] ?? ''));
                $professionId = (int) ($row[$pcol] ?? 0);
                $registerId = (int) ($row[$rcol] ?? 0);

                if ($condition === '' && ! $professionId && ! $registerId) {
                    continue; // blank line
                }
                if ($condition === '') {
                    $result['skipped']++;

                    continue;
                }
                if (! $professions->has($professionId)) {
                    $result['errors'][] = "Row {$line}: profession ID '{$row[$pcol]}' does not exist.";

                    continue;
                }
                if (! $registers->has($registerId)) {
                    $result['errors'][] = "Row {$line}: register ID '{$row[$rcol]}' does not exist.";

                    continue;
                }
                $key = $professionId.'-'.$registerId;
                if (isset($seen[$key])) {
                    $result['errors'][] = "Row {$line}: {$professions[$professionId]} / {$registers[$registerId]} appears twice; the first row was used.";

                    continue;
                }
                $seen[$key] = true;

                $current = Professioncondition::where('profession_id', $professionId)->where('customertype_id', $registerId)->first();
                if (! $current) {
                    $new = new Professioncondition;
                    $new->profession_id = $professionId;
                    $new->customertype_id = $registerId;
                    $new->condition = $condition;
                    $new->save();
                    $result['created']++;
                } elseif ($current->condition !== $condition) {
                    $current->condition = $condition;
                    $current->save();
                    $result['updated']++;
                } else {
                    $result['unchanged']++;
                }
            }
        });

        return $result;
    }
}
