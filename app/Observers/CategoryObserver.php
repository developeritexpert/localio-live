<?php

namespace App\Observers;

use App\Models\Category;

class CategoryObserver
{
    /**
     * Handle the Category "saved" event.
     */
    public function saved(Category $category): void
    {
        if ($category->wasRecentlyCreated || $category->wasChanged(['parent_id', 'target_category_id', 'status'])) {
            $category->getConnection()->afterCommit(static fn () => Category::clearHeaderLayoutCache());
        }
    }

    /**
     * Handle the Category "deleted" event.
     */
    public function deleted(Category $category): void
    {
        $category->getConnection()->afterCommit(static fn () => Category::clearHeaderLayoutCache());
    }
}
