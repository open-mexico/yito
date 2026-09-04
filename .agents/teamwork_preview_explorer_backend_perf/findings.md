# Backend Performance & Architecture Audit Findings

**Target Codebase:** Yito (`/Users/macarthuror/Herd/yito`)  
**Auditor Role:** Backend Performance & Architecture Auditor (`teamwork_preview_explorer_backend_perf`)  
**Date:** 2026-09-03  
**Status:** Completed (Read-Only Audit)

---

## Executive Summary

An exhaustive, read-only audit of the Laravel backend codebase was conducted across all database migrations, Eloquent models, controllers, requests, policies, caching logic, seeders, and service providers.

Key findings summary:
- **Performance:** 10 distinct issues identified, including missing PostgreSQL foreign key indexes causing full-table sequential scans on high-volume tables (`trees`), absence of PostGIS GiST spatial index on geometry columns, un-invalidated `rememberForever` species cache, stale 20-minute cell caches never purged upon mutations, N+1 user creation in database seeders generating 20,000 queries for 10k trees, and missing lazy-loading safeguards in `AppServiceProvider`.
- **Architecture:** 11 distinct issues identified, including the complete absence of a database migration for the `TreeHistory` model, lack of `DB::transaction` encapsulation during tree creation, unverified client-supplied H3 spatial indices leading to spatial index corruption, strict type comparison failures in `TreePolicy` (`int` vs `string`), business logic and authorization leaks into model accessors (`$tree->deletable`), incomplete model casts, and fat controller methods lacking single-purpose Action classes.

---

## Performance

### PERF-01: Missing Database Index on Foreign Key `user_id` and Composite Sort Index in `trees` Table

- **File Path & Line Number(s):** `database/migrations/2026_06_10_014033_create_trees_table.php:16`
- **Severity:** Critical
- **Explanation:**  
  Unlike MySQL InnoDB, PostgreSQL does **not** automatically create an index on foreign key columns. In `create_trees_table.php`, `$table->foreignId('user_id')->constrained()->cascadeOnDelete();` creates a foreign key constraint but no B-tree index.  
  Every query filtering by user (such as `TreeController::index()`: `Tree::where('user_id', auth()->id())->latest()->paginate(15)` or `$user->trees`) and every cascade check on user deletion triggers an expensive **sequential table scan** across the entire `trees` table (10,000 to 100,000+ rows). Furthermore, because `latest()` sorts by `created_at DESC`, a composite index on `['user_id', 'created_at']` is essential to allow PostgreSQL to satisfy both the filter and the sort order within a single index scan without an in-memory or on-disk sort.

- **Current Code Snippet:**
```php
14:         Schema::create('trees', function (Blueprint $table) {
15:             $table->ulid('id')->primary();
16:             $table->foreignId('user_id')->constrained()->cascadeOnDelete();
17:             $table->string('specie')->nullable();
```

- **Proposed Refactored Code Snippet:**
```php
        Schema::create('trees', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete()->index();
            $table->string('specie')->nullable();
            $table->integer('trunk_width');                 // Trunk diameter in cm
            $table->float('height')->nullable();            // Height in meters
            $table->string('status')->default('healthy');   // healthy, pruned, cut_down, dead

            // PostGIS geometry (precise coordinates, SRID 4326)
            if (config('database.default') === 'pgsql') {
                $table->magellanPoint('location', 4326);
                $table->spatialIndex('location');
            } else {
                $table->text('location');
            }

            // H3 index for fast spatial queries
            $table->string('h3_index_8')->index();

            $table->timestamps();

            // Composite index for fast user dashboard pagination and chronological lookups
            $table->index(['user_id', 'created_at']);
        });
```

---

### PERF-02: Missing Spatial GiST Index on PostGIS `location` Column

- **File Path & Line Number(s):** `database/migrations/2026_06_10_014033_create_trees_table.php:24-28`
- **Severity:** High
- **Explanation:**  
  The migration specifies a PostGIS geometry column using Magellan: `$table->magellanPoint('location', 4326);`. However, no spatial GiST (Generalized Search Tree) index is created for the column.  
  Without a GiST index, any native PostGIS spatial operations (e.g. `ST_DWithin`, bounding box queries `&&`, distance calculations, nearest-neighbor searches, or spatial clustering) must execute a sequential scan of every row in the table, computing geometry functions on each row. In production with 100k+ trees, spatial queries will experience massive latency degradation.

- **Current Code Snippet:**
```php
22:             // PostGIS geometry (precise coordinates, SRID 4326)
23:             // magellanPoint() only works on PostgreSQL; text fallback for SQLite
24:             if (config('database.default') === 'pgsql') {
25:                 $table->magellanPoint('location', 4326);
26:             } else {
27:                 $table->text('location'); // SQLite stores geometry as text (WKT/GeoJSON)
28:             }
```

