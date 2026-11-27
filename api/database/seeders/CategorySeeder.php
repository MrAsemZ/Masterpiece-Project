<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $categories = [
            ['name' => 'Service income', 'kind' => 'income', 'deductible_percentage' => 100, 'account_code' => '4000'],
            ['name' => 'Other business income', 'kind' => 'income', 'deductible_percentage' => 100, 'account_code' => '4100'],
            ['name' => 'Software & subscriptions', 'kind' => 'expense', 'deductible_percentage' => 100, 'account_code' => '5000'],
            ['name' => 'Advertising', 'kind' => 'expense', 'deductible_percentage' => 100, 'account_code' => '5100'],
            ['name' => 'Contract labor', 'kind' => 'expense', 'deductible_percentage' => 100, 'account_code' => '5200'],
            ['name' => 'Office expense', 'kind' => 'expense', 'deductible_percentage' => 100, 'account_code' => '5300'],
            ['name' => 'Rent / lease', 'kind' => 'expense', 'deductible_percentage' => 100, 'account_code' => '5400'],
            ['name' => 'Travel', 'kind' => 'expense', 'deductible_percentage' => 100, 'account_code' => '5500'],
            ['name' => 'Meals', 'kind' => 'expense', 'deductible_percentage' => 50, 'account_code' => '5600'],
            ['name' => 'Bank & processing fees', 'kind' => 'expense', 'deductible_percentage' => 100, 'account_code' => '5700'],
            ['name' => 'Insurance', 'kind' => 'expense', 'deductible_percentage' => 100, 'account_code' => '5800'],
            ['name' => 'Utilities', 'kind' => 'expense', 'deductible_percentage' => 100, 'account_code' => '5900'],
            ['name' => 'Supplies', 'kind' => 'expense', 'deductible_percentage' => 100, 'account_code' => '6000'],
            ['name' => 'Education & training', 'kind' => 'expense', 'deductible_percentage' => 100, 'account_code' => '6100'],
            ['name' => 'Professional services', 'kind' => 'expense', 'deductible_percentage' => 100, 'account_code' => '6200'],
            ['name' => 'Vehicle expense', 'kind' => 'expense', 'deductible_percentage' => 100, 'account_code' => '6300'],
            ['name' => "Owner's draw", 'kind' => 'excluded', 'deductible_percentage' => 0, 'account_code' => null],
            ['name' => 'Income tax payment', 'kind' => 'excluded', 'deductible_percentage' => 0, 'account_code' => null],
        ];

        foreach ($categories as $category) {
            $model = \App\Models\Category::query()
                ->whereNull('user_id')
                ->whereRaw('LOWER(name) = LOWER(?)', [$category['name']])
                ->first() ?? new \App\Models\Category();

            $model->fill($category + ['user_id' => null, 'created_by' => 'system', 'is_reviewed' => true]);
            $model->save();
        }
    }
}
