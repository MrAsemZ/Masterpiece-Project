<?php

namespace App\Services;

use App\Models\Category;
use Illuminate\Validation\ValidationException;

class CategoryNameUniqueness
{
    public function assertAvailable(Category $category): void
    {
        $name = trim((string) $category->name);

        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'A category name is required.']);
        }

        $duplicates = Category::query()
            ->whereRaw('LOWER(name) = LOWER(?)', [$name])
            ->when($category->exists, fn ($query) => $query->whereKeyNot($category->getKey()))
            ->get(['id', 'user_id']);

        foreach ($duplicates as $existing) {
            if ($category->user_id === null || $existing->user_id === null || (int) $existing->user_id === (int) $category->user_id) {
                throw ValidationException::withMessages(['name' => 'That category name is already in use in this scope.']);
            }
        }
    }
}