- **Proposed Refactored Code Snippet:**
```php
            // PostGIS geometry (precise coordinates, SRID 4326)
            // magellanPoint() only works on PostgreSQL; text fallback for SQLite
            if (config('database.default') === 'pgsql') {
                $table->magellanPoint('location', 4326);
                $table->spatialIndex('location');
            } else {
                $table->text('location'); // SQLite stores geometry as text (WKT/GeoJSON)
            }
```

---

### PERF-03: Missing Database Index on `specie` Column in `trees` Table

- **File Path & Line Number(s):** `database/migrations/2026_06_10_014033_create_trees_table.php:17`
- **Severity:** Medium
- **Explanation:**  
  The `specie` column is queried using `Tree::distinct()->whereNotNull('specie')->pluck('specie')` in three distinct locations: `MapController::welcome()`, `TreeController::create()`, and `TreeController::edit()`. In addition, trees are filtered by species on the interactive map (`TreeMap.vue`).  
  Because `specie` lacks an index, PostgreSQL must execute a sequential table scan and build a hash or sort table to compute distinct values across 100k+ records. An index on `specie` allows an index-only scan to resolve distinct species almost instantaneously.

- **Current Code Snippet:**
```php
16:             $table->foreignId('user_id')->constrained()->cascadeOnDelete();
17:             $table->string('specie')->nullable();
18:             $table->integer('trunk_width');                 // Trunk diameter in cm
```

- **Proposed Refactored Code Snippet:**
```php
            $table->foreignId('user_id')->constrained()->cascadeOnDelete()->index();
            $table->string('specie')->nullable()->index();
            $table->integer('trunk_width');                 // Trunk diameter in cm
```

---

### PERF-04: Missing `Model::preventLazyLoading()` and Strict Mode in `AppServiceProvider`

- **File Path & Line Number(s):** `app/Providers/AppServiceProvider.php:24-27`
- **Severity:** High
- **Explanation:**  
  Per Laravel database performance best practices (`rules/db-performance.md` §1.2), applications should enforce `Model::preventLazyLoading(! app()->isProduction())` or `Model::shouldBeStrict(! app()->isProduction())` in `AppServiceProvider::boot()`.  
  Currently, lazy loading is neither detected nor prohibited in local development or automated tests. As the application grows (e.g. accessing `$tree->creator`, `$tree->history`, or `$user->passkeys` within resources or loops), N+1 queries will go completely undetected until they cause severe latency and connection pool exhaustion in production.

- **Current Code Snippet:**
```php
24:     public function boot(): void
25:     {
26:         $this->configureDefaults();
27:     }
28: 
29:     /**
30:      * Configure default behaviors for production-ready applications.
31:      */
32:     protected function configureDefaults(): void
33:     {
34:         Date::use(CarbonImmutable::class);
35: 
36:         DB::prohibitDestructiveCommands(
37:             app()->isProduction(),
38:         );
```

- **Proposed Refactored Code Snippet:**
```php
    public function boot(): void
    {
        $this->configureDefaults();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        \Illuminate\Database\Eloquent\Model::shouldBeStrict(! app()->isProduction());

        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
```

---

### PERF-05: Missing Cache Invalidation for `tree_species` Cache Upon Tree Mutations

- **File Path & Line Number(s):** `app/Http/Controllers/TreeController.php:49-64, 97-113, 118-125`
- **Severity:** High
- **Explanation:**  
  In `MapController::welcome()`, `TreeController::create()`, and `TreeController::edit()`, the list of species is cached indefinitely using:  
  `Cache::rememberForever('tree_species', fn () => Tree::distinct()->...)`  
  However, in `TreeController::store()`, `update()`, and `destroy()`, there is **no cache invalidation** (`Cache::forget('tree_species')`).  
  Once cached on the first page visit, any new tree added with a new species will **never** appear in the species dropdown or map filter. Conversely, if all trees of a species are pruned or removed, the stale species remains permanently in cache.

- **Current Code Snippet (`TreeController.php:49-64`):**
```php
49:     public function store(StoreTreeRequest $request): RedirectResponse
50:     {
51:         $validated = $request->validated();
52: 
53:         $tree = Tree::create([
54:             'user_id' => auth()->id(),
55:             'specie' => $validated['specie'] ?? null,
56:             'trunk_width' => $validated['trunk_width'],
57:             'height' => $validated['height'] ?? null,
58:             'status' => $validated['status'],
59:             'location' => Point::makeGeodetic($validated['latitude'], $validated['longitude']),
60:             'h3_index_8' => $validated['h3_index_8'],
61:         ]);
62: 
63:         return redirect()->route('trees.show', $tree);
64:     }
```

- **Proposed Refactored Code Snippet:**
```php
    public function store(StoreTreeRequest $request, CreateTreeAction $createTree): RedirectResponse
    {
        $tree = $createTree->execute($request->validated(), $request->user());

        Cache::forget('tree_species');
        Cache::forget("trees.cell.{$tree->h3_index_8}");

        return redirect()->route('trees.show', $tree);
    }
```
*(Also apply `Cache::forget('tree_species')` and `Cache::forget("trees.cell.{$tree->h3_index_8}")` in `update()` and `destroy()`, or centralize via an Eloquent Model Observer).*

