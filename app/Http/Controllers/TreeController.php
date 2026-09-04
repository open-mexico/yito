<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTreeRequest;
use App\Http\Requests\UpdateTreeRequest;
use App\Http\Resources\TreeResource;
use App\Models\Tree;
use Clickbar\Magellan\Data\Geometries\Point;
use Foysal50x\H3\H3;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class TreeController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(): Response
    {
        $trees = Tree::where('user_id', auth()->id())
            ->latest()
            ->paginate(15);

        return Inertia::render('trees/Index', [
            'trees' => TreeResource::collection($trees)->response()->getData(true),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): Response
    {
        return Inertia::render('trees/Create', [
            'speciesOptions' => Cache::rememberForever('tree_species', fn () => Tree::distinct()
                ->whereNotNull('specie')
                ->pluck('specie')
                ->sort()
                ->values()
            ),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreTreeRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $h3 = new H3;
        $h3Index = $h3->h3ToString($h3->latLngToCell((float) $validated['latitude'], (float) $validated['longitude'], 8));

        $tree = DB::transaction(function () use ($validated, $h3Index) {
            return Tree::create([
                'user_id' => auth()->id(),
                'specie' => $validated['specie'] ?? null,
                'trunk_width' => $validated['trunk_width'],
                'height' => $validated['height'] ?? null,
                'status' => $validated['status'],
                'location' => Point::makeGeodetic($validated['latitude'], $validated['longitude']),
                'h3_index_8' => $h3Index,
            ]);
        });

        return redirect()->route('trees.show', $tree);
    }

    /**
     * Display the specified resource.
     */
    public function show(Tree $tree): Response
    {
        return Inertia::render('trees/Show', [
            'tree' => new TreeResource($tree),
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Tree $tree): Response
    {
        $this->authorize('update', $tree);

        return Inertia::render('trees/Edit', [
            'tree' => new TreeResource($tree),
            'speciesOptions' => Cache::rememberForever('tree_species', fn () => Tree::distinct()
                ->whereNotNull('specie')
                ->pluck('specie')
                ->sort()
                ->values()
            ),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateTreeRequest $request, Tree $tree): RedirectResponse
    {
        $this->authorize('update', $tree);

        $validated = $request->validated();

        $updateData = collect($validated)->except(['latitude', 'longitude', 'h3_index_8'])->toArray();

        if (isset($validated['latitude']) && isset($validated['longitude'])) {
            $h3 = new H3;
            $h3Index = $h3->h3ToString($h3->latLngToCell((float) $validated['latitude'], (float) $validated['longitude'], 8));

            $updateData['location'] = Point::makeGeodetic($validated['latitude'], $validated['longitude']);
            $updateData['h3_index_8'] = $h3Index;
        }

        $tree->update($updateData);

        return redirect()->route('trees.show', $tree);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Tree $tree): RedirectResponse
    {
        $this->authorize('delete', $tree);

        $tree->delete();

        return redirect()->route('trees.index');
    }
}
