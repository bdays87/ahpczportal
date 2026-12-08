<?php

namespace App\Http\Controllers;

use App\Support\Export\Datasets;
use App\Support\Export\OtherserviceImport;
use App\Support\Export\TableFile;
use Illuminate\Http\Request;

class ExportController extends Controller
{
    /** Every record of one list. */
    public function dataset(string $key, string $format)
    {
        $dataset = Datasets::all()[$key] ?? abort(404);
        abort_unless(Datasets::allowed($dataset), 403);
        @ini_set('memory_limit', '1024M');
        [$headings, $rows] = Datasets::data($key);

        return TableFile::download($dataset['title'], $headings, $rows, $format);
    }

    /** An empty file with the headings an import expects. */
    public function template(string $key, string $format)
    {
        $dataset = Datasets::all()[$key] ?? abort(404);
        abort_unless(isset($dataset['model']) && Datasets::allowed($dataset), 403);

        $rows = $key === 'otherservices' ? OtherserviceImport::templateRows($dataset['columns']) : [];

        return TableFile::download($dataset['title'].' import template', array_map([Datasets::class, 'heading'], $dataset['columns']), $rows, $format);
    }

    /** The table the person is looking at, sent back by their browser. */
    public function table(Request $request)
    {
        $data = $request->validate([
            'format' => 'required|in:'.implode(',', array_keys(TableFile::FORMATS)),
            'payload' => 'required|string|max:5000000',
        ]);
        $table = json_decode($data['payload'], true);
        abort_unless(is_array($table['headings'] ?? null) && is_array($table['rows'] ?? null) && count($table['headings']) <= 40, 422);

        $cell = fn ($v) => is_scalar($v) ? mb_substr((string) $v, 0, 1000) : '';
        $headings = array_map($cell, array_values($table['headings']));
        $rows = array_map(fn ($r) => array_map($cell, array_values((array) $r)), array_slice($table['rows'], 0, 10000));

        return TableFile::download(mb_substr((string) ($table['title'] ?? 'Report'), 0, 80), $headings, $rows, $data['format']);
    }
}
