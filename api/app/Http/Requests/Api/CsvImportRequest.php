<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class CsvImportRequest extends FormRequest
{
    public function rules(): array
    {
        return ['account_id' => ['required', 'integer', 'min:1'], 'file' => ['required', 'file']];
    }

    protected function passedValidation(): void
    {
        $file = $this->file('file');
        abort_if($file->getSize() > 5 * 1024 * 1024, 413, 'CSV files may be up to 5 MiB.');
        abort_unless(strtolower($file->getClientOriginalExtension()) === 'csv'
            && in_array($file->getMimeType(), ['text/plain', 'text/csv', 'application/csv', 'application/vnd.ms-excel', 'application/x-empty'], true),
            415, 'Upload a CSV file.');
    }
}