---

### PERF-06: Missing Cache Invalidation for Per-Cell Tree Caches (`trees.cell.{$h3}`)

- **File Path & Line Number(s):** `app/Http/Controllers/TreeController.php:49-64, 97-113, 118-125` (and `MapController.php:15`)
- **Severity:** High
- **Explanation:**  
  `MapController::cachedTreesForCells` caches tree query results partitioned by H3 cell for 20 minutes (`CELL_CACHE_TTL_MINUTES = 20`):  
  `Cache::putMany($toStore, now()->addMinutes(self::CELL_CACHE_TTL_MINUTES));` with key `"trees.cell.{$cellId}"`.  
  When a tree is created, modified (such as changing coordinates, status, or width), or deleted in `TreeController`, the corresponding cell cache is never purged.  
  As a result, map visitors viewing that H3 cell receive stale data from Redis/database cache for up to 20 minutes. A newly created tree will not render on the map, an edited tree will show outdated attributes, and a deleted tree will remain on the map and trigger a 404 when clicked.

- **Current Code Snippet (`TreeController.php:118-125`):**
```php
118:     public function destroy(Tree $tree): RedirectResponse
119:     {
120:         $this->authorize('delete', $tree);
121: 
122:         $tree->delete();
123: 
124:         return redirect()->route('trees.index');
125:     }
```

- **Proposed Refactored Code Snippet:**
```php
    public function destroy(Tree $tree): RedirectResponse
    {
        $this->authorize('delete', $tree);

        $cell = $tree->h3_index_8;
        $tree->delete();

        Cache::forget("trees.cell.{$cell}");
        Cache::forget('tree_species');

        return redirect()->route('trees.index');
    }
```

---

### PERF-07: In-Memory Sorting Instead of Database-Level Ordering for Distinct Species

- **File Path & Line Number(s):** `app/Http/Controllers/MapController.php:23-29` (also `TreeController.php:37-42, 85-90`)
- **Severity:** Medium
- **Explanation:**  
  In `MapController::welcome()` and `TreeController::create()` / `edit()`, distinct species are fetched and sorted as follows:
  ```php
  Tree::distinct()->whereNotNull('specie')->pluck('specie')->sort()->values()->toArray()
  ```
  This performs an unsorted query against the database, loads all strings into a PHP Collection object, and runs PHP's in-memory `sort()`.  
  By appending `->orderBy('specie')` to the Eloquent query, PostgreSQL sorts the values natively using its B-tree index (see PERF-03), avoiding memory overhead and collection instantiation.

- **Current Code Snippet (`MapController.php:23-29`):**
```php
23:             'speciesOptions' => Cache::rememberForever('tree_species', fn () => Tree::distinct()
24:                 ->whereNotNull('specie')
25:                 ->pluck('specie')
26:                 ->sort()
27:                 ->values()
28:                 ->toArray()
29:             ),
```

- **Proposed Refactored Code Snippet:**
```php
            'speciesOptions' => Cache::rememberForever('tree_species', fn () => Tree::query()
                ->whereNotNull('specie')
                ->distinct()
                ->orderBy('specie')
                ->pluck('specie')
                ->all()
            ),
```

---

### PERF-08: N+1 User Creation and Massive Insert Overhead in `TreeSeeder`

- **File Path & Line Number(s):** `database/seeders/TreeSeeder.php:13-18` and `database/factories/TreeFactory.php:33`
- **Severity:** High
- **Explanation:**  
  In `database/factories/TreeFactory.php:33`, the definition sets: `'user_id' => User::factory()`.  
  When `TreeSeeder::run()` executes `Tree::factory(10_000)->create()`, it creates a brand-new `User` record for **every single tree**, executing **20,000 individual insert queries** (10,000 users + 10,000 trees).  
  In local development or CI, this causes seeding to take minutes, bloats the database with dummy user accounts, and risks memory exhaustion.  
  Per Laravel testing and factory best practices (`rules/testing.md` §8.5), factories should use `recycle()` or pre-seed a pool of users (e.g. 50 users) and distribute the trees across them.

- **Current Code Snippet (`database/seeders/TreeSeeder.php:13-18`):**
```php
13:     public function run(): void
14:     {
15:         $count = app()->environment('testing') ? 1_000 : 10_000;
16:         Tree::factory($count)->create();
17:     }
```

- **Proposed Refactored Code Snippet:**
```php
    public function run(): void
    {
        $count = app()->environment('testing') ? 1_000 : 10_000;
        $userCount = app()->environment('testing') ? 10 : 50;

        $users = \App\Models\User::factory($userCount)->create();

        \App\Models\Tree::factory($count)
            ->recycle($users)
            ->create();
    }
```

---

### PERF-09: Unnecessary Intermediate Collection Allocations in `MapController`

