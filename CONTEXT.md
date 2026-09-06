# Project Context: Yito

## 🎯 Project Overview
**Yito** (Mixtec word for "tree") — a community-driven platform to catalog, map, and track the history of trees across Mexico. Registered users add trees, view them on an interactive map, and record maintenance history (pruned, cut down, cared for).

**Ultimate Goal:** Maintain an updated geographical registry of trees in Mexico, generate statistics by administrative regions (State, Municipality/Delegation), and release as Open Source with strong cultural identity.

---

## 🛠️ Tech Stack

| Layer | Technology | Version |
|-------|-----------|---------|
| PHP | PHP | 8.4 |
| Framework | Laravel | 13.15.0 |
| SPA | Inertia.js | v3 (3.1.0) |
| Frontend | Vue | 3.5.35 |
| CSS | Tailwind CSS | 4.3.0 |
| Database | PostgreSQL 17 (dev) + PostGIS | — |
| Geospatial | PostGIS + clickbar/laravel-magellan | 2.2 |
| Spatial indexing | H3 (h3-js + foysal50x/h3-php + PostGIS) | Resolution 8 |
| Map | Leaflet + @vue-leaflet/vue-leaflet | 1.9.4 / 0.10.1 |
| Auth | Laravel Fortify | 1.37.2 |
| Routing (TS) | Laravel Wayfinder | 0.1.20 |
| UI primitives | reka-ui (shadcn-vue) | 2.9.8 |
| Testing | Pest | 4.7.2 |
| Static analysis | Larastan (PHPStan) | 3.10.0 |
| Linting | Pint (PHP) + ESLint + Prettier | — |
| Forms | @inertiajs/vue3 + useForm | — |
| Passkeys | @laravel/passkeys + Fortify passkeys | 0.2.0 |

---

## 🏗️ Core Architecture & Domain Logic

### 1. Primary Key Strategy
- **ULID** for all entity IDs (not auto-increment, not UUID).
- ULID provides: URL-safe lexicographic sorting, no sequential ID exposure for Open Source.
- Laravel 13 supports `$table->ulid()` natively on Blueprint.

### 2. Geospatial & Indexing Strategy
- **Coordinates:** PostGIS `geometry(Point, 4326)` column — NOT separate `lat`/`lng` columns. Better query performance, native spatial functions (ST_DWithin, ST_Distance), and single-column indexing.
- **H3 Indexing:** Uber H3 at **Resolution 8**, strictly enforced. Stored in `h3_index_8` (string, indexed). Used for efficient spatial querying, hexbin mapping, and aggregating statistics without heavy geometry calculations.
- **Map Performance:** Do not load all individual trees at once when zoomed out. Use H3 indexes to cluster data or show aggregated hexbins at higher zoom levels. Render individual markers only at close zoom levels (17-18).

### 3. Core Entities (Models)

#### Tree
| Attribute | Type | Notes |
|-----------|------|-------|
| `id` | ULID (string, 26 chars) | Primary key, OS-safe |
| `user_id` | FK → users.id | Creator (belongsTo User) |
| `specie` | string, nullable | Tree species name |
| `location` | geometry(Point, 4326) | PostGIS spatial column |
| `h3_index_8` | string, indexed | H3 Resolution 8 index |
| `height` | float, nullable | Height in meters |
| `trunk_width` | integer | Trunk diameter in cm |
| `status` | enum/string | `healthy`, `pruned`, `cut_down`, `dead` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

- **Relationships:** `belongsTo(User)` (creator), `hasMany(TreeHistory)`.

#### TreeHistory (Maintenance Log)
| Attribute | Type | Notes |
|-----------|------|-------|
| `id` | ULID | Primary key |
| `tree_id` | FK → trees.id | Parent tree |
| `user_id` | FK → users.id | Who reported it |
| `action_type` | enum/string | `created`, `pruned`, `watered`, `cut_down`, `measured` |
| `notes` | text, nullable | Free-form description |
| `date` | date | When action occurred |
| `created_at` | timestamp | Record timestamp |

- Tracks all changes over time as immutable history.
- First record created transactionally when a tree is added (action_type = `created`).

