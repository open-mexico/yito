<?php

use App\Models\Tree;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

test('welcome page loads with species options', function () {
    $user = User::factory()->create();

    Tree::factory()->create(['user_id' => $user->id, 'specie' => 'Jacaranda']);
    Tree::factory()->create(['user_id' => $user->id, 'specie' => 'Fresno CDMX']);

    $response = $this->get(route('home'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('Welcome')
        ->has('speciesOptions', 2)
    );
});

test('welcome page does not include trees on initial load', function () {
    $response = $this->get(route('home'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('Welcome')
        ->missing('treesFromBackend')
    );
});

test('tree scope within h3 cells returns matching trees', function () {
    $user = User::factory()->create();

    $tree1 = Tree::factory()->create(['user_id' => $user->id]);
    Tree::factory()->create(['user_id' => $user->id]);

    $results = Tree::withinH3Cells([$tree1->h3_index_8])->get();

    expect($results)->toHaveCount(1)
        ->and($results->first()->id)->toBe($tree1->id);
});

test('tree scope within h3 cells limits results', function () {
    $user = User::factory()->create();

    Tree::factory(10)->create(['user_id' => $user->id]);

    $h3Indices = Tree::distinct()->pluck('h3_index_8')->toArray();

    $results = Tree::withinH3Cells($h3Indices, 5)->get();

    expect($results)->toHaveCount(5);
});

test('tree scope with empty cells returns no results', function () {
    $user = User::factory()->create();

    Tree::factory()->create(['user_id' => $user->id]);

    $results = Tree::withinH3Cells([])->get();

    expect($results)->toBeEmpty();
});

test('welcome page partial reload returns trees for requested h3 cells', function () {
    $tree = Tree::factory()->create(['specie' => 'Jacaranda']);

    $response = $this->get(route('home', [
        'h3_indices' => [$tree->h3_index_8],
        'resolution' => 8,
    ]));

    $response->assertInertia(fn (Assert $page) => $page
        ->component('Welcome')
        ->reloadOnly('treesFromBackend', fn (Assert $reload) => $reload
            ->has('treesFromBackend', 1)
            ->where('treesFromBackend.0.id', $tree->id)
            ->where('treesFromBackend.0.specie', $tree->specie)
        )
    );
});

test('welcome page only uses first 30 h3 cells from request', function () {
    // Create a tree and 30 other distinct cells that do NOT contain it
    $tree = Tree::factory()->create();

    // Build 31 cells: the first 30 are fabricated strings that won't match any tree,
    // the 31st is the tree's actual cell — backend must ignore it (sliced off).
    $dummyCells = array_map(fn (int $i): string => "88000000{$i}0fffff", range(10, 39));
    $requestedCells = [...$dummyCells, $tree->h3_index_8];

    expect($requestedCells)->toHaveCount(31);

    $response = $this->get(route('home', [
        'h3_indices' => $requestedCells,
    ]));

    $response->assertInertia(fn (Assert $page) => $page
        ->component('Welcome')
        ->reloadOnly('treesFromBackend', fn (Assert $reload) => $reload
            ->has('treesFromBackend', 0)
        )
    );
});

test('tree data is stored in cache after first request', function () {
    $tree = Tree::factory()->create();

    $this->get(route('home', ['h3_indices' => [$tree->h3_index_8]]))
        ->assertInertia(fn (Assert $page) => $page
            ->reloadOnly('treesFromBackend', fn () => null)
        );

    expect(Cache::has("trees.cell.{$tree->h3_index_8}"))->toBeTrue();
});

test('second request for same cell hits cache and skips the database', function () {
    $tree = Tree::factory()->create();
    $params = ['h3_indices' => [$tree->h3_index_8]];

    // Prime the cache via a partial reload
    $this->get(route('home', $params))
        ->assertInertia(fn (Assert $page) => $page
            ->reloadOnly('treesFromBackend', fn () => null)
        );

    // Second request — track only queries touching the trees table
    DB::enableQueryLog();

    $this->get(route('home', $params))
        ->assertInertia(fn (Assert $page) => $page
            ->reloadOnly('treesFromBackend', fn (Assert $reload) => $reload
                ->has('treesFromBackend', 1)
                ->where('treesFromBackend.0.id', $tree->id)
            )
        );

    $treeQueries = collect(DB::getQueryLog())
        ->filter(fn (array $q): bool => str_contains($q['query'], '"trees"'))
        ->values();

    DB::disableQueryLog();

    expect($treeQueries)->toBeEmpty();
});
