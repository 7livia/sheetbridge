<?php

namespace App\Services;

use Google\Client;
use Google\Service\Sheets;

class GoogleSheetsReader
{
    private Sheets $sheets;

    public function __construct()
    {
        $client = new Client();
        $client->setAuthConfig(base_path(config('services.google.credentials_path')));
        $client->addScope(Sheets::SPREADSHEETS_READONLY);

        $this->sheets = new Sheets($client);
    }

    /**
     * All tab names in a spreadsheet (used by the UI).
     *
     * @return string[]
     */
    public function listTabs(string $spreadsheetId): array
    {
        return collect($this->sheets->spreadsheets->get($spreadsheetId)->getSheets())
            ->map(fn ($sheet) => $sheet->getProperties()->getTitle())
            ->all();
    }

    /**
     * Header names of a tab (used by the UI to suggest columns).
     *
     * @return string[]
     */
    public function headers(string $spreadsheetId, string $tab, int $headerRow = 1): array
    {
        $values = $this->fetch($spreadsheetId, $tab);

        return array_values(array_filter(
            array_map([self::class, 'normalize'], $values[$headerRow - 1] ?? [])
        ));
    }

    /**
     * Rows of a tab as associative arrays keyed by normalized header.
     *
     * @return array<int, array<string, string|null>>
     */
    public function readTab(string $spreadsheetId, string $tab, int $headerRow = 1): array
    {
        $values = $this->fetch($spreadsheetId, $tab);

        $headers = array_map([self::class, 'normalize'], $values[$headerRow - 1] ?? []);
        $dataRows = array_slice($values, $headerRow);

        $rows = [];
        foreach ($dataRows as $offset => $row) {
            if (count(array_filter($row, fn ($cell) => trim((string) $cell) !== '')) === 0) {
                continue; // skip empty rows
            }

            $assoc = [];
            foreach ($headers as $i => $header) {
                if ($header === '') {
                    continue; // column without a header can't be mapped
                }
                $value = isset($row[$i]) ? trim((string) $row[$i]) : '';
                $assoc[$header] = $value === '' ? null : $value;
            }
            $rows[$headerRow + $offset + 1] = $assoc;
        }

        return $rows;
    }

    /** "  Product Name " -> "product name" so config matching ignores case and spaces. */
    public static function normalize(?string $header): string
    {
        return mb_strtolower(trim((string) $header));
    }

    /** @return array<int, array<int, mixed>> */
    private function fetch(string $spreadsheetId, string $tab): array
    {
        // Quote the tab name so names with spaces or apostrophes work: 'Q1 Sales'
        $range = "'" . str_replace("'", "''", $tab) . "'";

        return $this->sheets->spreadsheets_values->get($spreadsheetId, $range)->getValues() ?? [];
    }

    public static function serviceAccountEmail(): ?string
    {
        $path = base_path(config('services.google.credentials_path'));

        if (! is_file($path)) {
            return null;
        }

        return json_decode(file_get_contents($path), true)['client_email'] ?? null;
    }

    public function rawValues(string $spreadsheetId, string $tab): array
    {
        return $this->fetch($spreadsheetId, $tab);
    }
    
}