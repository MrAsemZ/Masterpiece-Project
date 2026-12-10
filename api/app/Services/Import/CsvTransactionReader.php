<?php

namespace App\Services\Import;

use DateTimeImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

class CsvTransactionReader
{
    public function read(UploadedFile $file): array
    {
        $stream = fopen($file->getPathname(), 'rb');
        if ($stream === false) {
            throw ValidationException::withMessages(['file' => 'The CSV could not be opened.']);
        }

        try {
            $header = fgetcsv($stream, escape: '') ?: [];
            $columns = array_map(
                fn ($name) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $name))),
                $header,
            );
            foreach (['date', 'description', 'amount'] as $required) {
                if (! in_array($required, $columns, true)) {
                    throw ValidationException::withMessages(['file' => "Line 1: Missing {$required} column."]);
                }
            }
            if (count(array_unique($columns)) !== count($columns)) {
                throw ValidationException::withMessages(['file' => 'Line 1: Column names must be unique.']);
            }
            $positions = array_flip($columns);
            $rows = $issues = [];
            $line = 1;

            while (($record = fgetcsv($stream, escape: '')) !== false) {
                $line++;
                if ($record === [null]) {
                    continue;
                }
                if (count($rows) + count($issues) >= 10000) {
                    throw ValidationException::withMessages(['file' => 'CSV files may contain up to 10,000 data rows.']);
                }
                $date = trim($record[$positions['date']] ?? '');
                $description = trim($record[$positions['description']] ?? '');
                $merchant = isset($positions['merchant']) ? trim($record[$positions['merchant']] ?? '') : '';
                $amount = $this->cents(trim($record[$positions['amount']] ?? ''));
                $parsedDate = preg_match('/^[1-9]\d{3}-\d{2}-\d{2}$/D', $date)
                    ? DateTimeImmutable::createFromFormat('!Y-m-d', $date)
                    : false;
                $reason = match (true) {
                    $date === '' => 'Missing date.',
                    ! $parsedDate || $parsedDate->format('Y-m-d') !== $date => 'Use a valid date in YYYY-MM-DD format.',
                    $amount === null => 'Amount must be a number with up to two decimal places.',
                    $description === '' => 'Missing description.',
                    ! mb_check_encoding([$description, $merchant], 'UTF-8') => 'Description and merchant must use UTF-8.',
                    mb_strlen($description) > 255 || mb_strlen($merchant) > 255 => 'Description and merchant may be at most 255 characters.',
                    default => null,
                };

                if ($reason !== null) {
                    $issues[] = [
                        'line' => $line,
                        'description' => $description !== '' && mb_check_encoding($description, 'UTF-8') ? mb_substr($description, 0, 255) : null,
                        'reason' => $reason,
                    ];
                    continue;
                }

                $rows[] = [
                    'line' => $line, 'transacted_at' => $date, 'description' => $description,
                    'merchant' => $merchant === '' ? null : $merchant, 'amount_cents' => $amount,
                ];
            }

            return [$rows, $issues];
        } finally {
            fclose($stream);
        }
    }

    private function cents(string $amount): ?int
    {
        if (! preg_match('/^([+-]?)(\d+)(?:\.(\d{1,2}))?$/D', $amount, $parts)) {
            return null;
        }

        $digits = ltrim($parts[2].str_pad($parts[3] ?? '', 2, '0'), '0') ?: '0';
        $signed = $parts[1] === '-' ? '-'.$digits : $digits;
        $cents = (int) $signed;

        return (string) $cents === $signed || $digits === '0' ? $cents : null;
    }
}
