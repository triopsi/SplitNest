<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

/** Read bounded UTF-8 CSV without accepting malformed quoting or executing cell contents. */
final class ExpenseCsvReader
{
    public const MAX_BYTES = 1048576;

    public const MAX_ROWS = 500;

    /** Parse semicolon/comma CSV and retain physical line numbers for useful validation errors.
     * @return array{headers: list<string>, rows: list<array{line: int, cells: list<string>}>}
     */
    public function read(string $csv, string $delimiter = ';'): array
    {
        if (strlen($csv) > self::MAX_BYTES || ! mb_check_encoding($csv, 'UTF-8') || str_contains($csv, "\0") || ! in_array($delimiter, [';', ','], true)) {
            $this->fail(1, __('csv-import.invalid_file'));
        }
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv);
        $records = [];
        $cells = [];
        $cell = '';
        $quoted = false;
        $closed = false;
        $line = $startLine = 1;
        for ($index = 0, $length = strlen($csv); $index < $length; $index++) {
            $character = $csv[$index];
            if ($character === '"') {
                if ($quoted && ($csv[$index + 1] ?? '') === '"') {
                    $cell .= '"';
                    $index++;
                } elseif ($quoted) {
                    $quoted = false;
                    $closed = true;
                } elseif ($cell === '' && ! $closed) {
                    $quoted = true;
                } else {
                    $this->fail($line, __('csv-import.quoting'));
                }
            } elseif (! $quoted && ($character === $delimiter || $character === "\n" || $character === "\r")) {
                $cells[] = $cell;
                $cell = '';
                $closed = false;
                if ($character !== $delimiter) {
                    $this->record($records, $cells, $startLine);
                    $cells = [];
                    if ($character === "\r" && ($csv[$index + 1] ?? '') === "\n") {
                        $index++;
                    }
                    $startLine = ++$line;
                }
            } else {
                if ($closed) {
                    $this->fail($line, __('csv-import.quoting'));
                }
                $cell .= $character;
                if ($character === "\n" || ($character === "\r" && ($csv[$index + 1] ?? '') !== "\n")) {
                    $line++;
                }
            }
            if (strlen($cell) > 16384 || count($cells) > 50) {
                $this->fail($line, __('csv-import.limits'));
            }
        }
        if ($quoted) {
            $this->fail($startLine, __('csv-import.quoting'));
        }
        if ($cell !== '' || $cells !== [] || $closed) {
            $cells[] = $cell;
            $this->record($records, $cells, $startLine);
        }
        $headers = array_map(trim(...), array_shift($records)['cells'] ?? []);
        if (! $headers || in_array('', $headers, true) || count(array_unique($headers)) !== count($headers) || ! $records) {
            $this->fail(1, __('csv-import.headers_error'));
        }
        foreach ($records as $record) {
            if (count($record['cells']) !== count($headers)) {
                $this->fail($record['line'], __('csv-import.column_count'));
            }
        }

        return ['headers' => $headers, 'rows' => $records];
    }

    /** Skip completely blank lines and reject oversized datasets before constructing any models.
     * @param  list<array{line: int, cells: list<string>}>  $records
     * @param  list<string>  $cells
     */
    private function record(array &$records, array $cells, int $line): void
    {
        if (count($cells) === 1 && trim($cells[0]) === '') {
            return;
        }
        if (count($records) >= self::MAX_ROWS + 1 || count($cells) > 50) {
            $this->fail($line, __('csv-import.limits'));
        }
        $records[] = ['line' => $line, 'cells' => $cells];
    }

    /** Report structural errors at their physical CSV line without storing any partial import. */
    private function fail(int $line, string $message): never
    {
        throw ValidationException::withMessages(['file' => __('csv-import.line', ['line' => $line]).': '.$message]);
    }
}
