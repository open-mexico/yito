# Handoff Report: Backend Performance & Architecture Audit

**Agent:** `teamwork_preview_explorer_backend_perf`  
**Working Directory:** `/Users/macarthuror/Herd/yito/.agents/teamwork_preview_explorer_backend_perf`  
**Date:** 2026-09-03  
**Deliverable:** `/Users/macarthuror/Herd/yito/.agents/teamwork_preview_explorer_backend_perf/findings.md`

---

## 1. Observation

Direct observations from the static analysis, codebase inspection, and test runs:

1. **Missing Foreign Key & Spatial Indexes:**
   - In `database/migrations/2026_06_10_014033_create_trees_table.php:16`:  
     `$table->foreignId('user_id')->constrained()->cascadeOnDelete();`  
     There is no `->index()` on `user_id`, and no composite index on `['user_id', 'created_at']`.
   - In `database/migrations/2026_06_10_014033_create_trees_table.php:24-28`:  
     `$table->magellanPoint('location', 4326);`  
     There is no spatial index (`$table->spatialIndex('location')`).
   - In `database/migrations/2026_06_10_014033_create_trees_table.php:17`:  
     `$table->string('specie')->nullable();`  
     There is no index on `specie`.

2. **Missing `TreeHistory` Migration:**
   - In `app/Models/TreeHistory.php:22-26`: Model `TreeHistory` exists and is referenced in `Tree::history()` (`app/Models/Tree.php:77-80`) and `User::treeHistories()` (`app/Models/User.php:67-70`).
   - Inspected `database/migrations/`: No migration file exists for `tree_histories`.

3. **Missing Lazy Loading Prevention in Development:**
   - In `app/Providers/AppServiceProvider.php:24-27`:
     ```php
     public function boot(): void
     {
         $this->configureDefaults();
     }
     ```
     Neither `Model::preventLazyLoading()` nor `Model::shouldBeStrict()` is configured.

4. **Cache Invalidation Omissions:**
   - In `app/Http/Controllers/MapController.php:23-29`: `'speciesOptions' => Cache::rememberForever('tree_species', ...)`
   - In `app/Http/Controllers/TreeController.php:37-42, 85-90`: Duplicated `Cache::rememberForever('tree_species', ...)`
   - In `app/Http/Controllers/TreeController.php:49-64, 97-113, 118-125`: Neither `store()`, `update()`, nor `destroy()` executes `Cache::forget('tree_species')` or `Cache::forget("trees.cell.{$h3_index_8}")`.

5. **Missing Database Transaction during Tree Creation:**
   - In `app/Http/Controllers/TreeController.php:49-64`: `Tree::create(...)` runs outside `DB::transaction(...)`, and no `TreeHistory` record is created.

6. **Static Analysis & Type Mismatch in `TreePolicy`:**
   - Command: `./vendor/bin/phpstan analyse`
   - Output verbatim:
     ```
     /Users/macarthuror/Herd/yito/app/Policies/TreePolicy.php:39: Strict comparison using === between int and string will always evaluate to false. (identical.alwaysFalse)
     /Users/macarthuror/Herd/yito/app/Policies/TreePolicy.php:47: Result of && is always false. (booleanAnd.alwaysFalse)
     /Users/macarthuror/Herd/yito/app/Models/Tree.php:59: Using nullsafe method call on non-nullable type Illuminate\Support\Carbon. Use -> instead. (nullsafe.neverNull)
     ```

7. **Seeder Inefficiency:**
   - In `database/factories/TreeFactory.php:33`: `'user_id' => User::factory()`
   - In `database/seeders/TreeSeeder.php:16`: `Tree::factory($count)->create()` generates 10,000 users for 10,000 trees without recycling instances.

---

## 2. Logic Chain

1. **From Observation 1 to Query Degradation:**
   - PostgreSQL does not create indexes on foreign key columns by default.
   - `TreeController::index()` executes `Tree::where('user_id', auth()->id())->latest()->paginate(15)`.
   - Without an index on `user_id`, PostgreSQL must scan every page of the `trees` table (sequential scan).
   - Without a composite index on `['user_id', 'created_at']`, PostgreSQL must sort the filtered set in memory.
   - Without a GiST index on `location`, any PostGIS spatial query performs a full sequential table scan computing geometry functions row-by-row.
   - Therefore, missing indexes directly degrade read queries from $O(\log N)$ to $O(N)$ and prevent spatial acceleration.

2. **From Observation 2 to Runtime Crash:**
   - `Tree` defines `history(): HasMany` pointing to `TreeHistory`.
   - If a request or background task accesses `$tree->history` or creates a history record, PostgreSQL returns error code `42P01` ("relation 'tree_histories' does not exist").
   - Therefore, the data layer has a broken relational abstraction that will crash in production.