- **File Path & Line Number(s):** `app/Http/Controllers/MapController.php:99-102`
- **Severity:** Low
- **Explanation:**  
  In `cachedTreesForCells()`, the cached array of cell results is flattened using:
  ```php
  return collect($cached)
      ->flatMap(static fn (mixed $trees): array => $trees ?? [])
      ->values()
      ->all();
  ```
  Map panning and zooming triggers frequent partial reload requests sending up to 30 H3 cells. Instantiating a `Collection` object and running `flatMap` with closures on every request causes unnecessary heap allocations.  
  Using native PHP `array_merge(...array_values($cached))` is substantially faster, zero-allocation, and idiomatic.

- **Current Code Snippet:**
```php
99:         return collect($cached)
100:             ->flatMap(static fn (mixed $trees): array => $trees ?? [])
101:             ->values()
102:             ->all();
```

- **Proposed Refactored Code Snippet:**
```php
        $trees = array_filter($cached, static fn (mixed $cellTrees): bool => is_array($cellTrees) && ! empty($cellTrees));

        if (empty($trees)) {
            return [];
        }

        return array_merge(...array_values($trees));
```

---

### PERF-10: Missing Composite Index on `['user_id', 'created_at']` in `passkeys` Table

- **File Path & Line Number(s):** `database/migrations/2024_01_01_000000_create_passkeys_table.php:23`
- **Severity:** Low
- **Explanation:**  
  `SecurityController::edit()` queries:
  ```php
  $request->user()->passkeys()->select([...])->latest()->get()
  ```
  This generates: `SELECT id, name, credential, created_at, last_used_at FROM passkeys WHERE user_id = ? ORDER BY created_at DESC`.  
  The migration currently indexes only `user_id`. PostgreSQL must perform an index scan on `user_id` followed by a sort operation on `created_at`. A composite index on `['user_id', 'created_at']` allows direct reverse index scanning.

- **Current Code Snippet:**
```php
21:             $table->timestamps();
22: 
23:             $table->index('user_id');
24:         });
```

- **Proposed Refactored Code Snippet:**
```php
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });
```

---

## Architecture

### ARCH-01: Complete Absence of Database Migration for `TreeHistory` Entity

- **File Path & Line Number(s):** `app/Models/TreeHistory.php:1-56` (and `database/migrations/`)
- **Severity:** Critical
- **Explanation:**  
  `TreeHistory` is a core domain entity specified in `CONTEXT.md` §3 and implemented in `app/Models/TreeHistory.php`. `Tree` has a `history()` relationship (`hasMany(TreeHistory::class)`), and `User` has a `treeHistories()` relationship.  
  However, **no database migration exists** for the `tree_histories` table anywhere in `database/migrations/`.  
  Any code calling `$tree->history` or attempting to create a history record fails immediately with a `QueryException` ("relation 'tree_histories' does not exist").  
  A migration is required with foreign keys (`tree_id` referencing `trees.id` with ULID and cascade delete, `user_id` referencing `users.id` with cascade delete), appropriate columns (`action_type`, `notes`, `date`), and chronological composite indexes.

- **Current Code Snippet (`app/Models/TreeHistory.php:22-26`):**
```php
22: #[Fillable(['tree_id', 'user_id', 'action_type', 'notes', 'date'])]
23: class TreeHistory extends Model
24: {
25:     use HasUlids;
```
*(No corresponding file exists in `database/migrations/`)*

- **Proposed Refactored Code Snippet (`database/migrations/2026_06_10_014040_create_tree_histories_table.php`):**
```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('tree_histories', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tree_id')->constrained('trees')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('action_type'); // created, pruned, watered, cut_down, measured
            $table->text('notes')->nullable();
            $table->date('date');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tree_id', 'date']);
            $table->index(['user_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tree_histories');
    }
};
```

---

### ARCH-02: Missing Database Transaction (`DB::transaction`) and Missing Initial `TreeHistory` Creation

- **File Path & Line Number(s):** `app/Http/Controllers/TreeController.php:49-64`
- **Severity:** High
- **Explanation:**  
  Per `CONTEXT.md` §3 ("TreeHistory (Maintenance Log)"):  
  *"First record created transactionally when a tree is added (action_type = 'created'). Use database transactions when saving a Tree and its initial TreeHistory record simultaneously."*  
  In `TreeController::store()`, no `TreeHistory` record is created, and no database transaction (`DB::transaction`) is used. If a tree is created without its initial history record, the audit log is broken from inception. When history logging is added, performing multi-table writes without a transaction risks orphaned records or partial database states upon error.

- **Current Code Snippet:**
```php
49:     public function store(StoreTreeRequest $request): RedirectResponse
50:     {
51:         $validated = $request->validated();
52: 
53:         $tree = Tree::create([
54:             'user_id' => auth()->id(),
55:             'specie' => $validated['specie'] ?? null,
56:             'trunk_width' => $validated['trunk_width'],
57:             'height' => $validated['height'] ?? null,
58:             'status' => $validated['status'],
59:             'location' => Point::makeGeodetic($validated['latitude'], $validated['longitude']),
60:             'h3_index_8' => $validated['h3_index_8'],
61:         ]);
62: 
63:         return redirect()->route('trees.show', $tree);
64:     }
```

