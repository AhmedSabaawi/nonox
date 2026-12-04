<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Support\Tax;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

/**
 * Fetches a year's general monthly tax tables from Skatteverket's open data
 * (the RowStore dataset behind "Skattetabeller för månadslön" on
 * Skatteverket's developer portal) and writes them in the record layout of
 * the official text file, so they pass through exactly the same checks in
 * TaxTableFile and TaxTableImporter as a downloaded file. The download
 * links on skatteverket.se change every year; the dataset address does not.
 *
 * Every row has the fields "kolumn 1" to "kolumn 7"; "kolumn 7" is empty in
 * the years with six columns (2024–2026) and filled in years with seven
 * (2023, and from 2027 the new column for people born 1960). A seventh
 * column is written at position 50, five characters, as in Skatteverket's
 * record layout with seven columns (TaxTableFile::SEVEN_COLUMN_LAYOUTS). A
 * year must have it on every row or on none.
 */
final class TaxTableOpenData
{
    public const string URL = 'https://skatteverket.entryscape.net/rowstore/dataset/88320397-5c32-4c16-ae79-d36d95b17b95/json';

    private const int PAGE = 100;

    private const int MAX_PAGES = 1000;

    /**
     * The year's tables as text in the record layout, or null when
     * Skatteverket has not published the year yet.
     *
     * @throws InvalidArgumentException on an answer that does not look like the dataset
     * @throws RequestException|ConnectionException when Skatteverket cannot be reached
     */
    public function fetch(int $year): ?string
    {
        /** @var list<array<array-key, mixed>> $rows */
        $rows = [];
        $total = 0;

        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $response = Http::acceptJson()->timeout(30)->retry(3, 1000)->get(self::URL, ['år' => $year, '_limit' => self::PAGE, '_offset' => $page * self::PAGE]);
            $response->throw();
            $total = $page === 0 ? (int) $response->json('resultCount') : $total;
            $pageRows = (array) $response->json('results', []);

            foreach ($pageRows as $row) {
                $rows[] = (array) $row;
            }

            if ($pageRows === [] || count($rows) >= $total) {
                break;
            }
        }

        if ($total === 0) {
            return null;
        }

        if (count($rows) !== $total) {
            throw new InvalidArgumentException("Skatteverket's open data gave ".count($rows)." of {$total} rows for {$year}.");
        }

        $columns = array_filter($rows, fn (array $row): bool => trim((string) ($row['kolumn 7'] ?? '')) !== '') === [] ? 6 : 7;

        return implode("\n", array_map(fn (array $row): string => $this->line($row, $year, $columns), $rows))."\n";
    }

    /**
     * @param  array<array-key, mixed>  $row
     */
    private function line(array $row, int $year, int $columnCount): string
    {
        if ((string) ($row['år'] ?? '') !== (string) $year) {
            throw new InvalidArgumentException("Skatteverket's open data returned a row for another year.");
        }

        if ($columnCount === 7 && trim((string) ($row['kolumn 7'] ?? '')) === '') {
            throw new InvalidArgumentException('Some rows of the tables have a seventh column and this one has not.');
        }

        if (! preg_match('/^(30|14)([B%])$/', (string) ($row['antal dgr'] ?? ''), $period)) {
            throw new InvalidArgumentException('A row has an unknown period: '.json_encode($row['antal dgr'] ?? null));
        }

        $columns = '';

        for ($column = 1; $column <= $columnCount; $column++) {
            $columns .= $this->field((string) ($row["kolumn {$column}"] ?? ''), 5);
        }

        return $period[1].$period[2]
            .str_pad($this->digits((string) ($row['tabellnr'] ?? '')), 2, '0', STR_PAD_LEFT)
            .$this->field((string) ($row['inkomst fr.o.m.'] ?? ''), 7)
            .$this->field((string) ($row['inkomst t.o.m.'] ?? ''), 7)
            .$columns;
    }

    private function field(string $value, int $width): string
    {
        $value = $this->digits($value);

        if (strlen($value) > $width) {
            throw new InvalidArgumentException("The value {$value} does not fit the record layout.");
        }

        return str_pad($value, $width, ' ', STR_PAD_LEFT);
    }

    private function digits(string $value): string
    {
        $value = trim($value);

        if ($value !== '' && ! ctype_digit($value)) {
            throw new InvalidArgumentException("The value {$value} is not a whole number.");
        }

        return $value;
    }
}