#### User
- Standard Fortify model with: `PasskeyAuthenticatable`, `TwoFactorAuthenticatable`.
- Implements `PasskeyUser` contract for WebAuthn.
- Has `hasMany(Tree)` and `hasMany(TreeHistory)`.

#### RegionStats (Virtual/Future)
- Statistics (total trees, health breakdown) grouped by State and Municipality.
- Calculated via the cached H3 indexes (`h3_index_8`) to perform fast spatial aggregations without expensive real-time geometric operations or external reverse geocoding APIs.

### 4. UI/UX Requirements
- **Interactive Map:** Core interface — Leaflet with CARTO light tiles, centered on CDMX Zócalo.
- **Optimistic Updates:** When adding a tree or logging history, use Inertia v3 optimistic updates to reflect changes on the map instantly, rolling back if the server request fails.
- **Tree Details (Drawer/Modal):** Clicking a tree marker opens side drawer or modal showing: creator name, creation date, physical dimensions (trunk_width, height), current status, chronological maintenance history.
- **Filters:** By species and trunk width range, applied client-side to visible trees.
- **Dev Panel:** Toggle mock mode vs. real backend mode during development.
- **H3 Hex Grid:** Visualize H3 cell boundaries in dev mode for spatial debugging.
- **Media:** No image support initially. Keep data strictly textual and numerical to minimize infrastructure costs.

### 5. Permissions & Moderation
- **Tree Creation & History:** Any registered user can add a new tree or log a maintenance history event for any existing tree.
- **Base Tree Edits:** Only the original creator (or an admin) can edit or delete the core details of a tree.
- **Cultural Identity & Code:** The UI is in Spanish (prepared for i18n to support indigenous languages like Mixtec in the future). Source code, database schema, and comments must be strictly in English to encourage global Open Source contributions.

---

## 📊 Database Schema (Current)

| Table | Columns |
|-------|---------|
| `users` | id, name, email, email_verified_at, password, two_factor_secret, two_factor_recovery_codes, two_factor_confirmed_at, remember_token, created_at, updated_at |
| `passkeys` | id, user_id (FK), name, credential_id (unique), credential (json), last_used_at, created_at, updated_at |
| `trees` | id (auto-inc → needs ULID), specie, width, location (geometry), h3_index_res8, created_at, updated_at |
| `password_reset_tokens` | email (PK), token, created_at |
| `sessions` | id (PK), user_id, ip_address, user_agent, payload, last_activity |
| `cache` / `cache_locks` | standard Laravel cache |
| `jobs` / `job_batches` / `failed_jobs` | standard Laravel queue |

**Migration status:** 7 migrations run. PostGIS extension enabled. Trees table exists but needs re-migration for ULID + missing columns.

---

## 🗺️ Routes

### Application Routes (web.php)
```
GET   /                        → Welcome (public, full-screen map)
GET   /dashboard               → Dashboard (auth + verified)
```

### Settings Routes (settings.php)
```
GET   /settings               → redirect → /settings/profile
GET   /settings/profile       → Profile edit
PATCH /settings/profile       → Profile update
DELETE /settings/profile      → Profile destroy (auth + verified)
GET   /settings/security      → Security edit (auth + verified + password confirm)
PUT   /settings/password      → Password update (auth + verified, throttle 6/min)
GET   /settings/appearance    → Appearance edit (auth + verified, Inertia)
```

### Fortify Routes (auto-registered)
Login, Register, Forgot Password, Reset Password, Verify Email, Two-Factor Challenge, Confirm Password, Passkey authentication — all rendered as Inertia pages.

### Missing Routes (not yet defined)
No API/CUD routes for Tree or TreeHistory exist. TreeController has empty stubs, no routes registered.

---

## 🖥️ Frontend Architecture

