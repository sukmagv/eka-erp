<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streaming CSV download (session 11).
 *
 * Rows are written one at a time from a lazy cursor, so exporting a
 * large table never loads it all into memory. A UTF-8 BOM is written
 * first so Excel opens Indonesian text cleanly instead of mangling it.
 * Money stays a plain number (no "Rp", no thousand separators) so the
 * cells stay usable in spreadsheet formulas.
 */
class CsvExport
{
    /**
     * @param  string  $name  Base filename, e.g. "products" (date + .csv appended)
     * @param  string[]  $headers
     * @param  Builder  $query  Filtered query; ordering should already be applied
     * @param  callable  $row  Maps a model to an array of cell values
     */
    public static function download(string $name, array $headers, Builder $query, callable $row): StreamedResponse
    {
        $filename = $name.'-'.now()->toDateString().'.csv';

        return response()->streamDownload(function () use ($headers, $query, $row) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel
            fputcsv($out, $headers);

            // Chunked (500 at a time) so memory stays flat and the
            // index page's ordering is preserved.
            $query->chunk(500, function ($models) use ($out, $row) {
                foreach ($models as $model) {
                    fputcsv($out, $row($model));
                }
            });

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /** Plain spreadsheet-friendly number: 462500 or 462500.50, never "Rp 462.500". */
    public static function money(float|string|null $value): string
    {
        $number = (float) $value;

        return rtrim(rtrim(number_format($number, 2, '.', ''), '0'), '.') ?: '0';
    }
}