- **Proposed Refactored Code Snippet:**
```php
    public function store(StoreTreeRequest $request, CreateTreeAction $createTree): RedirectResponse
    {
        $tree = $createTree->execute($request->validated(), $request->user());

        return redirect()->route('trees.show', $tree);
    }
```
*Where `CreateTreeAction` executes:*
```php
namespace App\Actions;

use App\Models\Tree;
use App\Models\TreeHistory;
use App\Models\User;
use Clickbar\Magellan\Data\Geometries\Point;
use Foysal50x\H3\H3;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class CreateTreeAction
{
    public function execute(array $data, User $user): Tree
    {
        return DB::transaction(function () use ($data, $user): Tree {
            $lat = (float) $data['latitude'];
            $lng = (float) $data['longitude'];

            // Derive H3 index authoritatively on the backend
            $h3 = H3::getInstance();
            $h3Cell = $h3->latLngToCell($lat, $lng, 8);
            $h3Index = $h3->h3ToString($h3Cell);

            $tree = Tree::create([
                'user_id' => $user->id,
                'specie' => $data['specie'] ?? null,
                'trunk_width' => $data['trunk_width'],
                'height' => $data['height'] ?? null,
                'status' => $data['status'],
                'location' => Point::makeGeodetic($lat, $lng),
                'h3_index_8' => $h3Index,
            ]);

            TreeHistory::create([
                'tree_id' => $tree->id,
                'user_id' => $user->id,
                'action_type' => 'created',
                'notes' => 'Tree cataloged in registry',
                'date' => now()->toDateString(),
            ]);

            Cache::forget('tree_species');
            Cache::forget("trees.cell.{$h3Index}");

            return $tree;
        });
    }
}
```

---

### ARCH-03: Client-Supplied `h3_index_8` Without Server-Side Coordinate Derivation or Verification

- **File Path & Line Number(s):** `app/Http/Controllers/TreeController.php:53-61` and `app/Http/Requests/StoreTreeRequest.php:34`
- **Severity:** High
- **Explanation:**  
  `StoreTreeRequest` and `UpdateTreeRequest` accept `h3_index_8` directly from the client:
  ```php
  'h3_index_8' => ['required', 'string', 'max:20'],
  ```
  `TreeController::store()` blindly writes this string to the database.  
  The H3 resolution-8 index is a deterministic spatial hash calculated directly from `latitude` and `longitude`. If a client sends inconsistent coordinates and H3 cell ID, spatial queries (`whereIn('h3_index_8', $cells)`) will fail to find trees at their actual coordinates, corrupting spatial index integrity.  
  The application already has `foysal50x/h3-php` installed and PHP FFI enabled. The server must compute `h3_index_8` from the coordinates or validate that the provided index matches the coordinates.

- **Current Code Snippet (`app/Http/Requests/StoreTreeRequest.php:26-36`):**
```php
26:     public function rules(): array
27:     {
28:         return [
29:             'specie' => ['nullable', 'string', 'max:255'],
30:             'trunk_width' => ['required', 'integer', 'min:1'],
31:             'height' => ['nullable', 'numeric', 'min:0'],
32:             'status' => ['required', new Enum(TreeStatus::class)],
33:             'latitude' => ['required', 'numeric', 'between:-90,90'],
34:             'longitude' => ['required', 'numeric', 'between:-180,180'],
35:             'h3_index_8' => ['required', 'string', 'max:20'],
36:         ];
37:     }
```

- **Proposed Refactored Code Snippet:**
```php
    public function rules(): array
    {
        return [
            'specie' => ['nullable', 'string', 'max:255'],
            'trunk_width' => ['required', 'integer', 'min:1'],
            'height' => ['nullable', 'numeric', 'min:0'],
            'status' => ['required', new Enum(TreeStatus::class)],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'h3_index_8' => ['nullable', 'string', 'max:20'],
        ];
    }

    /**
     * Compute authoritative H3 index if not provided or to ensure integrity.
     */
    public function resolvedH3Index(): string
    {
        $h3 = \Foysal50x\H3\H3::getInstance();
        $cell = $h3->latLngToCell((float) $this->input('latitude'), (float) $this->input('longitude'), 8);

        return $h3->h3ToString($cell);
    }
```

---

### ARCH-04: Business Logic Leak in `TreeController` Instead of Single-Purpose Actions

