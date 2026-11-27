<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use App\Services\CustomCategoryCreator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CategoryNameUniquenessTest extends TestCase
{
    use RefreshDatabase;

    public function test_system_category_names_must_be_unique_case_insensitively(): void
    {
        Category::query()->create(['name' => 'Service income', 'kind' => 'income']);

        $this->expectException(ValidationException::class);
        Category::query()->create(['name' => 'SERVICE INCOME', 'kind' => 'income']);
    }

    public function test_custom_name_cannot_match_system_name_case_insensitively(): void
    {
        Category::query()->create(['name' => 'Meals', 'kind' => 'expense']);

        $this->expectException(ValidationException::class);
        app(CustomCategoryCreator::class)->create(User::factory()->create(), 'mEaLs', 'expense');
    }

    public function test_custom_category_cannot_be_renamed_to_a_system_name_case_insensitively(): void
    {
        Category::query()->create(['name' => 'Service income', 'kind' => 'income']);
        $custom = app(CustomCategoryCreator::class)->create(User::factory()->create(), 'Consulting income', 'income');

        $this->expectException(ValidationException::class);
        $custom->update(['name' => 'SERVICE INCOME']);
    }

    public function test_custom_names_are_unique_per_owner_but_can_repeat_between_owners(): void
    {
        $firstOwner = User::factory()->create();
        $secondOwner = User::factory()->create();
        $creator = app(CustomCategoryCreator::class);
        $creator->create($firstOwner, 'Special expense', 'expense');

        try {
            $creator->create($firstOwner, 'SPECIAL EXPENSE', 'expense');
            $this->fail('A duplicate name for the same owner should be rejected.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        $second = $creator->create($secondOwner, 'Special expense', 'expense');
        $this->assertSame($secondOwner->getKey(), $second->user_id);
    }
}
