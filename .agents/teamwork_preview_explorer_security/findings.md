# Backend Security & Validations Audit Report

**Target Project:** Yito (Laravel 13 / PostgreSQL + PostGIS / Inertia.js v3)  
**Auditor:** Teamwork Security & Validations Explorer (`teamwork_preview_explorer_security`)  
**Audit Scope:** Full backend audit covering Authentication, Authorization, Session Security, Injection, CSRF/CORS, Information Disclosure, Mass Assignment, Cache DoS, and Request Validations.  
**Mode:** READ-ONLY static & execution analysis  

---

## Executive Summary

An exhaustive security and validation audit was conducted across the Laravel backend of the Yito platform. The backend utilizes modern Laravel 13 patterns, Fortify authentication, PostGIS spatial geometries (Magellan), and H3 resolution-8 spatial indexing.

While core areas such as SQL injection prevention (leveraging Eloquent and PDO parameterization) and CSRF protection are well maintained, several high-impact security vulnerabilities and validation weaknesses were identified:
1. **Broken Authorization via Type Mismatch:** In `TreePolicy`, strict `===` comparison between integer `$user->id` and string `$tree->user_id` causes update and delete authorization checks to always evaluate to `false` in strict typing/PostgreSQL PDO environments, locking out legitimate tree owners.
2. **Email Verification Route Protection Bypass:** `User` model omits implementation of `MustVerifyEmail` (commented out), completely bypassing the `verified` middleware across all protected routes (`dashboard`, `trees`, `settings`).
3. **Unthrottled Registration and Password Reset Endpoints:** `POST /register`, `POST /forgot-password`, and `POST /reset-password` completely lack rate limiting, allowing unbounded account creation (CPU exhaustion via Bcrypt) and email bombardment / quota exhaustion.
4. **Spatial Integrity and Desynchronization Vulnerability:** `StoreTreeRequest` accepts `h3_index_8` from the client without validating that it matches the provided coordinates, allowing spatial index desynchronization where trees become invisible or mislocated on map queries.
5. **Silent Coordinate Drop and Broken Fallback in Tree Update:** `UpdateTreeRequest` allows isolated `latitude` or `longitude` submissions which are silently dropped by `TreeController::update()`, or when coordinates change without `h3_index_8`, the old cell is retained, permanently corrupting spatial queries.

---

## Security

### SEC-01: Strict Type Mismatch in Policy Comparison Causes Authorization Failure for Resource Owners
- **File Path & Line(s):** `app/Policies/TreePolicy.php:37-48` and `app/Models/Tree.php:19-20, 44-52`
- **Severity:** High
- **Vulnerability & Exploit Scenario:**
  In `TreePolicy.php`, the `update` and `delete` authorization methods strictly compare the authenticated user's ID with the tree's creator ID:
  ```php
  return $user->id === $tree->user_id;
  ```
  `User::$id` is typed as integer `int` (mapped to `users.id` auto-increment `bigint`). In `Tree.php`, the PHPDoc property declares `* @property string $user_id` (line 20), and `user_id` is omitted from `Tree::casts()`. On PostgreSQL with PDO, 64-bit bigints can be returned as strings to prevent integer overflow. Static analysis with Larastan/PHPStan explicitly flags:
  `Strict comparison using === between int and string will always evaluate to false.`
  As a result, legitimate tree creators are denied authorization (`403 This action is unauthorized`) when attempting to edit or delete their trees. If an engineer attempts to "fix" this using loose comparison `==` without explicit integer casting, type coercion edge cases could be introduced.
- **Current Code Snippet (`app/Policies/TreePolicy.php:35-49`):**
  ```php
  35:     /**
  36:      * Determine whether the user can update the model.
  37:      */
  38:     public function update(User $user, Tree $tree): bool
  39:     {
  40:         return $user->id === $tree->user_id;
  41:     }
  42: 
  43:     /**
  44:      * Determine whether the user can delete the model.
  45:      */
  46:     public function delete(User $user, Tree $tree): bool
  47:     {
  48:         return $user->id === $tree->user_id && $tree->deletable;
  49:     }
  ```
  and `app/Models/Tree.php:44-52`:
  ```php
  44:     protected function casts(): array
  45:     {
  46:         return [
  47:             'location' => Point::class,
  48:             'trunk_width' => 'integer',
  49:             'height' => 'float',
  50:             'status' => TreeStatus::class,
  51:         ];
  52:     }
  ```
- **Proposed Refactored Code Snippet:**
  In `app/Models/Tree.php`:
  ```php
  /**
   * @property string $id
   * @property int $user_id
   * ...
   */
  protected function casts(): array
  {
      return [
          'user_id' => 'integer',
          'location' => Point::class,
          'trunk_width' => 'integer',
          'height' => 'float',
          'status' => TreeStatus::class,
      ];
  }
  ```
  In `app/Policies/TreePolicy.php`:
  ```php
  /**
   * Determine whether the user can update the model.
   */
  public function update(User $user, Tree $tree): bool
  {
      return (int) $user->id === (int) $tree->user_id;
  }

  /**
   * Determine whether the user can delete the model.
   */
  public function delete(User $user, Tree $tree): bool
  {
      return (int) $user->id === (int) $tree->user_id && $tree->deletable;
  }
  ```

---

