# Handoff Report: Backend Security & Validations Audit

**Agent:** `teamwork_preview_explorer_security`  
**Handoff Type:** Hard (Task complete)  
**Deliverable File:** `/Users/macarthuror/Herd/yito/.agents/teamwork_preview_explorer_security/findings.md`  

---

## 1. Observation

1. **Static Analysis Result (`./vendor/bin/phpstan analyse`):**
   ```
   {"tool":"phpstan","result":"failed","errors":4,"error_details":{
     "/Users/macarthuror/Herd/yito/app/Policies/TreePolicy.php":[
       {"line":39,"message":"Strict comparison using === between int and string will always evaluate to false.","identifier":"identical.alwaysFalse"},
       {"line":47,"message":"Result of && is always false.","identifier":"booleanAnd.alwaysFalse"},
       {"line":47,"message":"Strict comparison using === between int and string will always evaluate to false.","identifier":"identical.alwaysFalse"}
     ]
   }}
   ```
2. **Email Verification Implementation in `app/Models/User.php:5, 33`:**
   Line 5: `// use Illuminate\Contracts\Auth\MustVerifyEmail;`
   Line 33: `class User extends Authenticatable implements PasskeyUser`
   `MustVerifyEmail` is commented out, while `routes/web.php:9` and `routes/settings.php:15` protect routes with `Route::middleware(['auth', 'verified'])`.
3. **Rate Limiting on Fortify Routes (`php artisan route:list -v`):**
   `POST register` has only middleware: `['web', 'guest:web']`.
   `POST forgot-password` has only middleware: `['web', 'guest:web']`.
   `POST reset-password` has only middleware: `['web', 'guest:web']`.
   `app/Providers/FortifyServiceProvider.php:82-99` configures limiters only for `login`, `two-factor`, and `passkeys`.
4. **Missing Policy Calls in `app/Http/Controllers/TreeController.php`:**
   - `index()` (lines 20-29): No `$this->authorize('viewAny', Tree::class)` call.
   - `create()` (lines 34-44): No `$this->authorize('create', Tree::class)` call.
   - `store()` (lines 49-64): No `$this->authorize('create', Tree::class)` call.
   - `show()` (lines 69-74): No `$this->authorize('view', $tree)` call.
5. **Session Invalidation on Password Change in `app/Http/Controllers/Settings/SecurityController.php:56-65`:**
   Line 59: `$request->user()->update(['password' => $request->password]);`
   Does not call `Auth::logoutOtherDevices()` or regenerate the session ID.
6. **Welcome Query and Cache in `app/Http/Controllers/MapController.php:30-48, 71-96`:**
   Line 31: `$cells = $request->input('h3_indices', []);`
   Processes raw query/body input without FormRequest or `$request->validate()`.
   Line 93: `Cache::putMany($toStore, now()->addMinutes(self::CELL_CACHE_TTL_MINUTES));` caches 30 entries per request even when cells yield empty results.
7. **Spatial Coordinate & H3 Validation in `app/Http/Requests/StoreTreeRequest.php:26-36`:**
   Line 34: `'h3_index_8' => ['required', 'string', 'max:20']`.
   No verification that `h3_index_8` corresponds to `latitude` and `longitude`.
8. **Incomplete Coordinates Handling in `app/Http/Requests/UpdateTreeRequest.php:32-34` and `app/Http/Controllers/TreeController.php:103-108`:**
   `latitude` and `longitude` are `'sometimes'` without `'required_with'`.
   Line 107: `$updateData['h3_index_8'] = $validated['h3_index_8'] ?? $tree->h3_index_8;` falls back to old cell if coordinates change without `h3_index_8`.
9. **Missing Cache Invalidation on Mutations in `app/Http/Controllers/TreeController.php`:**
   `store()`, `update()`, and `destroy()` do not call `Cache::forget()`.
10. **Test Suite Status (`php artisan test --compact`):**
    All 68 Pest tests pass (`tests: 68, passed: 68, assertions: 327`).

---

## 2. Logic Chain

1. **From Observation 1 to SEC-01:**
   - Observation: In `TreePolicy.php:39, 47`, `$user->id === $tree->user_id` compares `User::$id` (int) with `Tree::$user_id` (string in PHPDoc and uncast in `Tree::casts()`).
   - Reasoning: In strict PHP typing or environments where PostgreSQL PDO returns 64-bit bigint columns as strings, `int === string` always evaluates to `false`.
   - Conclusion: Legitimate creators will be denied permission to update or delete their trees (403 Forbidden).
