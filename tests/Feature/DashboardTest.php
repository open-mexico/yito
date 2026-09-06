<?php

use App\Models\Tree;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});

test('dashboard provides user-scoped inventory metrics and recent trees', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    $recentTree = Tree::factory()->create([
        'user_id' => $user->id,
        'status' => 'healthy',
        'created_at' => now(),
    ]);
    Tree::factory()->create([
        'user_id' => $user->id,
        'status' => 'healthy',
        'created_at' => now()->subMinute(),
    ]);
    Tree::factory()->create([
        'user_id' => $user->id,
        'status' => 'pruned',
        'created_at' => now()->subMinutes(2),
    ]);
    Tree::factory()->create([
        'user_id' => $user->id,
        'status' => 'cut_down',
        'created_at' => now()->subMinutes(3),
    ]);
    Tree::factory()->create(['user_id' => $otherUser->id, 'status' => 'healthy']);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('dashboardStats.total', 4)
            ->where('dashboardStats.healthy', 2)
            ->where('dashboardStats.pruned', 1)
            ->where('dashboardStats.cutDown', 1)
            ->has('recentTrees.data', 4)
            ->where('recentTrees.data.0.id', $recentTree->id)
        );
});
