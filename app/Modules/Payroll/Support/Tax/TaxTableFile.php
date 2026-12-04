<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Support\Tax;

use InvalidArgumentException;

/**
 * Parses Skatteverket's text file of general tax tables. Record layout
 * (postbeskrivning allmänna tabeller 2026): position 1–2 period (30 =
 * month, 14 = two weeks), 3 "B" amount or "%" percent, 4–5 table number,
 * 6–12 lowest income, 13–19 highest income (blank = no upper bound), then
 * six fields of five characters, one per column (positions 20–49).
 *
 * The 2023 tables had seven columns: Skatteverket's postbeskrivning of
 * 2022-10-27 ("7 kolumner") adds column 7 at position 50, five characters
 * (SEVEN_COLUMN_LAYOUTS). From 1 January 2027 Skatteverket introduces a new
 * column again, for pay to people born 1960, but had not published the
 * record layout of the 2027 file on 2026-12-04. A text file with a seventh
 * column is therefore read only for a year whose layout is published, or
 * when NONOX wrote the lines itself from Skatteverket's open data, where
 * every column is a named field ("kolumn 7") and no position is guessed.
 * TODO(legal-verify): add 2027 to SEVEN_COLUMN_LAYOUTS once Skatteverket's
 * postbeskrivning for 2027 confirms the new column at position 50.
 */
final class TaxTableFile
{
    /**
     * Years whose published record layout has a seventh column, with the
     * postbeskrivning it comes from.
     *
     * @var array<int, string>
     */
    public const array SEVEN_COLUMN_LAYOUTS = [
        2023 => 'https://www.skatteverket.se/download/18.1997e70d1848dabbac93544/1708607371355/Postbeskrivning%20allm%C3%A4nna%20tabeller%20-%207%20kolumner.pdf',
    ];

    /**
     * @return list<array{period_type: string, table_no: int, column_no: int, income_from: int, income_to: ?int, value_type: string, value: int}>
     *
     * @throws InvalidArgumentException on any line that does not follow the layout
     */
    public static function parse(string $contents, bool $allowSeventhColumn = false): array
    {
        $contents = (string) preg_replace('/^\xEF\xBB\xBF/', '', $contents);
        $rows = [];
        $columns = null;

        foreach (preg_split('/\r\n|\r|\n/', $contents) ?: [] as $index => $line) {
            // Every field ends in a digit, so trailing spaces are padding: they must never read as a seventh column of zeros.
            $line = rtrim($line, ' ');

            if (trim($line) === '') {
                continue;
            }

            if (! preg_match('/^(30|14)([B%])(\d{2})([ \d]{7})([ \d]{7})((?:[ \d]{5}){6,7})$/', $line, $match)) {
                throw new InvalidArgumentException('Line '.($index + 1).' does not follow the record layout.');
            }

            $values = str_split($match[6], 5);
            $columns ??= count($values);

            if (count($values) !== $columns) {
                throw new InvalidArgumentException('Line '.($index + 1).' has '.count($values)." columns where the lines before have {$columns}.");
            }

            if ($columns === 7 && ! $allowSeventhColumn) {
                throw new InvalidArgumentException("The file has a seventh column, and Skatteverket's record layout with seven columns is not published for this year. Fetch the tables from Skatteverket's open data instead (--download).");
            }

            $from = trim($match[4]);
            $to = trim($match[5]);

            if ($from === '') {
                throw new InvalidArgumentException('Line '.($index + 1).' has no lowest income.');
            }

            foreach ($values as $offset => $value) {
                $rows[] = [
                    'period_type' => $match[1] === '30' ? 'MONTH' : 'TWO_WEEKS',
                    'table_no' => (int) $match[3],
                    'column_no' => $offset + 1,
                    'income_from' => (int) $from,
                    'income_to' => $to === '' ? null : (int) $to,
                    'value_type' => $match[2] === 'B' ? 'AMOUNT' : 'PERCENT',
                    'value' => (int) trim($value),
                ];
            }
        }

        return $rows;
    }
}
