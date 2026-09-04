<?php

use App\Enums\TreeStatus;
use App\Models\Tree;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->otherUser = User::factory()->create();
});

test('unauthenticated users cannot access tree routes', function (string $method, string $route) {
    $this->{$method}($route)->assertRedirect(route('login'));
})->with([
    ['get', '/trees'],
    ['get', '/trees/create'],
    ['post', '/trees'],
]);

test('index shows only authenticated user trees', function () {
    Tree::factory(3)->create(['user_id' => $this->user->id]);
    Tree::factory(2)->create(['user_id' => $this->otherUser->id]);

    $response = $this->actingAs($this->user)->get(route('trees.index'));

    $response->assertSuccessful();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('trees/Index')
        ->has('trees.data', 3)
    );
});

test('index paginates trees', function () {
    Tree::factory(20)->create(['user_id' => $this->user->id]);

    $response = $this->actingAs($this->user)->get(route('trees.index'));

    $response->assertInertia(fn (Assert $page) => $page
        ->component('trees/Index')
        ->has('trees.data', 15)
        ->has('trees.meta')
    );
});

test('create renders form with species options', function () {
    Tree::factory()->create(['user_id' => $this->user->id, 'specie' => 'Jacaranda']);
    Tree::factory()->create(['user_id' => $this->user->id, 'specie' => 'Pino']);

    $response = $this->actingAs($this->user)->get(route('trees.create'));

    $response->assertSuccessful();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('trees/Create')
        ->has('speciesOptions', 2)
    );
});

test('store creates tree with h3_index_8 from request', function () {
    $response = $this->actingAs($this->user)->post(route('trees.store'), [
        'specie' => 'Jacaranda',
        'trunk_width' => 25,
        'height' => 5.5,
        'status' => 'healthy',
        'latitude' => 19.432608,
        'longitude' => -99.133209,
        'h3_index_8' => '8845d4d2a7fffff',
    ]);

    $response->assertRedirect();

    $this->assertDatabaseHas('trees', [
        'user_id' => $this->user->id,
        'specie' => 'Jacaranda',
        'trunk_width' => 25,
        'height' => 5.5,
        'status' => 'healthy',
        'h3_index_8' => '8845d4d2a7fffff',
    ]);
});

test('store requires h3_index_8', function () {
    $response = $this->actingAs($this->user)->post(route('trees.store'), [
        'specie' => 'Jacaranda',
        'trunk_width' => 25,
        'status' => 'healthy',
        'latitude' => 19.432608,
        'longitude' => -99.133209,
    ]);

    $response->assertSessionHasErrors('h3_index_8');
});

test('store validates status enum', function () {
    $response = $this->actingAs($this->user)->post(route('trees.store'), [
        'trunk_width' => 25,
        'status' => 'invalid_status',
        'latitude' => 19.432608,
        'longitude' => -99.133209,
        'h3_index_8' => '8845d4d2a7fffff',
    ]);

    $response->assertSessionHasErrors('status');
});

test('store validates latitude range', function () {
    $response = $this->actingAs($this->user)->post(route('trees.store'), [
        'trunk_width' => 25,
        'status' => 'healthy',
        'latitude' => 91,
        'longitude' => -99.133209,
        'h3_index_8' => '8845d4d2a7fffff',
    ]);

    $response->assertSessionHasErrors('latitude');
});

test('store validates longitude range', function () {
    $response = $this->actingAs($this->user)->post(route('trees.store'), [
        'trunk_width' => 25,
        'status' => 'healthy',
        'latitude' => 19.432608,
        'longitude' => 181,
        'h3_index_8' => '8845d4d2a7fffff',
    ]);

    $response->assertSessionHasErrors('longitude');
});

test('show displays tree details', function () {
    $tree = Tree::factory()->create(['user_id' => $this->user->id]);

    $response = $this->actingAs($this->otherUser)->get(route('trees.show', $tree));

    $response->assertSuccessful();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('trees/Show')
        ->has('tree')
    );
});

test('edit renders form only for creator', function () {
    $tree = Tree::factory()->create(['user_id' => $this->user->id]);

    $this->actingAs($this->otherUser)
        ->get(route('trees.edit', $tree))
        ->assertForbidden();

    $this->actingAs($this->user)
        ->get(route('trees.edit', $tree))
        ->assertSuccessful();
});

test('update modifies tree with h3_index_8 from request', function () {
    $tree = Tree::factory()->create(['user_id' => $this->user->id]);

    $response = $this->actingAs($this->user)->put(route('trees.update', $tree), [
        'specie' => 'Updated Species',
        'trunk_width' => 30,
        'status' => 'pruned',
        'latitude' => 19.432608,
        'longitude' => -99.133209,
        'h3_index_8' => '8845d4d2a7fffff',
    ]);

    $response->assertRedirect();

    $this->assertDatabaseHas('trees', [
        'id' => $tree->id,
        'specie' => 'Updated Species',
        'trunk_width' => 30,
        'status' => 'pruned',
        'h3_index_8' => '8845d4d2a7fffff',
    ]);
});

test('update forbidden for non-creator', function () {
    $tree = Tree::factory()->create(['user_id' => $this->user->id]);

    $this->actingAs($this->otherUser)
        ->put(route('trees.update', $tree), [
            'trunk_width' => 30,
            'status' => 'pruned',
            'h3_index_8' => '8845d4d2a7fffff',
        ])
        ->assertForbidden();
});

test('delete allowed for creator within 5 days', function () {
    $tree = Tree::factory()->create(['user_id' => $this->user->id]);

    $response = $this->actingAs($this->user)->delete(route('trees.destroy', $tree));

    $response->assertRedirect(route('trees.index'));
    $this->assertDatabaseMissing('trees', ['id' => $tree->id]);
});

test('delete forbidden for creator after 5 days', function () {
    $tree = Tree::factory()->create([
        'user_id' => $this->user->id,
        'created_at' => now()->subDays(6),
    ]);

    $this->actingAs($this->user)
        ->delete(route('trees.destroy', $tree))
        ->assertForbidden();

    $this->assertDatabaseHas('trees', ['id' => $tree->id]);
});

test('delete forbidden for non-creator', function () {
    $tree = Tree::factory()->create(['user_id' => $this->user->id]);

    $this->actingAs($this->otherUser)
        ->delete(route('trees.destroy', $tree))
        ->assertForbidden();

    $this->assertDatabaseHas('trees', ['id' => $tree->id]);
});

test('tree deletable attribute respects 5 day window', function () {
    $newTree = Tree::factory()->create(['created_at' => now()]);
    $oldTree = Tree::factory()->create(['created_at' => now()->subDays(6)]);

    expect($newTree->deletable)->toBeTrue()
        ->and($oldTree->deletable)->toBeFalse();
});

test('tree status cast works correctly', function () {
    $tree = Tree::factory()->create(['status' => 'healthy']);

    expect($tree->status)->toBeInstanceOf(TreeStatus::class)
        ->and($tree->status->value)->toBe('healthy');
});