```
resources/js/
├── app.ts                  — Inertia app bootstrap, layout routing, theme init
├── pages/
│   ├── Welcome.vue         — Public landing: TreeMap full-screen (718 lines)
│   ├── Dashboard.vue       — Auth dashboard (placeholder content)
│   ├── auth/               — 7 Fortify pages (Login, Register, ForgotPassword,
│   │                          ResetPassword, VerifyEmail, TwoFactorChallenge,
│   │                          ConfirmPassword)
│   └── settings/           — Profile, Security, Appearance
├── layouts/
│   ├── AppLayout.vue       — AppShell + sidebar + header
│   ├── AuthLayout.vue      — Auth wrapper (routes to sub-layouts)
│   ├── settings/Layout.vue — Settings sub-layout
│   ├── app/                — AppHeaderLayout, AppSidebarLayout
│   └── auth/               — AuthCardLayout, AuthSimpleLayout, AuthSplitLayout
├── components/
│   ├── TreeMap.vue          — ★ Core component (718 lines):
│   │   • VueLeaflet (LMap, LTileLayer, LMarker, LPopup, LPolygon)
│   │   • h3-js for hex grid generation at runtime
│   │   • Mock mode toggle + Inertia backend mode
│   │   • Width filters (6 ranges) + species filter (4 options)
│   │   • SVG tree icons scaled by trunk_width
│   │   • Dev panel with H3 debug log
│   │   • Geolocation button, zoom controls
│   │   • Note: Spanish comments/strings mixed — needs English conversion
│   ├── auth/               — PasskeyRegister, PasskeyVerify, PasskeyItem,
│   │                          TwoFactorSetupModal, TwoFactorRecoveryCodes
│   ├── ui/                 — shadcn-vue components (badge, sheet, sidebar,
│   │                          skeleton, checkbox, tooltip, input-otp, spinner)
│   └── AppShell, AppHeader, AppSidebar, NavMain, NavFooter, NavUser,
│       UserMenuContent, UserInfo, Breadcrumbs, etc.
├── composables/            — useAppearance, useTwoFactorAuth, useInitials, useCurrentUrl
├── lib/                    — utils.ts (cn helper), flashToast.ts
└── types/                  — navigation.ts, auth.ts, index.ts, ui.ts, global.d.ts,
                              vue-shims.d.ts, leaflet.d.ts
```

**Layout routing (app.ts):**
- `Welcome` → no layout (full-screen map)
- `auth/*` → AuthLayout
- `settings/*` → [AppLayout, SettingsLayout] (nested)
- Everything else → AppLayout

---

## 🔐 Authentication System

**Fortify features enabled:**
- Registration
- Password reset
- Email verification
- Two-factor authentication (with confirmation, password confirmation)
- Passkeys / WebAuthn (with password confirmation)

**Rate limiting:** Login (5/min per email+IP), Two-factor (5/min per session), Passkeys (10/min per credential+IP).

**FortifyServiceProvider** maps all auth views to Inertia pages. Rate limiters configured inline.

---

## 🧪 Testing

**Framework:** Pest v4
**Test count:** 14 test files

```
tests/Feature/Auth/          — AuthenticationTest, RegistrationTest, PasswordResetTest,
                               EmailVerificationTest, TwoFactorChallengeTest,
                               PasswordConfirmationTest, VerificationNotificationTest
tests/Feature/Settings/      — ProfileUpdateTest, SecurityTest
tests/Feature/               — DashboardTest, ExampleTest
tests/Unit/                  — ExampleTest
```

**Gap:** No tree-related tests exist. No TreeHistory tests. No spatial query tests.

---

## 📋 Current Implementation Status

### ✅ Complete
- Auth system (Fortify + Inertia): all flows tested
- Settings (profile, password, appearance): functional
- Database: PostgreSQL 17 with PostGIS extension enabled
- Tree model: ULID PK, PostGIS location cast, H3 index, relations (creator, history), scopeWithinH3Cells
- TreeFactory: generates real H3 indices via foysal50x/h3-php, realistic test data
- TreeSeeder: env-aware (1k for testing, 100k for dev)
- MapController: serves Welcome page with species options (cached) and trees via Inertia::optional()
- H3 spatial query: `router.reload({ only: ['treesFromBackend'], data: { h3_indices: cells } })` → backend queries by H3 cells
- TreeMap.vue: real backend mode, H3 hex grid visualization, filters (species from DB, trunk width), English-only
- UI component library (shadcn-vue via reka-ui)
- Wayfinder typed routes
- Linting/formatting/static analysis tooling
- PHP FFI enabled for H3 library

