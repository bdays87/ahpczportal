<?php

namespace App\Support\Export;

use Dompdf\Adapter\CPDF;
use Dompdf\Dompdf;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Turns headings and rows into a real PDF, Excel, CSV or text file carrying the Council's details.
 * The PDF is drawn directly rather than from HTML, so long lists stay quick.
 */
class TableFile
{
    public const FORMATS = [
        'pdf' => 'application/pdf',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'csv' => 'text/csv; charset=UTF-8',
        'txt' => 'text/plain; charset=UTF-8',
    ];

    public static function download(string $title, array $headings, array $rows, string $format): StreamedResponse
    {
        abort_unless(isset(self::FORMATS[$format]), 404);
        @ini_set('memory_limit', '1024M');
        @set_time_limit(300);

        $content = self::build($title, $headings, $rows, $format);
        $name = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($title)), '-') ?: 'export';

        return response()->streamDownload(fn () => print ($content), $name.'-'.date('Y-m-d_His').'.'.$format,
            ['Content-Type' => self::FORMATS[$format]]);
    }

    public static function build(string $title, array $headings, array $rows, string $format): string
    {
        return match ($format) {
            'pdf' => self::pdf($title, $headings, $rows),
            'xlsx' => self::xlsx($title, $headings, $rows),
            default => self::delimited($title, $headings, $rows, $format === 'csv' ? ',' : "\t"),
        };
    }

    /** Lines describing the Council and the report, shared by every format. */
    private static function header(string $title, int $count): array
    {
        $c = config('company');

        return [
            $c['name'],
            $c['address'],
            implode('  |  ', array_filter([$c['phone'], $c['email'], $c['website']])),
            $title,
            'Printed '.now()->format('d M Y H:i').(auth()->user() ? ' by '.trim(auth()->user()->name.' '.auth()->user()->surname) : '').'  |  '.$count.' record(s)',
        ];
    }

    /** Stops a spreadsheet program running a value that looks like a formula. */
    private static function safe(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) && ! is_numeric($value) ? "'".$value : $value;
    }

    private static function delimited(string $title, array $headings, array $rows, string $separator): string
    {
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");
        $write = function (array $cells) use ($out, $separator) {
            $cells = array_map(fn ($v) => self::safe((string) $v), $cells);
            if ($separator === "\t") {
                fwrite($out, implode("\t", array_map(fn ($v) => preg_replace('/[\t\r\n]+/', ' ', $v), $cells))."\r\n");
            } else {
                fputcsv($out, $cells, $separator, '"', '');
            }
        };
        foreach (self::header($title, count($rows)) as $line) {
            $write([$line]);
        }
        $write([]);
        $write($headings);
        foreach ($rows as $row) {
            $write($row);
        }
        rewind($out);

        return stream_get_contents($out);
    }

    private static function xlsx(string $title, array $headings, array $rows): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->setTitle(mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', $title), 0, 31) ?: 'Export');
        $last = Coordinate::stringFromColumnIndex(max(count($headings), 1));

        $r = 1;
        foreach (self::header($title, count($rows)) as $i => $line) {
            $sheet->setCellValueExplicit("A{$r}", $line, DataType::TYPE_STRING);
            $sheet->mergeCells("A{$r}:{$last}{$r}");
            if ($i === 0 || $i === 3) {
                $sheet->getStyle("A{$r}")->getFont()->setBold(true)->setSize($i === 0 ? 14 : 12);
            }
            $r++;
        }
        $head = ++$r;
        foreach (array_merge([$headings], $rows) as $row) {
            foreach (array_values($row) as $i => $value) {
                $value = (string) $value;
                // Plain numbers stay numbers; anything with a leading zero (phones, IDs) stays text
                $number = preg_match('/^-?(0|[1-9]\d{0,11})(\.\d+)?$/', $value);
                $sheet->setCellValueExplicit([$i + 1, $r], $value, $number ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
            }
            $r++;
        }
        $sheet->getStyle("A{$head}:{$last}{$head}")->getFont()->setBold(true);
        $sheet->getStyle("A{$head}:{$last}{$head}")->getFill()->setFillType('solid')->getStartColor()->setRGB('E5E7EB');
        foreach (array_values($headings) as $i => $heading) {
            $width = mb_strlen((string) $heading);
            foreach (array_slice($rows, 0, 200) as $row) {
                $width = max($width, mb_strlen((string) (array_values($row)[$i] ?? '')));
            }
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($i + 1))->setWidth(min($width + 3, 50));
        }
        $sheet->freezePane('A'.($head + 1));

        ob_start();
        (new Xlsx($book))->save('php://output');
        $book->disconnectWorksheets();

        return ob_get_clean();
    }

    private static function pdf(string $title, array $headings, array $rows): string
    {
        $dompdf = new Dompdf;
        $canvas = new CPDF(count($headings) > 14 ? 'a3' : 'a4', count($headings) > 5 ? 'landscape' : 'portrait', $dompdf);
        $metrics = $dompdf->getFontMetrics();
        $font = $metrics->getFont('helvetica');
        $bold = $metrics->getFont('helvetica', 'bold');

        $margin = 28;
        $width = $canvas->get_width() - 2 * $margin;
        $bottom = $canvas->get_height() - 40;
        $columns = max(count($headings), 1);
        $size = $columns > 12 ? 6 : ($columns > 8 ? 7 : 8);
        $pad = 3;
        // The core PDF fonts cover Western European text only
        $text = fn ($v) => (string) iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', preg_replace('/\s+/u', ' ', trim((string) $v)));
        $utf = fn (string $v) => (string) iconv('Windows-1252', 'UTF-8//IGNORE', $v);
        $measure = fn (string $v, $f, $s) => $metrics->getTextWidth($utf($v), $f, $s);

        // Column widths in proportion to what they hold
        $weights = [];
        foreach (array_values($headings) as $i => $heading) {
            $length = mb_strlen((string) $heading);
            foreach (array_slice($rows, 0, 100) as $row) {
                $length = max($length, mb_strlen((string) (array_values($row)[$i] ?? '')));
            }
            $weights[$i] = min(max($length, 4), 32);
        }
        $total = array_sum($weights) ?: 1;
        $widths = array_map(fn ($w) => $width * $w / $total, $weights);

        $wrap = function (string $value, float $room, $f) use ($measure, $size) {
            $lines = [];
            $line = '';
            foreach (explode(' ', $value) as $word) {
                $try = $line === '' ? $word : $line.' '.$word;
                if ($measure($try, $f, $size) <= $room) {
                    $line = $try;

                    continue;
                }
                if ($line !== '') {
                    $lines[] = $line;
                }
                while (strlen($word) > 1 && $measure($word, $f, $size) > $room) {
                    $cut = strlen($word) - 1;
                    while ($cut > 1 && $measure(substr($word, 0, $cut), $f, $size) > $room) {
                        $cut--;
                    }
                    $lines[] = substr($word, 0, $cut);
                    $word = substr($word, $cut);
                }
                $line = $word;
            }
            $lines[] = $line;

            return $lines;
        };

        $y = $margin;
        $logo = public_path((string) config('company.logo'));
        $header = self::header($title, count($rows));
        $indent = $margin;
        if (is_file($logo) && ($dim = @getimagesize($logo))) {
            $h = 46;
            $w = $h * $dim[0] / $dim[1];
            $canvas->image($logo, $margin, $y, $w, $h);
            $indent += $w + 10;
        }
        foreach ($header as $i => $line) {
            $s = [0 => 12, 3 => 11][$i] ?? 8;
            $canvas->text($indent, $y, $utf($text($line)), in_array($i, [0, 3], true) ? $bold : $font, $s);
            $y += $s + 3;
        }
        $y = max($y, $margin + 50) + 4;

        $row = function (array $cells, $f, bool $shade) use (&$y, $canvas, $widths, $wrap, $text, $utf, $size, $pad, $margin, $width) {
            $wrapped = [];
            foreach ($widths as $i => $w) {
                $wrapped[$i] = array_slice($wrap($text($cells[$i] ?? ''), $w - 2 * $pad, $f), 0, 6);
            }
            $height = max(array_map('count', $wrapped)) * ($size + 2) + 2 * $pad;
            if ($shade) {
                $canvas->filled_rectangle($margin, $y, $width, $height, [0.90, 0.91, 0.92]);
            }
            $x = $margin;
            foreach ($widths as $i => $w) {
                foreach ($wrapped[$i] as $n => $line) {
                    $canvas->text($x + $pad, $y + $pad + $n * ($size + 2), $utf($line), $f, $size);
                }
                $x += $w;
            }
            $y += $height;
            $canvas->line($margin, $y, $margin + $width, $y, [0.75, 0.75, 0.75], 0.4);
        };

        $head = array_values($headings);
        $row($head, $bold, true);
        foreach ($rows as $cells) {
            if ($y > $bottom - 3 * ($size + 2)) {
                $canvas->new_page();
                $y = $margin;
                $row($head, $bold, true);
            }
            $row(array_values($cells), $font, false);
        }
        if (! $rows) {
            $canvas->text($margin + $pad, $y + 6, 'No records.', $font, 9);
        }
        $canvas->page_text($canvas->get_width() - 100, $canvas->get_height() - 25, 'Page {PAGE_NUM} of {PAGE_COUNT}', $font, 7);

        return $canvas->output();
    }
}
