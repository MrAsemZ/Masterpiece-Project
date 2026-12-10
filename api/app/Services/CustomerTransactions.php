<?php

namespace App\Services;

use App\Models\Category;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;

class CustomerTransactions
{
    public function page(User $user, array $filters): LengthAwarePaginator
    {
        $query = $user->transactions()->with('category:id,name')
            ->where(fn ($rows) => $rows->whereNull('bank_feed_state')->orWhere('bank_feed_state', '!=', 'removed'));
        foreach (['account_id' => 'accounts', 'import_batch_id' => 'importBatches'] as $filter => $relation) {
            if (isset($filters[$filter])) {
                $user->{$relation}()->findOrFail($filters[$filter]);
                $query->where($filter, $filters[$filter]);
            }
        }

        if (($category = $filters['category_id'] ?? null) === 'uncategorized') {
            $query->whereNull('category_id');
        } elseif ($category !== null) {
            Category::query()->visibleTo($user)->findOrFail($category);
            $query->where('category_id', $category);
        }

        if (isset($filters['q'])) {
            $pattern = '%'.addcslashes($filters['q'], '\\%_').'%';
            $query->where(fn ($search) => $search->where('description', 'like', $pattern)->orWhere('merchant', 'like', $pattern));
        }

        return $query->when(isset($filters['status']), fn ($rows) => $rows->where('status', $filters['status']))
            ->when(isset($filters['from']), fn ($rows) => $rows->where('transacted_at', '>=', $filters['from']))
            ->when(isset($filters['to']), fn ($rows) => $rows->where('transacted_at', '<=', $filters['to']))
            ->orderBy($filters['sort'] ?? 'transacted_at', $filters['direction'] ?? 'desc')
            ->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 25);
    }
}