### SEC-02: Bypass of `verified` Route Protection Due to Missing `MustVerifyEmail` on `User` Model
- **File Path & Line(s):** `app/Models/User.php:5, 33` (affecting `routes/web.php:9` and `routes/settings.php:15`)
- **Severity:** High
- **Vulnerability & Exploit Scenario:**
  Both `routes/web.php` and `routes/settings.php` guard sensitive routes with the `verified` middleware:
  ```php
  Route::middleware(['auth', 'verified'])->group(...)
  ```
  In `config/fortify.php`, `Features::emailVerification()` is enabled. However, in `app/Models/User.php`, the `MustVerifyEmail` contract is commented out on line 5 and omitted from the class definition on line 33:
  ```php
  // use Illuminate\Contracts\Auth\MustVerifyEmail;
  ...
  class User extends Authenticatable implements PasskeyUser
  ```
  Laravel's `EnsureEmailIsVerified` middleware implements the following logic:
  ```php
  if (! $request->user() || ($request->user() instanceof MustVerifyEmail && ! $request->user()->hasVerifiedEmail()))
  ```
  Because `User` does not implement `MustVerifyEmail`, `($request->user() instanceof MustVerifyEmail)` evaluates to `false` for every single authenticated user. Any unverified user with `email_verified_at = null` (such as a bot registered with a fake, non-existent, or stolen email) completely bypasses the `verified` middleware. They gain unrestricted access to `/dashboard`, `/trees`, and `/settings/profile` destruction. Furthermore, `ProfileController@edit` line 23 passes `'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail`, which is hard-coded to `false`, preventing the frontend from informing users that verification is required.
- **Current Code Snippet (`app/Models/User.php:5, 31-34`):**
  ```php
  5: // use Illuminate\Contracts\Auth\MustVerifyEmail;
  ...
  31: #[Fillable(['name', 'email', 'password'])]
  32: #[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
  33: class User extends Authenticatable implements PasskeyUser
  34: {
  ```
- **Proposed Refactored Code Snippet:**
  In `app/Models/User.php`:
  ```php
  namespace App\Models;

  use Illuminate\Contracts\Auth\MustVerifyEmail;
  use Database\Factories\UserFactory;
  use Illuminate\Database\Eloquent\Attributes\Fillable;
  use Illuminate\Database\Eloquent\Attributes\Hidden;
  use Illuminate\Database\Eloquent\Factories\HasFactory;
  use Illuminate\Database\Eloquent\Relations\HasMany;
  use Illuminate\Foundation\Auth\User as Authenticatable;
  use Illuminate\Notifications\Notifiable;
  use Laravel\Fortify\Contracts\PasskeyUser;
  use Laravel\Fortify\PasskeyAuthenticatable;
  use Laravel\Fortify\TwoFactorAuthenticatable;

  #[Fillable(['name', 'email', 'password'])]
  #[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
  class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
  {
      /** @use HasFactory<UserFactory> */
      use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;
  ```

---

### SEC-03: Unthrottled Registration and Password Reset Endpoints Enable Account Spam and CPU/Service Exhaustion
- **File Path & Line(s):** `app/Providers/FortifyServiceProvider.php:82-99` (and route configuration in Fortify)
- **Severity:** High
- **Vulnerability & Exploit Scenario:**
  In `FortifyServiceProvider`, rate limiters are explicitly configured for `login` (5/min per username+IP), `two-factor` (5/min per session), and `passkeys` (10/min per credential+IP).
  However, no rate limiters are applied to:
  1. `POST /register`: Routes through `RegisteredUserController@store` with only `['web', 'guest:web']`. An unauthenticated attacker or automated botnet can submit thousands of registration requests per minute. Each registration invokes `Hash::make()` (Bcrypt cost 12), consuming massive server CPU cycles and bloating the `users` table, leading to server unresponsiveness (Denial of Service).
  2. `POST /forgot-password`: Routes through `PasswordResetLinkController@store` with only `['web', 'guest:web']`. An attacker can submit requests in an infinite loop for any victim's email address or arbitrary addresses, causing mail queue backlogs, exhausting third-party email provider quotas (e.g. SES, Mailgun, Postmark), incurring direct financial costs, and destroying sender domain reputation.
  3. `POST /reset-password`: Routes through `NewPasswordController@store` with only `['web', 'guest:web']`, leaving password reset token submissions unthrottled against brute-force attacks.
- **Current Code Snippet (`app/Providers/FortifyServiceProvider.php:82-99`):**
  ```php
  82:     private function configureRateLimiting(): void
  83:     {
  84:         RateLimiter::for('two-factor', function (Request $request) {
  85:             return Limit::perMinute(5)->by($request->session()->get('login.id'));
  86:         });
  87: 
  88:         RateLimiter::for('login', function (Request $request) {
  89:             $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());
  90: 
  91:             return Limit::perMinute(5)->by($throttleKey);
  92:         });
  93: 
  94:         RateLimiter::for('passkeys', function (Request $request) {
  95:             return Limit::perMinute(10)->by(
  96:                 ($request->input('credential.id') ?: $request->session()->getId()).'|'.$request->ip(),
  97:             );
  98:         });
  99:     }
  ```
