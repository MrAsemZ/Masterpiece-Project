<?php

namespace App\Http\Requests\Api;

use App\Services\Tax\FederalTaxCalculator2026;
use Illuminate\Validation\Rule;

class FinancialReportRequest extends TaxYearRequest
{
    private const SCENARIO = 'single_business_2026';

    public function rules(): array
    {
        $rules = parent::rules();
        if ($this->query->has('scenario')) {
            $rules['scenario'] = ['required', 'string', Rule::in([self::SCENARIO])];
            $rules['year'] = ['required', 'integer', Rule::in([FederalTaxCalculator2026::YEAR])];
        }

        return $rules;
    }

    public function previewRequested(): bool
    {
        return $this->validated('scenario') === self::SCENARIO;
    }
}
