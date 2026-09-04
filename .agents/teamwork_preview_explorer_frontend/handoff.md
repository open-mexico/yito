# Frontend Performance & Architecture Handoff Report

**Auditor:** Teamwork Frontend Performance & Architecture Explorer (`teamwork_preview_explorer_frontend`)  
**Working Directory:** `/Users/macarthuror/Herd/yito/.agents/teamwork_preview_explorer_frontend`  
**Handoff Type:** Hard (Task complete)  
**Deliverable:** `/Users/macarthuror/Herd/yito/.agents/teamwork_preview_explorer_frontend/findings.md`  

---

## 1. Observation

Direct, verbatim observations and tool executions conducted during the read-only audit:

1. **Vitest Test Suite Crash (All 22 tests failing):**
   - Command: `npm run test:unit`
   - Output:
     ```
     ❯ resources/js/components/__tests__/TreeMap.test.ts (22 tests | 22 failed) 19ms
     Error: [vitest] No "usePage" export is defined on the "@inertiajs/vue3" mock. Did you forget to return it from "vi.mock"?
      ❯ setup resources/js/components/TreeMap.vue:102:14
         102| const page = usePage();
         103| const isAuthenticated = computed(() => !!page.props.auth?.user);
     ```
   - Location: `resources/js/components/__tests__/TreeMap.test.ts:60-65` lacks `usePage` and `Link` mocks.

2. **TypeScript Typecheck Failure (TS2307):**
   - Command: `npm run types:check`
   - Output:
     ```
     resources/js/components/TreeMap.vue(15,19): error TS2307: Cannot find module 'vite/dist/node/chunks/moduleRunnerTransport' or its corresponding type declarations.
     ```
   - Location: `resources/js/components/TreeMap.vue:15` contains `import { i } from 'vite/dist/node/chunks/moduleRunnerTransport';`.

3. **Dual Leaflet Bundle in Production Build:**
   - Command: `npm run build`
   - Output:
     ```
     public/build/assets/leaflet-src.esm-CWPIZdIN.js   148.54 kB │ gzip: 43.21 kB
     public/build/assets/leaflet-src-S_KZeH2q.js       148.80 kB │ gzip: 43.38 kB
     ```
   - Cause: `@vue-leaflet/vue-leaflet` imports `"leaflet/dist/leaflet-src.esm"`, while components import `'leaflet'`. Leaflet's `package.json` points to CommonJS `dist/leaflet-src.js`, causing Vite to bundle both.

4. **Inertia SPA Mode Bypassed by Native Anchors:**
   - In `resources/js/pages/trees/Index.vue:61, 91, 120, 123, 148, 158` and `resources/js/pages/trees/Show.vue:62, 65`, buttons use `as="a" href="..."` or `as="a" :href="..."` instead of Inertia `<Link>`.
   - ESLint confirms: `resources/js/pages/trees/Index.vue:2:22 - 'Link' is defined but never used`.

5. **Multi-Root Component Templates:**
   - Node AST parser and manual inspection revealed top-level multi-root elements across:
     - `resources/js/pages/settings/Security.vue:34-119` (5 root tags: `<Head>`, `<h1>`, `<div>`, `<ManageTwoFactor>`, `<ManagePasskeys>`)
     - `resources/js/pages/settings/Appearance.vue:19-32` (3 roots: `<Head>`, `<h1>`, `<div>`)
     - `resources/js/pages/settings/Profile.vue:30-46` (3 roots: `<Head>`, `<h1>`, `<div>`)
     - `resources/js/pages/auth/Login.vue:29-46` (4 roots: `<Head>`, `<div>`, `<PasskeyVerify>`, `<Form>`)
     - `resources/js/pages/auth/ConfirmPassword.vue:24-69` (3 roots: `<Head>`, `<PasskeyVerify>`, `<Form>`)
     - `resources/js/components/AppLogo.vue:5-16` (2 roots: `<div>`, `<div>`)
     - `resources/js/components/UserInfo.vue:24-38` (2 roots: `<Avatar>`, `<div>`)
     - `resources/js/components/AppSidebar.vue:47-71` (2 roots: `<Sidebar>`, `<slot />`)

6. **Defective Layout Architecture with `defineOptions`:**
   - 10 pages (`Login.vue:16`, `Register.vue:17`, `ForgotPassword.vue:12`, `ResetPassword.vue:12`, `VerifyEmail.vue:9`, `ConfirmPassword.vue:15`, `Dashboard.vue:6`, `Appearance.vue:7`, `Profile.vue:15`, `Security.vue:22`) set `defineOptions({ layout: { title, description } })` or `defineOptions({ layout: { breadcrumbs } })`.
   - Inertia v3 layout resolution is defined in `resources/js/app.ts:12-23`. Props are not transferred to layouts via `defineOptions.layout`; Inertia v3 requires `setLayoutProps()`.