- **Proposed Refactored Code Snippet:**
  In `app/Providers/FortifyServiceProvider.php`:
  ```php
  private function configureRateLimiting(): void
  {
      RateLimiter::for('two-factor', function (Request $request) {
          return Limit::perMinute(5)->by($request->session()->get('login.id'));
      });

      RateLimiter::for('login', function (Request $request) {
          $throttleKey = Str::transliterate(Str::lower((string) $request->input(Fortify::username())).'|'.$request->ip());

          return Limit::perMinute(5)->by($throttleKey);
      });

      RateLimiter::for('passkeys', function (Request $request) {
          return Limit::perMinute(10)->by(
              ($request->input('credential.id') ?: $request->session()->getId()).'|'.$request->ip(),
          );
      });

      RateLimiter::for('register', function (Request $request) {
          return Limit::perMinute(3)->by($request->ip());
      });

      RateLimiter::for('forgot-password', function (Request $request) {
          $email = Str::transliterate(Str::lower((string) $request->input('email')));

          return [
              Limit::perMinute(3)->by($request->ip()),
              Limit::perMinute(3)->by($email),
          ];
      });

      RateLimiter::for('reset-password', function (Request $request) {
          return Limit::perMinute(5)->by($request->ip());
      });
  }
  ```
  In `bootstrap/app.php` or route middleware configuration, apply `'throttle:register'` to `register.store` and `'throttle:forgot-password'` to `password.email`.

---

### SEC-04: Missing Policy Authorization Checks in `TreeController` Resource Methods
- **File Path & Line(s):** `app/Http/Controllers/TreeController.php:20-29, 34-44, 49-64, 69-74`
- **Severity:** Medium
- **Vulnerability & Exploit Scenario:**
  `TreePolicy` defines authorization rules for `viewAny`, `view`, `create`, `update`, and `delete`.
  In `TreeController`:
  - `edit()` calls `$this->authorize('update', $tree);` (line 81).
  - `update()` calls `$this->authorize('update', $tree);` (line 99).
  - `destroy()` calls `$this->authorize('delete', $tree);` (line 120).
  However, `index()`, `create()`, `store()`, and `show()` NEVER call `$this->authorize()`, nor does the controller invoke `$this->authorizeResource(Tree::class, 'tree')`.
  Specifically:
  - `show(Tree $tree)` directly loads and renders any tree by ULID without calling `$this->authorize('view', $tree)`. If future policy requirements introduce non-public trees, draft records, or region-restricted trees, this IDOR check is bypassed.
  - `create()` and `store(StoreTreeRequest $request)` do not verify `$this->authorize('create', Tree::class)`. If user role restrictions, account suspension states, or daily tree creation quotas are added to `TreePolicy::create()`, unprivileged users can bypass them.
