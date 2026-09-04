<?php

namespace App\Observers;

use App\Models\Tree;
use Illuminate\Support\Facades\Cache;

class TreeObserver
{
    /**
     * Clear caches associated with the given tree.
     */
    protected function clearCaches(Tree $tree): void
    {
        Cache::forget("trees.cell.{$tree->h3_index_8}");

        if ($tree->isDirty('h3_index_8') && $tree->getOriginal('h3_index_8')) {
            Cache::forget("trees.cell.{$tree->getOriginal('h3_index_8')}");
        }

        Cache::forget('tree_species');
    }

    /**
     * Handle the Tree "created" event.
     */
    public function created(Tree $tree): void
    {
        $this->clearCaches($tree);
    }

    /**
     * Handle the Tree "updated" event.
     */
    public function updated(Tree $tree): void
    {
        $this->clearCaches($tree);
    }

    /**
     * Handle the Tree "deleted" event.
     */
    public function deleted(Tree $tree): void
    {
        $this->clearCaches($tree);
    }

    /**
     * Handle the Tree "restored" event.
     */
    public function restored(Tree $tree): void
    {
        //
    }

    /**
     * Handle the Tree "force deleted" event.
     */
    public function forceDeleted(Tree $tree): void
    {
        //
    }
}
