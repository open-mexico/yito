<?php

namespace App\Http\Controllers;

use App\Http\Resources\TreeResource;
use App\Models\Tree;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

class MapController extends Controller
{
    /** Cache TTL for tree data per H3 cell. */
    private const CELL_CACHE_TTL_MINUTES = 20;

    /**
     * Render the welcome page with tree map.
     */
    public function welcome(Request $request): Response
    {
        return Inertia::render('Welcome', [
            'speciesOptions' => Cache::rememberForever('tree_species', fn () => Tree::distinct()
                ->whereNotNull('specie')
                ->pluck('specie')
                ->sort()
                ->values()
                ->toArray()
            ),
            'treesFromBackend' => Inertia::optional(function () use ($request): array {
                $cells = $request->input('h3_indices', []);

                if (empty($cells)) {
                    return [];
                }

                $cells = array_values(
                    array_filter($cells, static fn (mixed $cell): bool => is_string($cell) && $cell !== '')
                );
                $cells = array_slice($cells, 0, 30);

                if (empty($cells)) {
                    return [];
                }

                return $this->cachedTreesForCells($cells, $request);
            }),
        ]);
    }

    /**
     * Fetch trees for the given H3 cells using a batch cache lookup.
     *
     * Flow:
     *  1. MGET  — load all cached cell results in one round-trip
     *  2. Query — one DB query for any uncached cells (cache misses)
     *  3. MSET  — store fresh results for the missed cells
     *  4. Merge — return the combined flat list of trees
     *
     * @param  array<int, string>  $cells  Resolution-8 H3 cell IDs
     * @return array<int, array<string, mixed>>
     */
    private function cachedTreesForCells(array $cells, Request $request): array
    {
        // Map cache key → cell id for easy reverse lookup
        $keyedCells = array_combine(
            array_map(static fn (string $c): string => "trees.cell.{$c}", $cells),
            $cells,
        );

        // 1. Batch fetch — single MGET on Redis
        $cached = Cache::many(array_keys($keyedCells));

        // 2. Query DB only for misses
        $missKeys = array_keys(array_filter($cached, static fn (mixed $v): bool => $v === null));
        $missCells = array_values(array_intersect_key($keyedCells, array_flip($missKeys)));

        if (! empty($missCells)) {
            $freshTrees = Tree::withinH3Cells($missCells)
                ->select(['id', 'specie', 'trunk_width', 'height', 'status', 'location', 'h3_index_8', 'user_id', 'created_at'])
                ->get()
                ->groupBy('h3_index_8');

            // 3. Build per-cell resolved arrays and batch-store them
            $toStore = [];

            foreach ($missKeys as $key) {
                $cellId = $keyedCells[$key];
                $toStore[$key] = TreeResource::collection($freshTrees->get($cellId, collect()))
                    ->resolve($request);
            }

            Cache::putMany($toStore, now()->addMinutes(self::CELL_CACHE_TTL_MINUTES));

            $cached = array_merge($cached, $toStore);
        }

        // 4. Flatten one level: array-of-cell-arrays → flat array of trees
        return collect($cached)
            ->flatMap(static fn (mixed $trees): array => $trees ?? [])
            ->values()
            ->all();
    }
}