- **Current Code Snippet (`app/Http/Controllers/TreeController.php:49-74`):**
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
  ...
  69:     public function show(Tree $tree): Response
  70:     {
  71:         return Inertia::render('trees/Show', [
  72:             'tree' => new TreeResource($tree),
  73:         ]);
  74:     }
  ```
- **Proposed Refactored Code Snippet:**
  In `app/Http/Controllers/TreeController.php`:
  ```php
  public function __construct()
  {
      $this->authorizeResource(Tree::class, 'tree');
  }

  public function index(): Response
  {
      $trees = Tree::where('user_id', auth()->id())
          ->latest()
          ->paginate(15);

      return Inertia::render('trees/Index', [
          'trees' => TreeResource::collection($trees)->response()->getData(true),
      ]);
  }

  public function store(StoreTreeRequest $request): RedirectResponse
  {
      $validated = $request->validated();

      $tree = $request->user()->trees()->create([
          'specie' => $validated['specie'] ?? null,
          'trunk_width' => $validated['trunk_width'],
          'height' => $validated['height'] ?? null,
          'status' => $validated['status'],
          'location' => Point::makeGeodetic($validated['latitude'], $validated['longitude']),
          'h3_index_8' => $validated['h3_index_8'],
      ]);

      return redirect()->route('trees.show', $tree);
  }

  public function show(Tree $tree): Response
  {
      return Inertia::render('trees/Show', [
          'tree' => new TreeResource($tree),
      ]);
  }
  ```

---

### SEC-05: Password Update Fails to Invalidate Concurrent Sessions Across Other Devices
- **File Path & Line(s):** `app/Http/Controllers/Settings/SecurityController.php:54-66`
- **Severity:** Medium
- **Vulnerability & Exploit Scenario:**
  In `SecurityController::update`, when a user updates their password:
  ```php
  $request->user()->update([
      'password' => $request->password,
  ]);
  ```
  The password is updated in the database, but active sessions on other devices or browsers are NOT invalidated.
  If a user updates their password in response to account compromise, credential stuffing, or leaving a session open on a public/shared workstation, the attacker's active session cookie continues to be fully authenticated and authorized.
  In accordance with security best practices and OWASP session management recommendations, changing credentials must terminate all other active user sessions via `Auth::logoutOtherDevices()`.
- **Current Code Snippet (`app/Http/Controllers/Settings/SecurityController.php:54-66`):**
  ```php
  54:     /**
  55:      * Update the user's password.
  56:      */
  57:     public function update(PasswordUpdateRequest $request): RedirectResponse
  58:     {
  59:         $request->user()->update([
  60:             'password' => $request->password,
  61:         ]);
  62: 
  63:         Inertia::flash('toast', ['type' => 'success', 'message' => __('Password updated.')]);
  64: 
  65:         return back();
  66:     }
  ```
- **Proposed Refactored Code Snippet:**
  In `app/Http/Controllers/Settings/SecurityController.php`:
  ```php
  use Illuminate\Support\Facades\Auth;

  /**
   * Update the user's password.
   */
  public function update(PasswordUpdateRequest $request): RedirectResponse
  {
      $user = $request->user();

      $user->update([
          'password' => $request->validated('password'),
      ]);

      Auth::logoutOtherDevices($request->validated('password'));
      $request->session()->regenerate();

      Inertia::flash('toast', ['type' => 'success', 'message' => __('Password updated.')]);

      return back();
  }
  ```

---

### SEC-06: Cache Exhaustion and Denial of Service via Unrestricted H3 Index Lookups on Welcome Route
- **File Path & Line(s):** `app/Http/Controllers/MapController.php:30-48, 71-96`
- **Severity:** Medium
- **Vulnerability & Exploit Scenario:**
  `GET /` is a public endpoint accessible without authentication and without rate limiting.
  The `treesFromBackend` Inertia optional closure processes `h3_indices`:
  ```php
  $cells = $request->input('h3_indices', []);
  ...
  $cells = array_slice($cells, 0, 30);
  return $this->cachedTreesForCells($cells, $request);
  ```
  In `cachedTreesForCells()`, cache keys are mapped as `"trees.cell.{$c}"`.
  Because `h3_indices` strings are not validated against valid H3 formats or length limits, an attacker can generate millions of requests containing 30 randomized non-existent cell IDs per request.
  Each request will:
  1. Trigger 30 cache misses.
  2. Execute a database query on PostgreSQL: `Tree::withinH3Cells($missCells)`.
  3. Execute `Cache::putMany($toStore, now()->addMinutes(20))`, storing 30 empty array results under unique cache keys for 20 minutes.
  This rapidly exhausts Redis memory (or bloats the `cache` table), evicts legitimate cache entries, and saturates PostgreSQL with spatial lookup queries.
- **Current Code Snippet (`app/Http/Controllers/MapController.php:30-47`):**
  ```php
  30:             'treesFromBackend' => Inertia::optional(function () use ($request): array {
  31:                 $cells = $request->input('h3_indices', []);
  32: 
  33:                 if (empty($cells)) {
  34:                     return [];
  35:                 }
  36: 
  37:                 $cells = array_values(
  38:                     array_filter($cells, static fn (mixed $cell): bool => is_string($cell) && $cell !== '')
  39:                 );
  40:                 $cells = array_slice($cells, 0, 30);
  41: 
  42:                 if (empty($cells)) {
  43:                     return [];
  44:                 }
  45: 
  46:                 return $this->cachedTreesForCells($cells, $request);
  47:             }),
  ```
- **Proposed Refactored Code Snippet:**
  In `app/Http/Controllers/MapController.php`:
  ```php
  'treesFromBackend' => Inertia::optional(function () use ($request): array {
      $validated = $request->validate([
          'h3_indices' => ['nullable', 'array', 'max:30'],
          'h3_indices.*' => ['string', 'regex:/^[0-9a-fA-F]{15}$/'],
      ]);

      $cells = $validated['h3_indices'] ?? [];

      if (empty($cells)) {
          return [];
      }

      return $this->cachedTreesForCells($cells, $request);
  }),
  ```
  Additionally, apply a rate limiter to `Route::get('/', [MapController::class, 'welcome'])->middleware('throttle:60,1')->name('home');` in `routes/web.php`.

---

### SEC-07: Mass Assignment Risk: Ownership Foreign Key `user_id` is Fillable on `Tree` Model
- **File Path & Line(s):** `app/Models/Tree.php:33` (and `app/Http/Controllers/TreeController.php:103-110`)
- **Severity:** Low
- **Vulnerability & Exploit Scenario:**
  In `app/Models/Tree.php`:
  `#[Fillable(['user_id', 'specie', 'trunk_width', 'height', 'status', 'location', 'h3_index_8'])]`
  The `user_id` foreign key is declared in `$fillable`.
  In `TreeController::update`:
  `$tree->update($updateData);`
  While `UpdateTreeRequest` currently omits `user_id`, marking ownership attributes as mass-assignable violates the principle of least privilege. If another controller method, webhook, API resource, or future request refactor passes raw user input to `Tree::create()` or `Tree::update()`, an authenticated user could reassign tree ownership to any arbitrary user ID (Privilege Escalation / IDOR).
- **Current Code Snippet (`app/Models/Tree.php:33`):**
  ```php
  33: #[Fillable(['user_id', 'specie', 'trunk_width', 'height', 'status', 'location', 'h3_index_8'])]
  34: class Tree extends Model
  ```
- **Proposed Refactored Code Snippet:**
  In `app/Models/Tree.php`:
  ```php
  #[Fillable(['specie', 'trunk_width', 'height', 'status', 'location', 'h3_index_8'])]
  class Tree extends Model
  ```
  In `app/Http/Controllers/TreeController.php`:
  Always associate via Eloquent relationship on creation:
  ```php
  $tree = $request->user()->trees()->create([
      'specie' => $validated['specie'] ?? null,
      'trunk_width' => $validated['trunk_width'],
      'height' => $validated['height'] ?? null,
      'status' => $validated['status'],
      'location' => Point::makeGeodetic($validated['latitude'], $validated['longitude']),
      'h3_index_8' => $validated['h3_index_8'],
  ]);
  ```

---

