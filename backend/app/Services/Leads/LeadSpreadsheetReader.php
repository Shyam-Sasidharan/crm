<?php

namespace App\Services\Leads;

use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use ZipArchive;

/** Turns an uploaded CSV or XLSX file into text rows. Formulas are never evaluated and nothing is fetched. */
class LeadSpreadsheetReader
{
    public const MAX_ROWS = 10000;
    private const MAX_COLUMNS = 100;
    private const MAX_UNZIPPED = 150 * 1024 * 1024;

    /** @return array{headers: list<string>, rows: array<int, array<string, string>>} rows keyed by spreadsheet row number */
    public function read(string $path): array
    {
        try {
            $isZip = file_get_contents($path, length: 4) === "PK\x03\x04";
            $raw = $isZip ? $this->xlsx($path) : $this->csv($path);
            $headers = null;
            $rows = [];
            foreach ($raw as $number => $values) {
                $values = array_map(fn ($value) => trim((string) $value), $values);
                if (implode('', $values) === '') {
                    continue;
                }
                if ($headers === null) {
                    $headers = $this->headers($values);
                    continue;
                }
                if (count($rows) >= self::MAX_ROWS) {
                    $this->fail('The file has more than '.number_format(self::MAX_ROWS).' rows. Split it into smaller files.');
                }
                $row = [];
                foreach ($headers as $index => $header) {
                    $row[$header] = $values[$index] ?? '';
                }
                $rows[$number] = $row;
            }
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);
            $this->fail('The file could not be read. Save it again as CSV or XLSX and retry.');
        }
        if (! $headers || ! $rows) {
            $this->fail('The file needs a header row and at least one lead.');
        }

        return ['headers' => array_values($headers), 'rows' => $rows];
    }

    /** @param list<string> $values @return array<int, string> */
    private function headers(array $values): array
    {
        $headers = [];
        foreach ($values as $index => $value) {
            if ($value === '') {
                continue;
            }
            $header = $base = mb_substr(mb_strtolower($value), 0, 190);
            for ($i = 2; in_array($header, $headers, true); $i++) {
                $header = $base.' ('.$i.')';
            }
            $headers[$index] = $header;
        }
        if (count($headers) > self::MAX_COLUMNS) {
            $this->fail('The file has more than '.self::MAX_COLUMNS.' columns.');
        }

        return $headers;
    }

    private function csv(string $path): \Generator
    {
        $start = (string) file_get_contents($path, length: 65536);
        // Meta Ads Manager exports are often tab-separated UTF-16.
        $encoding = match (true) {
            str_starts_with($start, "\xFF\xFE") => 'UTF-16LE',
            str_starts_with($start, "\xFE\xFF") => 'UTF-16BE',
            default => null,
        };
        $text = (string) file_get_contents($path);
        if ($encoding) {
            $text = mb_convert_encoding(substr($text, 2), 'UTF-8', $encoding);
        } elseif (! mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        }
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
        if (str_contains($text, "\0")) {
            $this->fail('This is not a CSV or XLSX file.');
        }
        $first = strtok($text, "\r\n") ?: '';
        $counts = ["\t" => substr_count($first, "\t"), ';' => substr_count($first, ';'), ',' => substr_count($first, ',')];
        arsort($counts);
        $delimiter = reset($counts) > 0 ? (string) key($counts) : ',';

        $handle = fopen('php://temp', 'r+b');
        fwrite($handle, $text);
        rewind($handle);
        for ($number = 1; ($values = fgetcsv($handle, null, $delimiter, '"', '')) !== false; $number++) {
            yield $number => $values;
        }
        fclose($handle);
    }

    private function xlsx(string $path): \Generator
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            $this->fail('The XLSX file is damaged.');
        }
        $size = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $size += $zip->statIndex($i)['size'] ?? 0;
        }
        $zip->close();
        if ($size > self::MAX_UNZIPPED) {
            $this->fail('The XLSX file is too large when unpacked.');
        }

        $reader = new Xlsx();
        $reader->setReadDataOnly(true)->setReadEmptyCells(false);
        $info = $reader->listWorksheetInfo($path)[0] ?? null;
        if ($info && $info['totalColumns'] > 1000) {
            $this->fail('The file has too many columns.');
        }
        $reader->setLoadSheetsOnly([$info['worksheetName'] ?? 'Sheet1']);
        $book = $reader->load($path);
        $sheet = $book->getSheet(0);
        foreach ($sheet->getRowIterator() as $number => $row) {
            $values = [];
            $cells = $row->getCellIterator();
            $cells->setIterateOnlyExistingCells(true);
            foreach ($cells as $column => $cell) {
                $value = $cell->getValue(); // A formula arrives as its source text.
                $values[\PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($column) - 1] = match (true) {
                    $value instanceof RichText => $value->getPlainText(),
                    is_bool($value) => $value ? 'true' : 'false',
                    is_float($value) && floor($value) === $value && abs($value) < 1e18 => number_format($value, 0, '', ''),
                    default => (string) $value,
                };
            }
            if ($values) {
                yield $number => array_replace(array_fill(0, max(array_keys($values)) + 1, ''), $values);
            }
        }
        $book->disconnectWorksheets();
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