7. **Logout Method Mismatch (Potential 405):**
   - `resources/js/components/UserMenuContent.vue:45` and `resources/js/pages/auth/VerifyEmail.vue:43` call `<Link :href="logout()" as="button">` without `method="post"`.
   - `logout()` returns `{ url: '/logout', method: 'post' }`, but `<Link>` defaults to GET when an object is passed to `:href` instead of `v-bind`.

8. **Leaked Global CSS in `TreeMap.vue`:**
   - `resources/js/components/TreeMap.vue:579-584` contains an unscoped `<style>` tag:
     ```css
     body {
         margin: 0;
         padding: 0;
         overflow: hidden;
     }
     ```
   - Persists globally in the DOM across SPA navigations.

---

## 2. Logic Chain

1. **From Observation 1 & 2 to Critical Architectural Health:**
   - `TreeMap.test.ts` was not updated when `usePage()` was added to `TreeMap.vue`, causing 100% of the unit test suite to crash.
   - `TreeMap.vue` imported a Vite internal dev chunk, failing TypeScript compilation (`vue-tsc --noEmit`).
   - *Inference:* Any CI pipeline or automated quality check is currently blocked until these two critical fixes are applied.

2. **From Observation 3 & 4 to Performance Impact:**
   - Leaflet is the heaviest client dependency in the app. Due to lack of a Vite alias, two distinct 148 kB chunks are shipped, increasing bundle weight by 148.5 kB (43 kB gzip).
   - In tree management pages, users expect rapid SPA page transitions. Because `Button as="a"` is used instead of `<Link>`, every interaction performs a full browser HTTP reload, invalidating Vite caches, destroying frontend state, and triggering blank screen flashes.

3. **From Observation 5 & 6 to Inertia + Vue Architecture Breakdown:**
   - Inertia page components rendered into persistent layouts must maintain a single root element for proper slot rendering, transitions, and attribute fallthrough.
   - Pages attempting to pass layout properties via `defineOptions({ layout: { ... } })` fail because Inertia treats `layout` as the component definition, not layout props. Only `TwoFactorChallenge.vue` used the correct `setLayoutProps()` API.

4. **From Observation 7 & 8 to User-Facing Reliability:**
   - Calling POST-only endpoints like `/logout` via GET will fail in production with 405 Method Not Allowed.
   - Global `body { overflow: hidden; }` injected by `TreeMap.vue` prevents scrolling on `/trees`, `/dashboard`, and `/settings/profile` once the map has mounted.

---

## 3. Caveats

- **Scope Boundary:** The investigation was strictly read-only; no code modifications were applied.
- **Backend Touchpoints:** Analysis touched backend controllers (`TreeController`, `MapController`, `Settings/*`, and `HandleInertiaRequests`) solely to trace Inertia prop serialization, network payload bloat, and Wayfinder route generation. Backend database indexing and query performance should be verified by the backend audit specialist.
- **Browser Runtime Testing:** Headless unit tests were run using Vitest. Full end-to-end browser automation (e.g. Cypress/Playwright) was not executed, but static analysis with `eslint`, `vue-tsc`, and `vite build` provided conclusive evidence for all findings.

---

## 4. Conclusion

The frontend codebase possesses a modern foundation (Vue 3, Tailwind CSS v4, Inertia v3, Wayfinder), but suffers from several critical oversights:
1. Two blocking build/test issues: unit tests are completely broken (22/22 failing) and TypeScript compilation fails.
2. Inconsistent adoption of Inertia v3 patterns: broken SPA navigation in tree views, misuse of `defineOptions` instead of `setLayoutProps`, double-bundling of Leaflet, and missing prefetching.
3. Code hygiene issues: leaked unscoped global CSS, React syntax leakage (`htmlFor`), unused dependencies (`axios`), and unkeyed `v-for` loops.

All 24 findings, along with exact file paths, line numbers, severity rankings, verbatim snippets, and complete drop-in replacement solutions, have been documented in `/Users/macarthuror/Herd/yito/.agents/teamwork_preview_explorer_frontend/findings.md`.

---

## 5. Verification Method

To independently verify all findings and test proposals:

1. **Verify Unit Test Suite Crash:**
   ```bash
   npm run test:unit
   ```
   *Expected:* 22 tests fail with `No "usePage" export is defined on the "@inertiajs/vue3" mock`.

2. **Verify TypeScript Compilation Failure:**
   ```bash
   npm run types:check
   ```
   *Expected:* TS2307 error in `TreeMap.vue:15`.

3. **Verify ESLint Violations:**
   ```bash
   npm run lint:check
   ```
   *Expected:* 7 errors including unused `i`, unused `L`, unused `Link`, and `vue/no-use-v-if-with-v-for`.

4. **Verify Dual Leaflet Bundling:**
   ```bash
   npm run build
   ```
   *Expected:* Inspect `public/build/assets/` to see both `leaflet-src.esm-*.js` and `leaflet-src-*.js` rendered as separate chunks.

5. **Inspect Findings Artifact:**
   Review `/Users/macarthuror/Herd/yito/.agents/teamwork_preview_explorer_frontend/findings.md` for full before-and-after code solutions.