### SEC-08: Unvalidated Client Cookie Shared with Blade Views and Embedded in Inline Script
- **File Path & Line(s):** `app/Http/Middleware/HandleAppearance.php:17-22` and `resources/views/app.blade.php:8-20`
- **Severity:** Low
- **Vulnerability & Exploit Scenario:**
  In `bootstrap/app.php`:
  `$middleware->encryptCookies(except: ['appearance', 'sidebar_state']);`
  The `appearance` cookie is explicitly excluded from cookie encryption.
  In `HandleAppearance.php`:
  `View::share('appearance', $request->cookie('appearance') ?? 'system');`
  In `app.blade.php`:
  ```html
  <script>
      (function() {
          const appearance = '{{ $appearance ?? "system" }}';
  ```
  Because the cookie is unencrypted and client-controlled, any arbitrary string can be supplied in the `appearance` cookie header. While Blade's `{{ }}` applies `htmlspecialchars()`, reflecting unvalidated client cookie data directly into raw `<script>` blocks is insecure by design and risks injection if developers ever switch to `{!! !!}` or if browsers parse script boundaries unexpectedly.
- **Current Code Snippet (`app/Http/Middleware/HandleAppearance.php:17-22`):**
  ```php
  17:     public function handle(Request $request, Closure $next): Response
  18:     {
  19:         View::share('appearance', $request->cookie('appearance') ?? 'system');
  20: 
  21:         return $next($request);
  22:     }
  ```
- **Proposed Refactored Code Snippet:**
  In `app/Http/Middleware/HandleAppearance.php`:
  ```php
  public function handle(Request $request, Closure $next): Response
  {
      $rawAppearance = $request->cookie('appearance');
      $appearance = in_array($rawAppearance, ['light', 'dark', 'system'], true)
          ? $rawAppearance
          : 'system';

      View::share('appearance', $appearance);

      return $next($request);
  }
  ```

---

### SEC-09: Missing Cache Invalidation on Tree Mutation Operations
- **File Path & Line(s):** `app/Http/Controllers/TreeController.php:53-64, 110-113, 118-125`
- **Severity:** Low
- **Vulnerability & Exploit Scenario:**
  `MapController` caches tree query results per H3 cell for 20 minutes (`trees.cell.{$cellId}`) and caches `tree_species` indefinitely (`Cache::rememberForever('tree_species', ...)`).
  When a tree is created (`store`), modified (`update`), or deleted (`destroy`) in `TreeController`:
  There is zero cache invalidation.
  Failure mode:
  - If a user deletes a tree, it continues to appear on the public map to all users for up to 20 minutes.
  - If a user changes a tree's status (e.g. marking it as `cut_down` or `dead`), the old status is shown for 20 minutes.
  - When a tree is created with a new species, `tree_species` never refreshes until an administrator manually clears the cache.