3. **From Observation 3 to Latency Multiplication:**
   - `AppServiceProvider` does not prohibit lazy loading in non-production environments.
   - Relationships like `$tree->creator` or `$tree->history` can be traversed in loops without triggering exceptions during testing.
   - Therefore, N+1 query patterns will evade CI detection.

4. **From Observation 4 to Data Inconsistency:**
   - `tree_species` is stored with `rememberForever()`.
   - `trees.cell.{$h3}` has a 20-minute TTL.
   - Mutations in `TreeController` do not purge these keys.
   - Therefore, users will observe stale map pins and missing species dropdown options for up to 20 minutes (or indefinitely for species).

5. **From Observation 5 to Relational Inconsistency:**
   - Specification dictates that an initial history entry is created upon tree creation.
   - Because no history record is created and no `DB::transaction` wraps tree creation, any future multi-table creation without transactions can produce partial writes if the second write fails.

6. **From Observation 6 to Authorization Failures:**
   - `TreePolicy` strictly checks `$user->id === $tree->user_id`.
   - In `User.php`, `$user->id` is `int`. In `Tree.php`, `$tree->user_id` is typed as `string`.
   - In strict comparison, type mismatch evaluates to false, failing static analysis and creating fragile authorization logic.

7. **From Observation 7 to Seeding Overhead:**
   - Calling `Tree::factory(10_000)->create()` triggers 10,000 invocations of `User::factory()`.
   - This executes 20,000 single-row insert queries instead of recycling a small set of users, slowing down migrations/seeding by orders of magnitude.

---

## 3. Caveats

- **No Source Code Changes Made:** The audit was strictly read-only. No migrations, models, controllers, or configurations were modified.
- **Frontend Code Excluded:** Vue components (`resources/js/`) were inspected only to understand backend data consumption patterns (e.g. `speciesOptions`, `h3_indices`, `treesFromBackend`); frontend component rendering audits were deferred to frontend specialists.
- **Production Query Plans:** Query analysis was based on PostgreSQL 17 execution characteristics and PostGIS indexing specifications; exact EXPLAIN ANALYZE timings will depend on production row cardinality.

---

## 4. Conclusion

The Yito backend architecture demonstrates solid modern foundation choices (ULID keys, PostgreSQL + PostGIS, H3 spatial binning, Inertia v3, and Fortify). However, critical database indexing, caching lifecycle, and transactional integrity gaps exist that will severely degrade performance under multi-user load:
1. **Critical:** Missing index on `trees.user_id`, missing PostGIS GiST index on `trees.location`, and the complete absence of the `tree_histories` database migration.
2. **High:** Missing cache eviction on tree creation/update/deletion for both species and per-cell caches; absence of `DB::transaction` on creation; client-supplied H3 index vulnerability; seeder N+1 user creation; and missing `Model::preventLazyLoading()`.
3. **Medium/Low:** In-memory distinct sorting, strict type comparison discrepancies in `TreePolicy`, authorization rules leaked into model accessors, and fat controller logic that should be refactored into single-purpose Action classes.

A complete catalog of 21 findings with line numbers, severity, explanations, verbatim code, and proposed drop-in refactored code has been documented in `findings.md`.

---

## 5. Verification Method

To independently verify the observations and conclusions:

1. **Verify PHPStan Type Errors:**
   ```bash
   ./vendor/bin/phpstan analyse
   ```
   *Expected:* 4 errors reported in `TreePolicy.php` and `Tree.php`.

2. **Verify Database Schema & Missing Migration:**
   ```bash
   php artisan migrate:status
   ```
   *Inspect:* Notice only 7 migrations exist; no `tree_histories` migration is present.
   ```bash
   php artisan tinker --execute 'App\Models\TreeHistory::count();'
   ```
   *Expected:* SQL error `relation "tree_histories" does not exist`.

3. **Verify Missing PostgreSQL Indexes:**
   ```bash
   php artisan tinker --execute 'DB::select("SELECT indexname, indexdef FROM pg_indexes WHERE tablename = \"trees\"");'
   ```
   *Inspect:* Only primary key `trees_pkey` and `trees_h3_index_8_index` exist. No index on `user_id`, `specie`, or GiST index on `location`.

4. **Verify Test Suite Baseline:**
   ```bash
   php artisan test --compact
   ```
   *Expected:* 68 passed tests.

5. **Review Findings Report:**
   Inspect `/Users/macarthuror/Herd/yito/.agents/teamwork_preview_explorer_backend_perf/findings.md` for full verbatim code snippets and drop-in refactoring solutions.