- **File Path & Line Number(s):** `app/Http/Controllers/TreeController.php:49-64, 97-113, 118-125`
- **Severity:** Medium
- **Explanation:**  
  Per Laravel architecture best practices (`rules/architecture.md` §15.1 and `rules/routing.md` §10.4):  
  *"Extract discrete business operations into invokable Action classes. Aim for under 10 lines per method."*  
  `TreeController` directly handles spatial geometry point construction (`Point::makeGeodetic`), coordinate extraction, update attribute filtering (`collect($validated)->except(...)`), model persistence, and cache eviction.  
  These operations should be encapsulated into single-purpose actions (`CreateTreeAction`, `UpdateTreeAction`, `DeleteTreeAction`), making them unit-testable without HTTP scaffolding and reusable across web, API, or CLI commands.

- **Current Code Snippet (`app/Http/Controllers/TreeController.php:97-113`):**
```php
97:     public function update(UpdateTreeRequest $request, Tree $tree): RedirectResponse
98:     {
99:         $this->authorize('update', $tree);
100: 
101:         $validated = $request->validated();
102: 
103:         $updateData = collect($validated)->except(['latitude', 'longitude', 'h3_index_8'])->toArray();
104: 
105:         if (isset($validated['latitude']) && isset($validated['longitude'])) {
106:             $updateData['location'] = Point::makeGeodetic($validated['latitude'], $validated['longitude']);
107:             $updateData['h3_index_8'] = $validated['h3_index_8'] ?? $tree->h3_index_8;
108:         }
109: 
110:         $tree->update($updateData);
111: 
112:         return redirect()->route('trees.show', $tree);
113:     }
```

- **Proposed Refactored Code Snippet:**
```php
    public function update(UpdateTreeRequest $request, Tree $tree, UpdateTreeAction $updateTree): RedirectResponse
    {
        $this->authorize('update', $tree);

        $updateTree->execute($tree, $request->validated());

        return redirect()->route('trees.show', $tree);
    }
```

---

### ARCH-05: Strict Comparison Bug in `TreePolicy` Due to Type Annotation Mismatch (`int` vs `string`)

- **File Path & Line Number(s):** `app/Policies/TreePolicy.php:39, 47` and `app/Models/Tree.php:20`
- **Severity:** High
- **Explanation:**  
  `TreePolicy::update()` and `delete()` perform strict equality comparisons:
  ```php
  return $user->id === $tree->user_id;
  ```
  However, in `app/Models/User.php:19`, `$user->id` is typed as an `int` (matching `users.id` auto-increment bigInteger in `0001_01_01_000000_create_users_table.php`).  
  In `app/Models/Tree.php:20`, `$tree->user_id` is documented as `string` (`@property string $user_id`).  
  Larastan (PHPStan) flags this with:  
  `Strict comparison using === between int and string will always evaluate to false. (identical.alwaysFalse)`  
  This indicates an architectural inconsistency between the User primary key (`int`) and the Tree foreign key type definition (`string`). In addition, if `users.id` was intended to be ULID per `CONTEXT.md` §1 ("ULID for all entity IDs"), `users` was incorrectly migrated as auto-increment int, causing type discrepancies throughout the domain layer.  
  `Tree.php` must annotate `@property int $user_id`, or `TreePolicy` must cast/compare consistently.

- **Current Code Snippet (`app/Policies/TreePolicy.php:37-48`):**
```php
37:     public function update(User $user, Tree $tree): bool
38:     {
39:         return $user->id === $tree->user_id;
40:     }
41: 
42:     /**
43:      * Determine whether the user can delete the model.
44:      */
45:     public function delete(User $user, Tree $tree): bool
46:     {
47:         return $user->id === $tree->user_id && $tree->deletable;
48:     }
```

- **Proposed Refactored Code Snippet:**
```php
    public function update(User $user, Tree $tree): bool
    {
        return (int) $user->id === (int) $tree->user_id;
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Tree $tree): bool
    {
        return (int) $user->id === (int) $tree->user_id && $tree->isWithinDeletionWindow();
    }
```
*(And in `app/Models/Tree.php:20`, update `@property int $user_id` to accurately reflect the database foreign key schema).*

---

### ARCH-06: Authorization Logic Leaked into Model Accessor (`$tree->deletable`)

- **File Path & Line Number(s):** `app/Models/Tree.php:57-60` and `app/Http/Resources/TreeResource.php:30`
- **Severity:** Medium
- **Explanation:**  
  `Tree::getDeletableAttribute()` evaluates:
  ```php
  return $this->created_at?->diffInDays(now()) < 5;
  ```
  This is serialized in `TreeResource` under `'deletable' => $this->deletable`.  
  This exhibits two architectural defects:
  1. **Authorization logic in model presentation:** Whether an entity can be deleted is an authorization concern, governed by `TreePolicy::delete()`. Exposing a boolean `deletable: true` on public map endpoints tells any visitor (even unauthenticated) that the tree is "deletable", even though only the creator can delete it.
  2. **Static analysis nullsafe warning:** PHPStan reports `Using nullsafe method call on non-nullable type Illuminate\Support\Carbon. Use -> instead.` on line 59.  
  The logic should be encapsulated in a domain method (e.g. `$tree->isWithinDeletionWindow()`) called by `TreePolicy`, and `TreeResource` should evaluate `$request->user()?->can('delete', $this->resource)`.

