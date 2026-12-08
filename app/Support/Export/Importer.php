<?php

namespace App\Support\Export;

use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv;

/** Adds or updates setup lists from an Excel, CSV or text file. Nothing is ever deleted. */
class Importer
{
    /** @return array{created:int,updated:int,unchanged:int,errors:array} */
    public static function run(array $dataset, string $path, string $extension): array
    {
        $result = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'errors' => []];
        $extension = strtolower($extension);
        if (in_array($extension, ['csv', 'txt'], true)) {
            $reader = new Csv;
            $reader->setDelimiter($extension === 'txt' ? "\t" : ',');
        } else {
            $reader = IOFactory::createReaderForFile($path);
        }
        $reader->setReadDataOnly(true);
        $sheet = $reader->load($path)->getActiveSheet()->toArray(null, false, false, false);

        // Also removes the quote added on export to stop a value running as a formula
        $clean = fn ($v) => preg_replace('/^\'(?=[=+\-@])/', '', trim(str_replace("\xEF\xBB\xBF", '', (string) $v)));
        // Spacing and capitals do not make a different record
        $same = fn ($v) => mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $v)));
        $wanted = [];
        foreach ($dataset['columns'] as $column) {
            $wanted[strtolower(Datasets::heading($column))] = $column;
        }

        // The heading row is the first that has every identifying column, so an exported file can be re-imported
        $map = [];
        $start = null;
        foreach (array_slice($sheet, 0, 15, true) as $n => $row) {
            $found = [];
            foreach ($row as $i => $cell) {
                if (isset($wanted[strtolower($clean($cell))])) {
                    $found[$wanted[strtolower($clean($cell))]] = $i;
                }
            }
            if (! array_diff($dataset['match'], array_keys($found))) {
                [$map, $start] = [$found, $n];
                break;
            }
        }
        if ($start === null) {
            $result['errors'][] = 'The file needs these column headings: '.implode(', ', array_map([Datasets::class, 'heading'], $dataset['columns']));

            return $result;
        }

        $ids = [];
        foreach (array_keys($map) as $column) {
            if (Datasets::isLookup($column)) {
                $ids[$column] = array_flip(array_map($same, Datasets::names($column)));
            }
        }
        $idcolumn = null;
        foreach ($sheet[$start] as $i => $cell) {
            if (strtolower($clean($cell)) === 'id') {
                $idcolumn = $i;
            }
        }
        $key = fn ($values) => implode('|', array_map(fn ($c) => $same($values[$c] ?? ''), $dataset['match']));
        $existing = $dataset['model']::all()->groupBy($key);

        foreach (array_slice($sheet, $start + 1, null, true) as $n => $row) {
            $values = [];
            $problem = null;
            foreach ($map as $column => $i) {
                $value = $clean($row[$i] ?? '');
                if ($value !== '' && isset($ids[$column])) {
                    $id = $ids[$column][$same($value)] ?? null;
                    if ($id === null) {
                        $problem = Datasets::heading($column)." '{$value}' does not exist";
                    }
                    $value = $id;
                }
                if ($value !== '' && $value !== null) {
                    $values[$column] = $value;
                }
            }
            if (! $values && ! $problem) {
                continue;
            }
            foreach ($dataset['match'] as $column) {
                if (! isset($values[$column])) {
                    $problem ??= Datasets::heading($column).' is empty';
                }
            }
            if ($problem) {
                $result['errors'][] = 'Row '.($n + 1).': '.$problem;

                continue;
            }

            try {
                // Rows sharing a name are told apart by the ID in an exported file
                $matches = $existing->get($key($values), collect());
                $record = ($idcolumn !== null ? $matches->firstWhere('id', (int) ($row[$idcolumn] ?? 0)) : null)
                    ?? $matches->first() ?? new $dataset['model'];
                $new = ! $record->exists;
                // The Sage code is kept on the Sage items page, not on the service itself
                $sagecode = $values['sageitemcode'] ?? null;
                unset($values['sageitemcode']);
                if ($record instanceof \App\Models\Otherservice) {
                    [$values, $wrong] = OtherserviceImport::prepare($values, $new);
                    if ($wrong) {
                        $result['errors'][] = 'Row '.($n + 1).': '.$wrong;

                        continue;
                    }
                }
                $changes = $new ? $values : array_filter($values, fn ($v, $c) => $same($v) !== $same($record->getAttribute($c)), ARRAY_FILTER_USE_BOTH);
                if ($changes) {
                    $record->forceFill($changes)->save();
                }
                $coded = $sagecode !== null && $record instanceof \App\Models\Otherservice && OtherserviceImport::sageCode($record, (string) $sagecode);
                if (! $changes && ! $coded) {
                    $result['unchanged']++;

                    continue;
                }
                if ($new) {
                    $existing->put($key($values), collect([$record]));
                }
                $result[$new ? 'created' : 'updated']++;
            } catch (\Throwable $e) {
                Log::warning('Import row failed', ['row' => $n + 1, 'error' => $e->getMessage()]);
                $result['errors'][] = 'Row '.($n + 1).': could not be saved. Check that every required column is filled in.';
            }
        }

        return $result;
    }
}