2. **From Observation 2 to SEC-02:**
   - Observation: `User` does not implement `MustVerifyEmail`. `routes/web.php` and `routes/settings.php` guard routes with `verified` middleware.
   - Reasoning: Laravel's `EnsureEmailIsVerified` middleware checks `if (! $request->user() || ($request->user() instanceof MustVerifyEmail && ! $request->user()->hasVerifiedEmail()))`. Because `User` does not implement `MustVerifyEmail`, `instanceof` returns `false`.
   - Conclusion: Any user with `email_verified_at = null` bypasses email verification and accesses protected routes.
3. **From Observation 3 to SEC-03:**
   - Observation: `POST /register` and `POST /forgot-password` routes have no rate limiting middleware in route list or FortifyServiceProvider.
   - Reasoning: Bcrypt hashing has computational cost 12. Unthrottled requests allow an attacker to send automated bursts that trigger high CPU utilization (Denial of Service) and mass account creation. For password resets, unbounded requests exhaust email sending quotas, trigger financial charges, and spam victim inboxes.
   - Conclusion: Critical authentication routes are vulnerable to abuse and denial of service.
4. **From Observation 4 to SEC-04:**
   - Observation: `TreeController` methods `index`, `create`, `store`, and `show` do not invoke policy checks or use `authorizeResource()`.
   - Reasoning: If `TreePolicy` adds logic for private/restricted trees or restricts creation for flagged/suspended users, omitting controller authorization checks bypasses policy enforcement.
   - Conclusion: Resource operations lack defense-in-depth policy enforcement.
5. **From Observation 5 to SEC-05:**
   - Observation: `SecurityController::update` updates the password field without calling `Auth::logoutOtherDevices()`.
   - Reasoning: Stored session records in the `sessions` table remain valid. An attacker holding a session cookie on another device remains authenticated.
   - Conclusion: Password updates fail to revoke unauthorized sessions.
6. **From Observations 6, 7, 8, 9 to SEC-06, VAL-01, VAL-02, SEC-09:**
   - Observation: `StoreTreeRequest` allows client-supplied `h3_index_8` without verifying coordinate correspondence. `UpdateTreeRequest` allows lone coordinates and retains old cells. `MapController` caches by cell without validation, and `TreeController` never invalidates cache.
   - Reasoning: Decoupling coordinates from H3 indices breaks spatial indexing in PostGIS/H3. Public users see phantom trees or miss new trees due to stale/poisoned cache.
   - Conclusion: Spatial integrity and cache management are vulnerable to desynchronization and cache exhaustion.

---

## 3. Caveats

- **No caveats.** The entire backend codebase (models, controllers, form requests, policies, providers, routes, configurations, and database migrations) was inspected directly.
- The PostgreSQL testing database was verified live via `php artisan test --compact` (68/68 passing).
- Static analysis was executed with `./vendor/bin/phpstan analyse` to confirm type errors.

---

## 4. Conclusion

The Yito backend has a solid architectural foundation (PostGIS, H3, Fortify, Inertia), but contains 9 security vulnerabilities and 6 validation flaws.
The highest priority fixes are:
1. Fixing the `TreePolicy` type mismatch (`user_id` integer cast and policy comparison).
2. Implementing `MustVerifyEmail` on `User` to enforce route verification.
3. Adding rate limiting to `register`, `forgot-password`, and `reset-password` endpoints.
4. Validating and recalculating `h3_index_8` authoritatively on the backend from `(latitude, longitude)`.
5. Invalidating other sessions on password update via `Auth::logoutOtherDevices()`.

All 15 findings, along with exact file paths, line numbers, severity levels, detailed failure scenarios, verbatim current code snippets, and complete drop-in refactored code snippets, are fully documented in:
`/Users/macarthuror/Herd/yito/.agents/teamwork_preview_explorer_security/findings.md`.

---

## 5. Verification Method

To independently verify all observations and conclusions:

1. **Verify Static Type Error in `TreePolicy`:**
   ```bash
   ./vendor/bin/phpstan analyse
   ```
   *Expected:* Errors on lines 39 and 47 of `app/Policies/TreePolicy.php` regarding strict `===` comparison between int and string.

2. **Verify Route Middleware on Registration & Forgot Password:**
   ```bash
   php artisan route:list -v --path=register
   php artisan route:list -v --path=forgot-password
   ```
   *Expected:* Absence of `throttle` middleware in the route pipeline.

3. **Verify Email Verification Bypass:**
   Inspect `app/Models/User.php:5, 33` and verify `MustVerifyEmail` is not implemented. Run:
   ```bash
   php artisan tinker --execute 'echo (new App\Models\User()) instanceof Illuminate\Contracts\Auth\MustVerifyEmail ? "Implemented" : "NOT Implemented";'
   ```
   *Expected:* Outputs `NOT Implemented`.

4. **Verify Pest Test Suite:**
   ```bash
   php artisan test --compact
   ```
   *Expected:* 68 passed tests.
