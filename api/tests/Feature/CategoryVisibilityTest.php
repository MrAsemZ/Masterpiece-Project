<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_system_categories_are_shared_and_custom_categories_are_private(): void
    {
        $system = Category::query()->create([
            'name' => 'Service income',
            'kind' => 'income',
            'deductible_percentage' => 100,
            'account_code' => '4000',
        ]);
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $custom = Category::query()->create([
            'user_id' => $owner->getKey(),
            'name' => 'Owner travel',
            'kind' => 'expense',
            'deductible_percentage' => 100,
            'account_code' => '5000',
            'created_by' => 'user',
        ]);

        $this->assertTrue(Category::visibleTo($owner)->whereKey($system->getKey())->exists());
        $this->assertTrue(Category::visibleTo($other)->whereKey($system->getKey())->exists());
        $this->assertTrue(Category::visibleTo($owner)->whereKey($custom->getKey())->exists());
        $this->assertFalse(Category::visibleTo($other)->whereKey($custom->getKey())->exists());
        $this->assertTrue(Category::visibleTo($admin)->whereKey($custom->getKey())->exists());
    }
}