- **Current Code Snippet (`app/Models/Tree.php:54-61`):**
```php
54:     /**
55:      * Check if tree can be deleted (within 5 days of creation).
56:      */
57:     public function getDeletableAttribute(): bool
58:     {
59:         return $this->created_at?->diffInDays(now()) < 5;
60:     }
```

- **Proposed Refactored Code Snippet:**
```php
    /**
     * Check if the tree is within its allowable 5-day deletion window.
     */
    public function isWithinDeletionWindow(): bool
    {
        return $this->created_at !== null && $this->created_at->diffInDays(now()) < 5;
    }
```
*And in `TreeResource.php:30`:*
```php
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'specie' => $this->specie,
            'trunk_width' => $this->trunk_width,
            'height' => $this->height,
            'status' => $this->status,
            'location' => $this->location?->jsonSerialize(),
            'user_id' => $this->user_id,
            'created_at' => $this->created_at,
            'can_delete' => (bool) $request->user()?->can('delete', $this->resource),
        ];
    }
```

---

### ARCH-07: Incomplete `TreeHistory` Model Definition (Missing Casts & Broken Timestamps)

- **File Path & Line Number(s):** `app/Models/TreeHistory.php:22-35`
- **Severity:** Medium
- **Explanation:**  
  `TreeHistory.php` has two significant Eloquent architectural shortcomings:
  1. **Disabled timestamps (`$timestamps = false`) without `created_at` handling:** Disabling timestamps means Eloquent will **never** set `created_at` when `TreeHistory::create()` is invoked. If the schema has a `created_at` column, records will be inserted with null unless explicitly passed. Per Laravel convention (`rules/eloquent.md`), when only `created_at` is needed, set `const UPDATED_AT = null;` while keeping `$timestamps = true;`.
  2. **Missing `casts()` method:** The `date` column is not cast to a `Carbon` date, and `created_at` is not cast to `datetime`. In templates and controllers, developers will have to parse raw strings with `Carbon::parse()` instead of utilizing Carbon instances.

- **Current Code Snippet (`app/Models/TreeHistory.php:22-35`):**
```php
22: #[Fillable(['tree_id', 'user_id', 'action_type', 'notes', 'date'])]
23: class TreeHistory extends Model
24: {
25:     use HasUlids;
26: 
27:     /**
28:      * Indicates if the model should be timestamped.
29:      *
30:      * Only created_at — history records are immutable.
31:      *
32:      * @var bool
33:      */
34:     public $timestamps = false;
```

- **Proposed Refactored Code Snippet:**
```php
#[Fillable(['tree_id', 'user_id', 'action_type', 'notes', 'date'])]
class TreeHistory extends Model
{
    use HasUlids;

    /**
     * Disable updated_at while preserving automated created_at stamping.
     */
    public const UPDATED_AT = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date',
            'created_at' => 'datetime',
        ];
    }
```

---

### ARCH-08: Model Default Attributes Not Mirrored in `Tree` Model

- **File Path & Line Number(s):** `app/Models/Tree.php:33-38`
- **Severity:** Low
- **Explanation:**  
  In `create_trees_table.php`, the status column has a database default:  
  `$table->string('status')->default('healthy');`  
  However, `Tree.php` does not mirror this default in `protected $attributes = [...]`.  
  Per Laravel best practices (`rules/migrations.md` §16.5):  
  *"Mirror Defaults in Model `$attributes`: When a column has a database default, mirror it in the model so new instances have correct values before saving."*  
  Without this, any new in-memory instance (`new Tree()`) has `$tree->status === null` until persisted and reloaded from the database.

- **Current Code Snippet (`app/Models/Tree.php:33-38`):**
```php
33: #[Fillable(['user_id', 'specie', 'trunk_width', 'height', 'status', 'location', 'h3_index_8'])]
34: class Tree extends Model
35: {
36:     /** @use HasFactory<TreeFactory> */
37:     use HasFactory, HasUlids;
```

- **Proposed Refactored Code Snippet:**
```php
#[Fillable(['user_id', 'specie', 'trunk_width', 'height', 'status', 'location', 'h3_index_8'])]
class Tree extends Model
{
    /** @use HasFactory<TreeFactory> */
    use HasFactory, HasUlids;

    /**
     * The model's default attribute values.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => TreeStatus::Healthy,
    ];
```

---

### ARCH-09: Direct Query on `Tree` Instead of Scoped Relationship in `TreeController::index`

- **File Path & Line Number(s):** `app/Http/Controllers/TreeController.php:22-25`
- **Severity:** Low
- **Explanation:**  
  In `TreeController::index()`:
  ```php
  $trees = Tree::where('user_id', auth()->id())->latest()->paginate(15);
  ```
  `User` already defines `public function trees(): HasMany`.  
  Per Laravel Eloquent best practices (`rules/eloquent.md` §5.6), querying through the authenticated user relationship (`$request->user()->trees()->latest()->paginate(15)`) or using `Tree::whereBelongsTo($request->user())` provides superior encapsulation, prevents hardcoding foreign key strings, and guarantees proper tenant/user scoping.