- **Current Code Snippet (`app/Http/Controllers/TreeController.php:118-125`):**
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
  In `app/Http/Controllers/TreeController.php`:
  ```php
  public function store(StoreTreeRequest $request): RedirectResponse
  {
      $validated = $request->validated();

      $tree = $request->user()->trees()->create([
          'specie' => $validated['specie'] ?? null,
          'trunk_width' => $validated['trunk_width'],
          'height' => $validated['height'] ?? null,
          'status' => $validated['status'],
          'location' => Point::makeGeodetic($validated['latitude'], $validated['longitude']),
          'h3_index_8' => $validated['h3_index_8'],
      ]);

      Cache::forget("trees.cell.{$tree->h3_index_8}");
      Cache::forget('tree_species');

      return redirect()->route('trees.show', $tree);
  }

  public function update(UpdateTreeRequest $request, Tree $tree): RedirectResponse
  {
      $this->authorize('update', $tree);

      $oldCell = $tree->h3_index_8;
      $validated = $request->validated();
      $updateData = collect($validated)->except(['latitude', 'longitude', 'h3_index_8'])->toArray();

      if (isset($validated['latitude'], $validated['longitude'])) {
          $updateData['location'] = Point::makeGeodetic($validated['latitude'], $validated['longitude']);
          $updateData['h3_index_8'] = $validated['h3_index_8'];
      }

      $tree->update($updateData);

      Cache::forget("trees.cell.{$oldCell}");
      if (isset($updateData['h3_index_8']) && $updateData['h3_index_8'] !== $oldCell) {
          Cache::forget("trees.cell.{$updateData['h3_index_8']}");
      }
      Cache::forget('tree_species');

      return redirect()->route('trees.show', $tree);
  }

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

## Validations

### VAL-01: Spatial & H3 Index Desynchronization Vulnerability in `StoreTreeRequest` and `TreeController::store`
- **File Path & Line(s):** `app/Http/Requests/StoreTreeRequest.php:26-36` and `app/Http/Controllers/TreeController.php:53-61`
- **Severity:** High
- **Vulnerability & Failure Scenario:**
  In `StoreTreeRequest.php`:
  ```php
  'latitude' => ['required', 'numeric', 'between:-90,90'],
  'longitude' => ['required', 'numeric', 'between:-180,180'],
  'h3_index_8' => ['required', 'string', 'max:20'],
  ```
  `h3_index_8` is accepted directly from the client without verifying:
  1. The string matches the Uber H3 format (Resolution 8 is a 15-character hexadecimal string, e.g. `/^[0-9a-fA-F]{15}$/`).
  2. The `h3_index_8` corresponds mathematically to the submitted `(latitude, longitude)`.
  In `TreeController::store`, both `location` and `h3_index_8` are saved directly to the database.
  Failure mode / exploit:
  A client can submit coordinates in Mexico City (`19.4326, -99.1332`) while providing a fake H3 index or an H3 cell located in another country. Because `MapController` loads trees strictly through `Tree::withinH3Cells()`, spatial queries will query cells according to the map viewport and will never find the tree, or conversely, the tree will appear when viewing a completely wrong continent. Spatial integrity is completely broken.
- **Current Code Snippet (`app/Http/Requests/StoreTreeRequest.php:25-36`):**
  ```php
  25:     public function rules(): array
  26:     {
  27:         return [
  28:             'specie' => ['nullable', 'string', 'max:255'],
  29:             'trunk_width' => ['required', 'integer', 'min:1'],
  30:             'height' => ['nullable', 'numeric', 'min:0'],
  31:             'status' => ['required', new Enum(TreeStatus::class)],
  32:             'latitude' => ['required', 'numeric', 'between:-90,90'],
  33:             'longitude' => ['required', 'numeric', 'between:-180,180'],
  34:             'h3_index_8' => ['required', 'string', 'max:20'],
  35:         ];
  36:     }
  ```
- **Proposed Refactored Code Snippet:**
  Compute `h3_index_8` authoritatively on the backend using the H3 library rather than trusting client input, or validate the cell against the coordinates.
  In `app/Http/Requests/StoreTreeRequest.php`:
  ```php
  namespace App\Http\Requests;

  use App\Enums\TreeStatus;
  use Foysal50x\H3\H3;
  use Illuminate\Contracts\Validation\ValidationRule;
  use Illuminate\Foundation\Http\FormRequest;
  use Illuminate\Validation\Rules\Enum;

  class StoreTreeRequest extends FormRequest
  {
      public function authorize(): bool
      {
          return $this->user() !== null;
      }

      /**
       * @return array<string, ValidationRule|array<mixed>|string>
       */
      public function rules(): array
      {
          return [
              'specie' => ['nullable', 'string', 'max:255'],
              'trunk_width' => ['required', 'integer', 'min:1', 'max:2000'],
              'height' => ['nullable', 'numeric', 'min:0', 'max:150'],
              'status' => ['required', new Enum(TreeStatus::class)],
              'latitude' => ['required', 'numeric', 'between:-90,90'],
              'longitude' => ['required', 'numeric', 'between:-180,180'],
              'h3_index_8' => [
                  'required',
                  'string',
                  'regex:/^[0-9a-fA-F]{15}$/',
                  function (string $attribute, mixed $value, \Closure $fail): void {
                      if (! is_numeric($this->latitude) || ! is_numeric($this->longitude)) {
                          return;
                      }
                      $h3 = H3::getInstance();
                      $cell = $h3->latLngToCell((float) $this->latitude, (float) $this->longitude, 8);
                      $computed = $h3->h3ToString($cell);
                      if (strtolower((string) $value) !== strtolower($computed)) {
                          $fail(__('The provided H3 index does not match the coordinates.'));
                      }
                  },
              ],
          ];
      }
  }
  ```

---

### VAL-02: Silent Update Drop and Spatial Index Corruption in `UpdateTreeRequest` and `TreeController::update`
- **File Path & Line(s):** `app/Http/Requests/UpdateTreeRequest.php:25-36` and `app/Http/Controllers/TreeController.php:103-108`
- **Severity:** Medium
- **Vulnerability & Failure Scenario:**
  In `UpdateTreeRequest.php`:
  `'latitude' => ['sometimes', 'numeric', 'between:-90,90']`
  `'longitude' => ['sometimes', 'numeric', 'between:-180,180']`
  `'h3_index_8' => ['sometimes', 'string', 'max:20']`
  In `TreeController::update`:
  ```php
  if (isset($validated['latitude']) && isset($validated['longitude'])) {
      $updateData['location'] = Point::makeGeodetic($validated['latitude'], $validated['longitude']);
      $updateData['h3_index_8'] = $validated['h3_index_8'] ?? $tree->h3_index_8;
  }
  ```
  Failure modes:
  1. If a client submits `latitude` without `longitude` (or vice versa), validation succeeds, but `isset($validated['latitude']) && isset($validated['longitude'])` evaluates to `false`. The latitude update is silently dropped with no validation feedback.
  2. If a client submits new coordinates (`latitude` and `longitude`) but omits `h3_index_8`, `$validated['h3_index_8'] ?? $tree->h3_index_8` keeps the old H3 cell ID. The tree moves to the new geographic point in PostGIS, but remains indexed in the old H3 cell, permanently desynchronizing spatial queries.
- **Current Code Snippet (`app/Http/Requests/UpdateTreeRequest.php:25-36`):**
  ```php
  25:     public function rules(): array
  26:     {
  27:         return [
  28:             'specie' => ['sometimes', 'nullable', 'string', 'max:255'],
  29:             'trunk_width' => ['sometimes', 'integer', 'min:1'],
  30:             'height' => ['sometimes', 'nullable', 'numeric', 'min:0'],
  31:             'status' => ['sometimes', new Enum(TreeStatus::class)],
  32:             'latitude' => ['sometimes', 'numeric', 'between:-90,90'],
  33:             'longitude' => ['sometimes', 'numeric', 'between:-180,180'],
  34:             'h3_index_8' => ['sometimes', 'string', 'max:20'],
  35:         ];
  36:     }
  ```
- **Proposed Refactored Code Snippet:**
  In `app/Http/Requests/UpdateTreeRequest.php`:
  ```php
  namespace App\Http\Requests;

  use App\Enums\TreeStatus;
  use Foysal50x\H3\H3;
  use Illuminate\Contracts\Validation\ValidationRule;
  use Illuminate\Foundation\Http\FormRequest;
  use Illuminate\Validation\Rules\Enum;

  class UpdateTreeRequest extends FormRequest
  {
      public function authorize(): bool
      {
          return $this->user() !== null;
      }

      /**
       * @return array<string, ValidationRule|array<mixed>|string>
       */
      public function rules(): array
      {
          return [
              'specie' => ['sometimes', 'nullable', 'string', 'max:255'],
              'trunk_width' => ['sometimes', 'integer', 'min:1', 'max:2000'],
              'height' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:150'],
              'status' => ['sometimes', new Enum(TreeStatus::class)],
              'latitude' => ['sometimes', 'required_with:longitude', 'numeric', 'between:-90,90'],
              'longitude' => ['sometimes', 'required_with:latitude', 'numeric', 'between:-180,180'],
              'h3_index_8' => [
                  'sometimes',
                  'required_with:latitude,longitude',
                  'string',
                  'regex:/^[0-9a-fA-F]{15}$/',
                  function (string $attribute, mixed $value, \Closure $fail): void {
                      if (! is_numeric($this->latitude) || ! is_numeric($this->longitude)) {
                          return;
                      }
                      $h3 = H3::getInstance();
                      $cell = $h3->latLngToCell((float) $this->latitude, (float) $this->longitude, 8);
                      $computed = $h3->h3ToString($cell);
                      if (strtolower((string) $value) !== strtolower($computed)) {
                          $fail(__('The provided H3 index does not match the coordinates.'));
                      }
                  },
              ],
          ];
      }
  }
  ```

---

### VAL-03: Unvalidated Query Parameters in `MapController::welcome`
- **File Path & Line(s):** `app/Http/Controllers/MapController.php:30-48`
- **Severity:** Medium
- **Vulnerability & Failure Scenario:**
  `MapController` processes raw user input from `$request->input('h3_indices', [])` without using Laravel's request validation.
  Although manual filtering is performed via `array_filter` and `array_slice`, there are no bounds or type constraints on the incoming request before filtering. If a client submits a deeply nested array or an array of 500,000 items, PHP is forced to allocate memory and iterate through the entire array before slicing. Furthermore, the query parameter `resolution` sent by `TreeMap.vue` is neither validated nor checked against the enforced resolution 8 standard.
- **Current Code Snippet (`app/Http/Controllers/MapController.php:30-41`):**
  ```php
  30:             'treesFromBackend' => Inertia::optional(function () use ($request): array {
  31:                 $cells = $request->input('h3_indices', []);
  32: 
  33:                 if (empty($cells)) {
  34:                     return [];
  35:                 }
  36: 
  37:                 $cells = array_values(
  38:                     array_filter($cells, static fn (mixed $cell): bool => is_string($cell) && $cell !== '')
  39:                 );
  40:                 $cells = array_slice($cells, 0, 30);
  41: 
  ```
- **Proposed Refactored Code Snippet:**
  In `app/Http/Controllers/MapController.php`:
  ```php
  'treesFromBackend' => Inertia::optional(function () use ($request): array {
      $validated = $request->validate([
          'h3_indices' => ['nullable', 'array', 'max:30'],
          'h3_indices.*' => ['string', 'regex:/^[0-9a-fA-F]{15}$/'],
          'resolution' => ['nullable', 'integer', 'in:8'],
      ]);

      $cells = $validated['h3_indices'] ?? [];

      if (empty($cells)) {
          return [];
      }

      return $this->cachedTreesForCells($cells, $request);
  }),
  ```

---

### VAL-04: Weak Email Validation in `ProfileValidationRules` and Lack of Case Normalization
- **File Path & Line(s):** `app/Concerns/ProfileValidationRules.php:39-50` and `app/Http/Controllers/Settings/ProfileController.php:33-44`
- **Severity:** Low
- **Vulnerability & Failure Scenario:**
  In `ProfileValidationRules::emailRules()`:
  ```php
  'email' => ['required', 'string', 'email', 'max:255', ...]
  ```
  The rule `'email'` defaults to RFC-only validation, which permits local domain addresses (`admin@localhost`) or addresses without valid MX/DNS records.
  Furthermore, `config/fortify.php` defines `'lowercase_usernames' => true`, but `ProfileController::update` does not route through Fortify:
  ```php
  $request->user()->fill($request->validated());
  ```
  `ProfileController` takes the validated email directly. If a user updates their email to `User@Domain.COM`, it is saved without lowercasing. This creates database inconsistencies and can bypass uniqueness checks on case-sensitive collations.
- **Current Code Snippet (`app/Concerns/ProfileValidationRules.php:39-50`):**
  ```php
  39:     protected function emailRules(?int $userId = null): array
  40:     {
  41:         return [
  42:             'required',
  43:             'string',
  44:             'email',
  45:             'max:255',
  46:             $userId === null
  47:                 ? Rule::unique(User::class)
  48:                 : Rule::unique(User::class)->ignore($userId),
  49:         ];
  50:     }
  ```
- **Proposed Refactored Code Snippet:**
  In `app/Concerns/ProfileValidationRules.php`:
  ```php
  protected function emailRules(?int $userId = null): array
  {
      return [
          'required',
          'string',
          'email:rfc,dns',
          'max:255',
          $userId === null
              ? Rule::unique(User::class)
              : Rule::unique(User::class)->ignore($userId),
      ];
  }
  ```
  In `app/Http/Controllers/Settings/ProfileController.php`:
  ```php
  public function update(ProfileUpdateRequest $request): RedirectResponse
  {
      $validated = $request->validated();
      if (isset($validated['email'])) {
          $validated['email'] = strtolower(trim($validated['email']));
      }

      $request->user()->fill($validated);

      if ($request->user()->isDirty('email')) {
          $request->user()->email_verified_at = null;
          $request->user()->sendEmailVerificationNotification();
      }

      $request->user()->save();

      Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

      return to_route('profile.edit');
  }
  ```

---

### VAL-05: Missing FormRequest `authorize()` Method in Settings Requests
- **File Path & Line(s):** `app/Http/Requests/Settings/ProfileUpdateRequest.php:9-22`, `app/Http/Requests/Settings/ProfileDeleteRequest.php:9-25`, and `app/Http/Requests/Settings/PasswordUpdateRequest.php:9-26`
- **Severity:** Low
- **Vulnerability & Failure Scenario:**
  `ProfileUpdateRequest`, `ProfileDeleteRequest`, and `PasswordUpdateRequest` omit the `authorize()` method.
  In Laravel's `FormRequest::passesAuthorization()`, if `authorize()` is not defined on the request class, it defaults to returning `true`.
  Relying solely on route middleware without enforcing FormRequest authorization violates defense-in-depth. If routes are moved, grouped differently, or called from alternate controllers or commands, unauthorized requests will proceed into controller logic.
- **Current Code Snippet (`app/Http/Requests/Settings/ProfileUpdateRequest.php:9-22`):**
  ```php
  9:  class ProfileUpdateRequest extends FormRequest
  10: {
  11:     use ProfileValidationRules;
  12: 
  13:     /**
  14:      * Get the validation rules that apply to the request.
  15:      *
  16:      * @return array<string, ValidationRule|array<mixed>|string>
  17:      */
  18:     public function rules(): array
  19:     {
  20:         return $this->profileRules($this->user()->id);
  21:     }
  22: }
  ```
- **Proposed Refactored Code Snippet:**
  In `app/Http/Requests/Settings/ProfileUpdateRequest.php`:
  ```php
  class ProfileUpdateRequest extends FormRequest
  {
      use ProfileValidationRules;

      public function authorize(): bool
      {
          return $this->user() !== null;
      }

      /**
       * Get the validation rules that apply to the request.
       *
       * @return array<string, ValidationRule|array<mixed>|string>
       */
      public function rules(): array
      {
          return $this->profileRules($this->user()?->id);
      }
  }
  ```
  Apply `authorize(): bool { return $this->user() !== null; }` across `ProfileDeleteRequest` and `PasswordUpdateRequest`.

---

### VAL-06: Missing String Trimming on Tree Species and Incomplete Status Enum
- **File Path & Line(s):** `app/Http/Requests/StoreTreeRequest.php:28`, `app/Http/Requests/UpdateTreeRequest.php:28`, and `app/Enums/TreeStatus.php:5-10`
- **Severity:** Low
- **Vulnerability & Failure Scenario:**
  1. In `StoreTreeRequest` and `UpdateTreeRequest`, `'specie' => ['nullable', 'string', 'max:255']` does not trim whitespace. In `MapController::welcome`:
     ```php
     Tree::distinct()->whereNotNull('specie')->pluck('specie')->sort()->values()->toArray()
     ```
     Species submitted with leading/trailing spaces or inconsistent casing (e.g. `"Jacaranda "` vs `"Jacaranda"`) create duplicate and polluted options in the filter dropdown.
  2. `TreeStatus` enum currently only defines `Healthy`, `Pruned`, and `CutDown`. However, `CONTEXT.md` line 58 and `database/migrations/2026_06_10_014033_create_trees_table.php` line 20 state: `healthy, pruned, cut_down, dead`. The `Dead` case was omitted from the PHP Enum, causing validation errors when users attempt to record dead trees.
- **Current Code Snippet (`app/Enums/TreeStatus.php:5-10`):**
  ```php
  5: enum TreeStatus: string
  6: {
  7:     case Healthy = 'healthy';
  8:     case Pruned = 'pruned';
  9:     case CutDown = 'cut_down';
  10: }
  ```
- **Proposed Refactored Code Snippet:**
  In `app/Enums/TreeStatus.php`:
  ```php
  namespace App\Enums;

  enum TreeStatus: string
  {
      case Healthy = 'healthy';
      case Pruned = 'pruned';
      case CutDown = 'cut_down';
      case Dead = 'dead';
  }
  ```
  In `StoreTreeRequest.php` and `UpdateTreeRequest.php`:
  ```php
  protected function prepareForValidation(): void
  {
      if ($this->has('specie') && is_string($this->specie)) {
          $this->merge([
              'specie' => trim($this->specie) !== '' ? trim($this->specie) : null,
          ]);
      }
  }
  ```