### 🔶 Partial / Stub
- `TreeController`: resourceful stubs, all methods empty, no routes
- `StoreTreeRequest` / `UpdateTreeRequest`: empty rules, `authorize()` returns false
- `TreePolicy`: all methods return false
- `TreeHistory` model: stub with relations (migration exists)

### ❌ Missing
- `TreeHistory` factory, seeder
- `TreeResource` / `TreeHistoryResource` API resources
- Tree CRUD routes
- Tree details drawer/modal on marker click
- Transactional tree+history creation

---

## 🔧 Development Workflow

### Initial Setup
```bash
# Create PostgreSQL service via Herd
herd services:create postgresql --name=yito --service-version=17 --no-interaction

# Create database
psql -h 127.0.0.1 -p 5432 -U postgres -c "CREATE DATABASE yito;"

# Update .env
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=yito
DB_USERNAME=postgres
DB_PASSWORD=

# Enable PHP FFI (required for H3 library)
# Add to php.ini: ffi.enable=true

# Install dependencies
composer install
pnpm install

# Run migrations and seed
php artisan migrate:fresh --seed
```

### Daily Commands
```bash
# Start dev server (Vite + Artisan + Queue + Pail)
composer run dev

# Run tests
php artisan test --compact
php artisan test --compact --filter=TreeTest

# Lint PHP
vendor/bin/pint --dirty --format agent

# Static analysis
phpstan analyse

# Build frontend
npm run build

# Generate Wayfinder routes
php artisan wayfinder:generate

# List routes
php artisan route:list --except-vendor

# Seed trees (100k for dev, 1k for testing)
php artisan db:seed --class=TreeSeeder
```

**Local URL:** `http://yito.test` (served by Laravel Herd)

---

## 🤖 AI Assistant Rules & Coding Standards

### Open Source Readiness
- **Language:** ALL code, variables, function names, database columns, and code comments MUST be in English.
- **Documentation:** Use clear PHP DocBlocks for all classes and complex methods.
- **Security:** Never hardcode API keys, map tokens, or credentials. Use `config()` and `.env` variables.

### Laravel Best Practices
- **Fat Models, Skinny Controllers:** Move business logic to Models, Services, or Action classes. Keep Controllers only for HTTP request/response handling.
- **Validation:** Always use Form Requests (`php artisan make:request`) for incoming data, especially for geospatial inputs.
- **Database:**
    - Use database transactions when saving a Tree and its initial TreeHistory record simultaneously.
    - Use proper indexing in migrations (on `h3_index_8` and geographic columns).
    - Primary keys: ULID (`$table->ulid()`) on all domain entities.
    - Coordinates: PostGIS `geometry(Point, 4326)` via `$table->magellanPoint()` — no separate lat/lng columns.
- **API/Data Loading:** Use Eloquent API Resources (`JsonResource`) to format data sent to the frontend. Prevent exposing sensitive user data.
- **Spatial Queries:** Use Magellan's Eloquent builder macros for PostGIS functions. Fall back to raw SQL only when Magellan cannot express the query.

### Negative Constraints (What NOT to do)
- Do not use raw SQL queries for spatial operations that Magellan supports.
- Do not return massive unpaginated datasets to the frontend. Use H3 cell filtering to limit results.
- Do not use overly complex third-party packages when Laravel native features or a simple custom service suffices.
- Do not use auto-increment IDs for domain entities — use ULID.
- Do not store coordinates as separate lat/lng columns — use PostGIS geometry.

---

## 🗂️ Key Configuration Files

| File | Purpose |
|------|---------|
| `config/fortify.php` | Auth features, passkey settings, rate limiters |
| `config/magellan.php` | PostGIS schema, JSON/WKT generators, SRID (4326) |
| `config/inertia.php` | Inertia root view, SSR settings |
| `config/database.php` | PostgreSQL connection (dev), SQLite (testing) |
| `config/app.php` | App name, env, timezone, cipher |
| `vite.config.ts` | Vite plugins: Inertia, Vue, Tailwind, Wayfinder, fonts |
| `boost.json` | Laravel Boost MCP configuration |
| `opencode.json` | OpenCode IDE configuration |
| `pint.json` | PHP code style rules |
| `phpstan.neon` | Static analysis config |
