<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use App\Services\CustomCategoryCreator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithPaidBookkeeping;
use Tests\TestCase;

class CustomCategoryTest extends TestCase
{
    use RefreshDatabase, WithPaidBookkeeping;

    public function test_custom_category_creates_a_matching_account_and_is_audited(): void
    {
        $user = User::factory()->create();
        $category = app(CustomCategoryCreator::class)->create($user, 'Client gifts', 'expense');

        $this->assertSame('5000', $category->account_code);
        $this->assertDatabaseHas('accounts', [
            'user_id' => $user->getKey(),
            'category_id' => $category->getKey(),
            'code' => '5000',
            'name' => 'Client gifts',
            'type' => 'expense',
        ]);

        $category->update(['name' => 'Client gifts and samples']);
        $this->assertDatabaseHas('audit_log', [
            'action' => 'model.created',
            'subject_type' => Category::class,
            'subject_id' => $category->getKey(),
        ]);
        $this->assertDatabaseHas('audit_log', [
            'action' => 'model.updated',
            'subject_type' => Category::class,
            'subject_id' => $category->getKey(),
        ]);
    }

    public function test_ai_categories_get_defaults_and_excluded_categories_have_no_account(): void
    {
        $user = User::factory()->create();
        $creator = app(CustomCategoryCreator::class);

        $aiCategory = $creator->create($user, 'AI expense label', 'expense', 'ai', 12);
        $this->assertSame(0, $aiCategory->fresh()->deductible_percentage);
        $this->assertFalse($aiCategory->is_reviewed);

        $excluded = $creator->create($user, 'Personal transfer', 'excluded', 'ai', 12);
        $this->assertSame(0, $excluded->deductible_percentage);
        $this->assertFalse($excluded->is_reviewed);
        $this->assertNull($excluded->account_code);
        $this->assertDatabaseMissing('accounts', ['category_id' => $excluded->getKey()]);
    }

    public function test_creating_an_ai_expense_directly_starts_unreviewed(): void
    {
        $user = User::factory()->create();
        $category = Category::create([
            'user_id' => $user->getKey(),
            'name' => 'AI expense',
            'kind' => 'expense',
            'created_by' => 'ai',
            'deductible_percentage' => 100,
            'is_reviewed' => true,
        ]);

        $this->assertSame(0, $category->fresh()->deductible_percentage);
        $this->assertFalse($category->fresh()->is_reviewed);
    }
}
