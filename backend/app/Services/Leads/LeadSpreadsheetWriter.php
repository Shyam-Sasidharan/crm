<?php

namespace App\Services\Leads;

use App\Models\Lead;
use Illuminate\Database\Eloquent\Builder;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeadSpreadsheetWriter
{
    public const MAX_ROWS = 10000;

    private const HEADERS = ['lead_number', 'display_name', 'company_name', 'email', 'phone', 'source', 'status', 'priority', 'assigned_to', 'external_lead_id',
        'whatsapp_number', 'city', 'state', 'country_code', 'interest_level', 'interests', 'qualification_score', 'requirement_summary',
        'estimated_budget_min', 'estimated_budget_max', 'budget_currency', 'created_at', 'last_contacted_at'];

    /** @param Builder<Lead> $query */
    public function download(Builder $query, string $format, string $timezone): StreamedResponse
    {
        $rows = (function () use ($query, $timezone) {
            foreach ($query->lazy(500) as $lead) {
                yield $this->row($lead, $timezone);
            }
        })();

        return $this->stream('leads-'.now()->setTimezone($timezone)->format('Ymd-His'), $format, self::HEADERS, $rows);
    }

    /**
     * @param list<string> $headers
     * @param iterable<list<mixed>> $rows
     */
    public function stream(string $name, string $format, array $headers, iterable $rows): StreamedResponse
    {
        return $format === 'xlsx'
            ? response()->streamDownload(fn () => $this->xlsx($headers, $rows), $name.'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
            : response()->streamDownload(fn () => $this->csv($headers, $rows), $name.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Text a spreadsheet would run as a formula is quoted. International phone numbers are harmless and stay exact. */
    public static function safe(mixed $value): string
    {
        $value = (string) $value;
        if (preg_match('/^\+\d[\d\s()]*$/', $value)) {
            return $value;
        }

        return preg_match('/^\s*[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }

    /** @return list<mixed> */
    private function row(Lead $lead, string $timezone): array
    {
        return [$lead->lead_number, $lead->display_name, $lead->company_name, $lead->email, $lead->phone, $lead->source?->name, $lead->status?->name, $lead->priority,
            $lead->assignee?->name, $lead->external_lead_id, $lead->whatsapp_number, $lead->city, $lead->state, $lead->country_code, $lead->interest_level,
            $lead->interests->pluck('name')->implode(', '), $lead->qualification_score, $lead->requirement_summary, $lead->estimated_budget_min, $lead->estimated_budget_max,
            $lead->budget_currency, $lead->created_at?->copy()->setTimezone($timezone)->format('Y-m-d H:i:s'), $lead->last_contacted_at?->copy()->setTimezone($timezone)->format('Y-m-d H:i:s')];
    }

    private function csv(array $headers, iterable $rows): void
    {
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // Lets Excel recognise UTF-8 names.
        fputcsv($out, $headers, ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($out, array_map(self::safe(...), $row), ',', '"', '');
        }
        fclose($out);
    }

    private function xlsx(array $headers, iterable $rows): void
    {
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $number = 1;
        foreach ((function () use ($headers, $rows) { yield $headers; yield from $rows; })() as $row) {
            foreach (array_values($row) as $column => $value) {
                if ($value !== null && $value !== '') {
                    // Always text, so long identifiers and leading zeros survive.
                    $sheet->setCellValueExplicit([$column + 1, $number], self::safe($value), DataType::TYPE_STRING);
                }
            }
            $number++;
        }
        (new Xlsx($book))->setPreCalculateFormulas(false)->save('php://output');
        $book->disconnectWorksheets();
    }
}