- **Current Code Snippet:**
```php
20:     public function index(): Response
21:     {
22:         $trees = Tree::where('user_id', auth()->id())
23:             ->latest()
24:             ->paginate(15);
```

- **Proposed Refactored Code Snippet:**
```php
    public function index(Request $request): Response
    {
        $trees = $request->user()
            ->trees()
            ->latest()
            ->paginate(15);

        return Inertia::render('trees/Index', [
            'trees' => TreeResource::collection($trees)->response()->getData(true),
        ]);
    }
```

---

### ARCH-10: Inline Data Transformation in `SecurityController` Instead of Eloquent API Resource

- **File Path & Line Number(s):** `app/Http/Controllers/Settings/SecurityController.php:24-39`
- **Severity:** Low
- **Explanation:**  
  `SecurityController::edit()` formats passkeys using an ad-hoc inline `->map()` closure:
  ```php
  ->map(fn ($passkey) => [
      'id' => $passkey->id,
      'name' => $passkey->name,
      'authenticator' => $passkey->authenticator,
      'created_at_diff' => $passkey->created_at->diffForHumans(),
      'last_used_at_diff' => $passkey->last_used_at?->diffForHumans(),
  ])
  ```
  Per Laravel conventions and `AGENTS.md` ("APIs & Eloquent Resources"), formatting data for frontend consumption should be done via Eloquent API Resources (`JsonResource`). This prevents data transformation logic from bloating the controller and allows uniform serialization across web and API contexts.

- **Current Code Snippet (`app/Http/Controllers/Settings/SecurityController.php:24-39`):**
```php
24:             'passkeys' => Features::canManagePasskeys()
25:                 ? $request->user()
26:                     ->passkeys()
27:                     ->select(['id', 'name', 'credential', 'created_at', 'last_used_at'])
28:                     ->latest()
29:                     ->get()
30:                     ->map(fn ($passkey) => [
31:                         'id' => $passkey->id,
32:                         'name' => $passkey->name,
33:                         'authenticator' => $passkey->authenticator,
34:                         'created_at_diff' => $passkey->created_at->diffForHumans(),
35:                         'last_used_at_diff' => $passkey->last_used_at?->diffForHumans(),
36:                     ])
37:                     ->values()
38:                     ->all()
39:                 : [],
```

- **Proposed Refactored Code Snippet:**
```php
            'passkeys' => Features::canManagePasskeys()
                ? PasskeyResource::collection(
                    $request->user()->passkeys()->select(['id', 'user_id', 'name', 'credential', 'created_at', 'last_used_at'])->latest()->get()
                )->resolve($request)
                : [],
```
*Where `PasskeyResource` is:*
```php
namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PasskeyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'authenticator' => $this->authenticator,
            'created_at_diff' => $this->created_at->diffForHumans(),
            'last_used_at_diff' => $this->last_used_at?->diffForHumans(),
        ];
    }
}
```

---

### ARCH-11: Duplicated Cached Species Retrieval Logic Across Multiple Controllers

- **File Path & Line Number(s):** `app/Http/Controllers/MapController.php:23-29`, `app/Http/Controllers/TreeController.php:37-42, 85-90`
- **Severity:** Low
- **Explanation:**  
  The caching logic:
  ```php
  'speciesOptions' => Cache::rememberForever('tree_species', fn () => Tree::distinct()
      ->whereNotNull('specie')
      ->pluck('specie')
      ...
  ```
  is duplicated verbatim across three actions: `MapController::welcome()`, `TreeController::create()`, and `TreeController::edit()`.  
  Violates DRY and makes cache invalidation, key renaming, or switching to `Cache::flexible()` prone to oversights.  
  This query should be extracted to a method on the `Tree` model (`Tree::getCachedSpecies()`) or a dedicated query service.

- **Current Code Snippet (`app/Http/Controllers/TreeController.php:37-42`):**
```php
37:             'speciesOptions' => Cache::rememberForever('tree_species', fn () => Tree::distinct()
38:                 ->whereNotNull('specie')
39:                 ->pluck('specie')
40:                 ->sort()
41:                 ->values()
42:             ),
```

- **Proposed Refactored Code Snippet:**
```php
    // In app/Models/Tree.php:
    /**
     * Get the cached list of distinct tree species.
     *
     * @return array<int, string>
     */
    public static function getCachedSpecies(): array
    {
        return Cache::flexible('tree_species', [1800, 3600], fn () => static::query()
            ->whereNotNull('specie')
            ->distinct()
            ->orderBy('specie')
            ->pluck('specie')
            ->all()
        );
    }

    // In Controllers (MapController & TreeController):
    'speciesOptions' => Tree::getCachedSpecies(),
```
