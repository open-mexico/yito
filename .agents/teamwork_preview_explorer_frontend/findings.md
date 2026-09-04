# Frontend Performance & Architecture Audit Findings

**Target Codebase:** `/Users/macarthuror/Herd/yito` (`resources/js/`, `resources/css/`, `vite.config.ts`, `package.json`, and related Inertia controllers/middleware)  
**Auditor:** Teamwork Frontend Performance & Architecture Explorer (`teamwork_preview_explorer_frontend`)  
**Audit Mode:** READ-ONLY Static & Behavioral Analysis  
**Date:** 2026-09-03  

---

## Executive Summary

An exhaustive, read-only audit of the Vue 3 and Inertia.js frontend architecture was performed, evaluating performance bottlenecks, reactivity anti-patterns, network payload sizes, bundle composition, and architectural adherence to Laravel Inertia v3, Vue 3, Tailwind CSS v4, and Laravel Wayfinder conventions.

### Key Highlights
- **24 Total Findings:** 9 Performance findings and 15 Architecture findings.
- **2 Critical Breakages:** 
  1. Complete failure of the frontend Vitest test suite (all 22 unit tests fail) caused by an unmocked `@inertiajs/vue3` `usePage` export in `TreeMap.test.ts`.
  2. Direct TypeScript compilation error caused by an errant import from internal Vite node chunks (`vite/dist/node/chunks/moduleRunnerTransport`) in `TreeMap.vue`.
- **High-Impact Performance Wins Identified:**
  - Double-bundling of the Leaflet library (~300 kB uncompressed / 86 kB gzipped) due to unaliased ESM/CommonJS imports between `@vue-leaflet/vue-leaflet` and application components.
  - Complete breakdown of Inertia SPA navigation across all tree management pages (`Index.vue`, `Show.vue`) caused by using native HTML anchor tags (`<Button as="a" href="...">`) triggering full-page browser reloads.
  - Leaked global CSS (`body { overflow: hidden; }`) from an unscoped `<style>` block in `TreeMap.vue`, breaking page scrolling throughout the entire application.
  - Systematic architectural misuse of `defineOptions({ layout: { ... } })` across 10 pages for layout titles, descriptions, and breadcrumbs instead of Inertia v3's `setLayoutProps()`.
  - Dangerous HTTP method mismatch in Fortify logout links (`UserMenuContent.vue`, `VerifyEmail.vue`), where POST-only logout routes are triggered via GET.

---

# ## Performance

### PERF-01: Dual Leaflet Library Bundling via Unaliased Vite Module Resolution
- **File & Lines:** `vite.config.ts:10-34` & `resources/js/components/TreeMap.vue:13`, `resources/js/components/TreeFormMap.vue:4`
- **Severity:** High
- **Description:**  
  Running `npm run build` produces two separate, massive Leaflet chunks:  
  1. `public/build/assets/leaflet-src.esm-CWPIZdIN.js` (148.54 kB / 43.21 kB gzip)  
  2. `public/build/assets/leaflet-src-S_KZeH2q.js` (148.80 kB / 43.38 kB gzip)  
  This occurs because `@vue-leaflet/vue-leaflet` internally imports `"leaflet/dist/leaflet-src.esm"`, while `TreeMap.vue` and `TreeFormMap.vue` import `from 'leaflet'`. Leaflet's `package.json` specifies `"main": "dist/leaflet-src.js"` without a `"module"` field. As a result, Vite resolves the component imports to the CommonJS/UMD build and the wrapper imports to the ESM build, duplicating ~297 kB of JavaScript (86 kB gzipped) into the production bundle.
- **Current Code Snippet (`vite.config.ts:10-34`):**
```typescript
10: export default defineConfig({
11:     plugins: [
12:         laravel({
13:             input: ['resources/css/app.css', 'resources/js/app.ts'],
14:             refresh: true,
15:             fonts: [
16:                 bunny('Instrument Sans', {
17:                     weights: [400, 500, 600],
18:                 }),
19:             ],
20:         }),
21:         inertia(),
22:         tailwindcss(),
23:         vue({
24:             template: {
25:                 transformAssetUrls: {
26:                     base: null,
27:                     includeAbsolute: false,
28:                 },
29:             },
30:         }),
31:         wayfinder({
32:             formVariants: true,
33:         }),
34:     ],
```
- **Proposed Refactored Code Snippet (`vite.config.ts`):**
```typescript
import path from 'path';
import { defineConfig } from 'vite';

export default defineConfig({
    resolve: {
        alias: {
            leaflet: path.resolve(__dirname, 'node_modules/leaflet/dist/leaflet-src.esm.js'),
        },
    },
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.ts'],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        inertia(),
        tailwindcss(),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
        wayfinder({
            formVariants: true,
        }),
    ],
```

---

### PERF-02: Native Anchor Navigation Bypassing Inertia SPA Engine on Tree Views
- **File & Lines:** `resources/js/pages/trees/Index.vue:61-63, 91-93, 120-125, 152-165` & `resources/js/pages/trees/Show.vue:62-68`
- **Severity:** High
- **Description:**  
  In `trees/Index.vue` and `trees/Show.vue`, navigation buttons are configured with `as="a" href="..."` or `as="a" :href="..."`. This causes the browser to execute a standard synchronous HTTP document navigation instead of an Inertia client-side visit. Every interaction (clicking "Create Tree", "View", "Edit", "Back to Trees", "Previous", "Next") forces a full page reload, re-downloading HTML, re-executing JavaScript bundles, re-initializing styles, and dropping Vue application state. In fact, `Link` was imported at the top of `Index.vue` and `Show.vue` but never used (triggering ESLint errors).
- **Current Code Snippet (`resources/js/pages/trees/Index.vue:61-63, 120-125, 148-165`):**
```vue
61:             <Button as="a" href="/trees/create">
62:                 Create Tree
63:             </Button>
...
120:                                 <Button variant="outline" size="sm" as="a" :href="`/trees/${tree.id}`">
121:                                     View
122:                                 </Button>
123:                                 <Button variant="outline" size="sm" as="a" :href="`/trees/${tree.id}/edit`">
124:                                     Edit
125:                                 </Button>
...
148:                     <Button
149:                         v-if="trees.links.prev"
150:                         variant="outline"
151:                         size="sm"
152:                         as="a"
153:                         :href="trees.links.prev"
154:                     >
155:                         Previous
156:                     </Button>
157:                     <Button
158:                         v-if="trees.links.next"
159:                         variant="outline"
160:                         size="sm"
161:                         as="a"
162:                         :href="trees.links.next"
163:                     >
164:                         Next
165:                     </Button>
```
- **Proposed Refactored Code Snippet (`resources/js/pages/trees/Index.vue`):**
```vue
<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { create, edit, index, show } from '@/actions/App/Http/Controllers/TreeController';
...
</script>

<template>
    <div class="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
        <Head title="My Trees" />
        <div class="flex items-center justify-between">
            <h1 class="text-2xl font-bold">My Trees</h1>
            <Button as-child>
                <Link :href="create.url()">Create Tree</Link>
            </Button>
        </div>
...
            <Button variant="outline" size="sm" as-child>
                <Link :href="show.url(tree.id)">View</Link>
            </Button>
            <Button variant="outline" size="sm" as-child>
                <Link :href="edit.url(tree.id)">Edit</Link>
            </Button>
...
            <Button
                v-if="trees.links.prev"
                variant="outline"
                size="sm"
                as-child
            >
                <Link :href="trees.links.prev" preserve-scroll>Previous</Link>
            </Button>
            <Button
                v-if="trees.links.next"
                variant="outline"
                size="sm"
                as-child
            >
                <Link :href="trees.links.next" preserve-scroll>Next</Link>
            </Button>
```

---

### PERF-03: Wasteful 183 kB Spatial Index Library (`h3-js`) Bundle on Tree Edit Page
- **File & Lines:** `resources/js/pages/trees/Edit.vue:3, 37-44`
- **Severity:** Medium
- **Description:**  
  `trees/Edit.vue` imports the entire Uber H3 spatial index library (`import * as h3 from 'h3-js'`), which adds 183.05 kB (56.5 kB gzipped) to the `Edit` page bundle chunk. The library is imported solely to run one line:  
  `const initialH3 = initialLat && initialLng ? h3.latLngToCell(initialLat, initialLng, 8) : '';`  
  However, the tree model stored in PostgreSQL already contains `h3_index_8`! Furthermore, if the user moves the pin on the map, `TreeFormMap.vue` already recalculates and emits `(lat, lng, h3Index)`. There is zero reason to force clients editing a tree to download and parse 183 kB of spatial indexing code.
- **Current Code Snippet (`resources/js/pages/trees/Edit.vue:3, 37-44`):**
```typescript
3: import * as h3 from 'h3-js';
...
37: const initialLat = props.tree.location?.coordinates[1];
38: const initialLng = props.tree.location?.coordinates[0];
39: const initialH3 = initialLat && initialLng ? h3.latLngToCell(initialLat, initialLng, 8) : '';
40: 
41: const latitude = ref<number | null>(initialLat ?? null);
42: const longitude = ref<number | null>(initialLng ?? null);
43: const h3Index8 = ref<string>(initialH3);
```
- **Proposed Refactored Code Snippet (`resources/js/pages/trees/Edit.vue`):**
```typescript
// Remove: import * as h3 from 'h3-js';
// Add h3_index_8 to Tree type:
type Tree = {
    id: string;
    specie: string | null;
    trunk_width: number;
    height: number | null;
    status: string;
    location: { type: string; coordinates: [number, number] } | null;
    h3_index_8?: string | null;
};

const initialLat = props.tree.location?.coordinates[1];
const initialLng = props.tree.location?.coordinates[0];

const latitude = ref<number | null>(initialLat ?? null);
const longitude = ref<number | null>(initialLng ?? null);
const h3Index8 = ref<string>(props.tree.h3_index_8 ?? '');
```

---

### PERF-04: Deep Reactive Proxying of Leaflet Class Instances and Marker Listener Leakage
- **File & Lines:** `resources/js/components/TreeMap.vue:85, 170-194, 364-369`
- **Severity:** High
- **Description:**  
  In `processBackendTrees`, raw tree records are transformed into custom objects containing `L.divIcon(...)` instances and stored in `fetchedTrees = ref<Tree[]>([])`. Storing complex 3rd-party class instances (like Leaflet icons and layers) inside a Vue `ref` causes Vue 3 to recursively wrap all internal Leaflet properties in deep reactive `Proxy` objects, degrading render speeds as tree counts scale.  
  In addition, line 368 registers `@ready="(marker: any) => onMarkerReady(marker, tree)"`, where `onMarkerReady` imperatively calls `marker.on('click', () => onTreeClick(tree))`. On map viewport reloads or tree filtering, new DOM event listeners are bound without removing stale listeners from replaced markers, leaking memory.
- **Current Code Snippet (`resources/js/components/TreeMap.vue:170-194, 364-369`):**
```typescript
170: function processBackendTrees(rawTrees: BackendTree[]): Tree[] {
171:     return rawTrees.map((tree) => {
172:         const baseSize = Math.sqrt(tree.trunk_width) * 4;
173:         const visualSize = Math.min(45, Math.max(20, baseSize));
174: 
175:         return {
176:             id: tree.id,
177:             specie: tree.specie || 'Unknown species',
178:             trunk_width: tree.trunk_width,
179:             height: tree.height,
180:             status: normalizeStatus(tree.status),
181:             created_at: tree.created_at,
182:             coords: [
183:                 tree.location.coordinates[1],
184:                 tree.location.coordinates[0],
185:             ],
186:             icon: L.divIcon({
187:                 className: 'custom-tree-div-icon',
188:                 html: getTreeSVG(tree.trunk_width),
189:                 iconSize: [visualSize, visualSize],
190:                 iconAnchor: [visualSize / 2, visualSize / 2],
191:             }),
192:         };
193:     });
194: }
...
364:             <l-marker
365:                 v-for="tree in visibleTrees"
366:                 :key="tree.id"
367:                 :lat-lng="tree.coords"
368:                 :icon="tree.icon"
369:                 @ready="(marker: any) => onMarkerReady(marker, tree)"
370:             />
```
- **Proposed Refactored Code Snippet (`resources/js/components/TreeMap.vue`):**
```typescript
import { computed, markRaw, onBeforeUnmount, ref, shallowRef, watch } from 'vue';

// Use shallowRef to avoid deep reactive Proxy overhead on marker data:
const fetchedTrees = shallowRef<Tree[]>([]);

function processBackendTrees(rawTrees: BackendTree[]): Tree[] {
    return rawTrees.map((tree) => {
        const baseSize = Math.sqrt(tree.trunk_width) * 4;
        const visualSize = Math.min(45, Math.max(20, baseSize));

        return {
            id: tree.id,
            specie: tree.specie || 'Unknown species',
            trunk_width: tree.trunk_width,
            height: tree.height,
            status: normalizeStatus(tree.status),
            created_at: tree.created_at,
            coords: [
                tree.location.coordinates[1],
                tree.location.coordinates[0],
            ],
            icon: markRaw(L.divIcon({
                className: 'custom-tree-div-icon',
                html: getTreeSVG(tree.trunk_width),
                iconSize: [visualSize, visualSize],
                iconAnchor: [visualSize / 2, visualSize / 2],
            })),
        };
    });
}
```
And in template:
```vue
<l-marker
    v-for="tree in visibleTrees"
    :key="tree.id"
    :lat-lng="tree.coords"
    :icon="tree.icon"
    @click="onTreeClick(tree)"
/>
```

---

### PERF-05: Main-Thread CPU Overhead Computing Debug Polygon Boundaries in Production
- **File & Lines:** `resources/js/components/TreeMap.vue:224-227, 352-361`
- **Severity:** Medium
- **Description:**  
  On every single map pan and zoom event in `updateVisibleZones`, `h3Cells.value` is populated via:  
  `h3Cells.value = cells.map((cell) => ({ id: cell, boundary: h3.cellToBoundary(cell) }));`  
  Computing spherical polygon boundaries for up to 30 H3 cells on every map move consumes CPU cycles on the main thread. However, `h3Cells` is exclusively used for debug polygon rendering under `v-if="isDev"`, and `isDev` is hardcoded to `false` (`const isDev = false;`). In production, these calculations are completely thrown away.
- **Current Code Snippet (`resources/js/components/TreeMap.vue:222-227`):**
```typescript
222:     const cells = h3.polygonToCells(boundingBox, res);
223: 
224:     h3Cells.value = cells.map((cell) => ({
225:         id: cell,
226:         boundary: h3.cellToBoundary(cell),
227:     }));
```
- **Proposed Refactored Code Snippet (`resources/js/components/TreeMap.vue`):**
```typescript
    const cells = h3.polygonToCells(boundingBox, res);

    if (isDev) {
        h3Cells.value = cells.map((cell) => ({
            id: cell,
            boundary: h3.cellToBoundary(cell),
        }));
    }
```

---

### PERF-06: Omission of Inertia v3 `<Link prefetch>` on Main and Settings Navigation
- **File & Lines:** `resources/js/components/NavMain.vue:30-33` & `resources/js/layouts/settings/Layout.vue:54-57`
- **Severity:** Medium
- **Description:**  
  Inertia v3 introduces declarative prefetching on `<Link prefetch>`, preloading page props and assets when a user hovers over a link or when the link enters the viewport. Neither the main application sidebar navigation (`NavMain.vue`) nor the settings navigation (`Layout.vue`) enables `prefetch`. As a result, every navigation between Dashboard, Trees, Profile, Security, and Appearance incurs full server network latency before rendering starts.
- **Current Code Snippet (`resources/js/components/NavMain.vue:30-33`):**
```vue
30:                     <Link :href="item.href">
31:                         <component :is="item.icon" />
32:                         <span>{{ item.title }}</span>
33:                     </Link>
```
- **Proposed Refactored Code Snippet (`resources/js/components/NavMain.vue`):**
```vue
                    <Link :href="item.href" prefetch>
                        <component :is="item.icon" />
                        <span>{{ item.title }}</span>
                    </Link>
```

---

### PERF-07: Unscoped Page Reload after Passkey Registration
- **File & Lines:** `resources/js/components/ManagePasskeys.vue:27-29`
- **Severity:** Low
- **Description:**  
  When a passkey registration completes in `ManagePasskeys.vue`, `handleRegisterSuccess` invokes `router.reload()`. A bare `router.reload()` re-fetches all props on the `settings/Security` page, including password rules, two-factor state, and confirmation checks. Using partial reload `router.reload({ only: ['passkeys'] })` prevents redundant database queries and reduces network payload to only the updated passkey list.
- **Current Code Snippet (`resources/js/components/ManagePasskeys.vue:27-29`):**
```typescript
27: const handleRegisterSuccess = () => {
28:     router.reload();
29: };
```
- **Proposed Refactored Code Snippet (`resources/js/components/ManagePasskeys.vue`):**
```typescript
const handleRegisterSuccess = () => {
    router.reload({ only: ['passkeys'], preserveScroll: true });
};
```

---

### PERF-08: Unused Heavy HTTP Client `axios` Left in Production Dependencies
- **File & Lines:** `package.json:49`
- **Severity:** Low
- **Description:**  
  `axios: "^1.17.0"` is listed under `dependencies` in `package.json`. In Inertia v3, Axios has been completely removed in favor of native fetch and Inertia's built-in XHR client (`useHttp`, `router`). A full-codebase grep confirms `axios` is not imported or referenced anywhere in `resources/js`. Keeping it increases `node_modules` weight and risks accidental usage that bypasses Inertia middleware/CSRF handling.
- **Current Code Snippet (`package.json:48-52`):**
```json
48:         "@vueuse/core": "^12.8.2",
49:         "axios": "^1.17.0",
50:         "class-variance-authority": "^0.7.1",
51:         "clsx": "^2.1.1",
52:         "h3-js": "^4.4.0",
```
- **Proposed Refactored Code Snippet (`package.json`):**
```json
        "@vueuse/core": "^12.8.2",
        "class-variance-authority": "^0.7.1",
        "clsx": "^2.1.1",
        "h3-js": "^4.4.0",
```

---

### PERF-09: Redundant External Blocking CDN Stylesheet Injected in Welcome Template
- **File & Lines:** `resources/js/pages/Welcome.vue:20-23`
- **Severity:** Low
- **Description:**  
  `Welcome.vue` injects an external stylesheet from `https://rsms.me/inter/inter.css` into document `<Head>`:  
  `<link rel="stylesheet" href="https://rsms.me/inter/inter.css" />`  
  However, this project's typography is standardized on Bunny Fonts' `Instrument Sans` via `laravel-vite-plugin` and `resources/css/app.css`. Loading an external CSS file from an external origin adds render-blocking network latency on the landing page for a font that is not part of the design system.
- **Current Code Snippet (`resources/js/pages/Welcome.vue:19-23`):**
```vue
19: <template>
20:     <Head title="Yito">
21:         <link rel="preconnect" href="https://rsms.me/" />
22:         <link rel="stylesheet" href="https://rsms.me/inter/inter.css" />
23:     </Head>
```
- **Proposed Refactored Code Snippet (`resources/js/pages/Welcome.vue`):**
```vue
<template>
    <div class="h-screen w-screen overflow-hidden">
        <Head title="Yito" />
        <TreeMap
            :species-options="speciesOptions"
            :trees-from-backend="treesFromBackend"
        />
    </div>
</template>
```

---

# ## Architecture

### ARCH-01: Broken Vitest Test Suite (100% Failure) from Incomplete `@inertiajs/vue3` Mock
- **File & Lines:** `resources/js/components/__tests__/TreeMap.test.ts:60-65`
- **Severity:** Critical
- **Description:**  
  Running `npm run test:unit` crashes with 22 failed tests out of 22:  
  `Error: [vitest] No "usePage" export is defined on the "@inertiajs/vue3" mock. Did you forget to return it from "vi.mock"?`  
  When `usePage()` and `Link` were introduced to `TreeMap.vue` to check authentication for tree actions, the mock definition for `@inertiajs/vue3` in `TreeMap.test.ts` was not updated to export `usePage` or `Link`. This completely breaks continuous integration and test verification for the frontend.
- **Current Code Snippet (`resources/js/components/__tests__/TreeMap.test.ts:60-65`):**
```typescript
60: vi.mock('@inertiajs/vue3', () => ({
61:     router: {
62:         reload: mockReload,
63:         cancelAll: mockCancelAll,
64:     },
65: }));
```
- **Proposed Refactored Code Snippet (`resources/js/components/__tests__/TreeMap.test.ts`):**
```typescript
vi.mock('@inertiajs/vue3', () => ({
    router: {
        reload: mockReload,
        cancelAll: mockCancelAll,
    },
    usePage: vi.fn(() => ({
        props: {
            auth: {
                user: null,
            },
        },
    })),
    Link: {
        template: '<a><slot /></a>',
    },
}));
```

---

### ARCH-02: Errant Node Chunk Import Causing TypeScript Compilation Failure
- **File & Lines:** `resources/js/components/TreeMap.vue:15`
- **Severity:** Critical
- **Description:**  
  Running `npm run types:check` (`vue-tsc --noEmit`) fails with:  
  `resources/js/components/TreeMap.vue(15,19): error TS2307: Cannot find module 'vite/dist/node/chunks/moduleRunnerTransport' or its corresponding type declarations.`  
  Running `npm run lint:check` also flags:  
  `TreeMap.vue:15:10 error 'i' is defined but never used @typescript-eslint/no-unused-vars`  
  Line 15 contains an accidental IDE auto-import importing from internal Vite server code. This blocks strict TypeScript compilation in CI pipelines.
- **Current Code Snippet (`resources/js/components/TreeMap.vue:12-16`):**
```typescript
12: import * as h3 from 'h3-js';
13: import L from 'leaflet';
14: import 'leaflet/dist/leaflet.css';
15: import { i } from 'vite/dist/node/chunks/moduleRunnerTransport';
16: import { computed, onBeforeUnmount, ref, watch } from 'vue';
```
- **Proposed Refactored Code Snippet (`resources/js/components/TreeMap.vue`):**
```typescript
import * as h3 from 'h3-js';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
```

---

### ARCH-03: Systematic Multi-Root Template Elements Violating Inertia + Vue Rule
- **File & Lines:**  
  - `resources/js/pages/settings/Security.vue:34-119` (5 root elements: `<Head>`, `<h1>`, `<div>`, `<ManageTwoFactor>`, `<ManagePasskeys>`)  
  - `resources/js/pages/settings/Appearance.vue:19-32` (3 root elements: `<Head>`, `<h1>`, `<div>`)  
  - `resources/js/pages/settings/Profile.vue:30-46` (3 root elements: `<Head>`, `<h1>`, `<div>`)  
  - `resources/js/pages/auth/Login.vue:29-46` (4 root elements: `<Head>`, `<div>`, `<PasskeyVerify>`, `<Form>`)  
  - `resources/js/pages/auth/ConfirmPassword.vue:24-69` (3 root elements: `<Head>`, `<PasskeyVerify>`, `<Form>`)  
  - `resources/js/components/AppLogo.vue:5-16` (2 root elements: `<div>`, `<div>`)  
  - `resources/js/components/UserInfo.vue:24-38` (2 root elements: `<Avatar>`, `<div>`)  
  - `resources/js/components/AppSidebar.vue:47-71` (2 root elements: `<Sidebar>`, `<slot />`)
- **Severity:** High
- **Description:**  
  The foundational guidelines for Inertia + Vue (`AGENTS.md`) mandate: *"Vue components must have a single root element."* Multiple pages and components place sibling elements (such as `<Head>`, screen-reader `<h1>`, or sub-forms) directly under `<template>` as top-level fragments. In Inertia, page components rendered into the router layout wrapper must have a single root element so that attribute inheritance, CSS transitions, and persistent layout slot injections function reliably without Vue DOM patch warnings.
- **Current Code Snippet (`resources/js/pages/settings/Security.vue:34-40, 108-119`):**
```vue
34: <template>
35:     <Head title="Security settings" />
36: 
37:     <h1 class="sr-only">Security settings</h1>
38: 
39:     <div class="space-y-6">
...
107:     </div>
108: 
109:     <ManageTwoFactor
110:         :canManageTwoFactor="canManageTwoFactor"
111:         :requiresConfirmation="requiresConfirmation"
112:         :twoFactorEnabled="twoFactorEnabled"
113:     />
114: 
115:     <ManagePasskeys
116:         :canManagePasskeys="canManagePasskeys"
117:         :passkeys="passkeys"
118:     />
119: </template>
```
- **Proposed Refactored Code Snippet (`resources/js/pages/settings/Security.vue`):**
```vue
<template>
    <div class="space-y-10">
        <Head title="Security settings" />
        <h1 class="sr-only">Security settings</h1>

        <div class="space-y-6">
            <Heading
                variant="small"
                title="Update password"
                description="Ensure your account is using a long, random password to stay secure"
            />
            <Form
                v-bind="SecurityController.update.form()"
                :options="{ preserveScroll: true }"
                reset-on-success
                :reset-on-error="['password', 'password_confirmation', 'current_password']"
                class="space-y-6"
                v-slot="{ errors, processing }"
            >
                <!-- form fields -->
            </Form>
        </div>

        <ManageTwoFactor
            :canManageTwoFactor="canManageTwoFactor"
            :requiresConfirmation="requiresConfirmation"
            :twoFactorEnabled="twoFactorEnabled"
        />

        <ManagePasskeys
            :canManagePasskeys="canManagePasskeys"
            :passkeys="passkeys"
        />
    </div>
</template>
```

---

### ARCH-04: Defective Layout Architecture: `defineOptions({ layout: {...} })` Instead of Inertia v3 `setLayoutProps()`
- **File & Lines:**  
  - `resources/js/pages/auth/Login.vue:16-21`  
  - `resources/js/pages/auth/Register.vue:17-22`  
  - `resources/js/pages/auth/ForgotPassword.vue:12-17`  
  - `resources/js/pages/auth/ResetPassword.vue:12-17`  
  - `resources/js/pages/auth/VerifyEmail.vue:9-15`  
  - `resources/js/pages/auth/ConfirmPassword.vue:15-21`  
  - `resources/js/pages/Dashboard.vue:6-15`  
  - `resources/js/pages/settings/Appearance.vue:7-16`  
  - `resources/js/pages/settings/Profile.vue:15-24`  
  - `resources/js/pages/settings/Security.vue:22-31`
- **Severity:** High
- **Description:**  
  Across 10 pages, developers attempted to configure layout titles, descriptions, and breadcrumbs using `defineOptions({ layout: { ... } })`. However, in Inertia.js, the `layout` option defines the layout *component* (or array of layout components), NOT layout props. Because layouts are already centrally resolved in `resources/js/app.ts`, assigning an object `{ title: '...', description: '...' }` to `defineOptions({ layout: ... })` is invalid. The layout components (`AuthSimpleLayout.vue`, `AppSidebarHeader.vue`) never receive these properties as props, leaving layout headers empty or misconfigured. In Inertia v3, the official mechanism for passing data to persistent layouts is `setLayoutProps()`.
- **Current Code Snippet (`resources/js/pages/auth/Login.vue:16-21`):**
```typescript
16: defineOptions({
17:     layout: {
18:         title: 'Log in to your account',
19:         description: 'Enter your email and password below to log in',
20:     },
21: });
```
- **Proposed Refactored Code Snippet (`resources/js/pages/auth/Login.vue`):**
```typescript
import { setLayoutProps } from '@inertiajs/vue3';

setLayoutProps({
    title: 'Log in to your account',
    description: 'Enter your email and password below to log in',
});
```

---

### ARCH-05: Widespread Hardcoded URLs and Form Actions Bypassing Laravel Wayfinder
- **File & Lines:**  
  - `resources/js/pages/trees/Create.vue:43, 49`  
  - `resources/js/pages/trees/Edit.vue:58, 64`  
  - `resources/js/pages/trees/Index.vue:61, 91, 120, 123, 128`  
  - `resources/js/pages/trees/Show.vue:62, 65, 113`  
  - `resources/js/components/TreeMap.vue:505`  
  - `resources/js/components/AppSidebar.vue:28`
- **Severity:** Medium
- **Description:**  
  Laravel Wayfinder (`@laravel/vite-plugin-wayfinder`) is installed and configured with `formVariants: true`, auto-generating full TypeScript types and form helpers in `resources/js/actions/App/Http/Controllers/TreeController.ts`. Despite this, every tree-related page hardcodes raw URL strings:  
  - `href="/trees"` and `href="/trees/create"`  
  - `:href="`/trees/${tree.id}`"` and `:href="`/trees/${tree.id}/edit`"`  
  - `action="/trees"` and `:action="`/trees/${tree.id}`"`  
  This destroys type-safety, bypasses compile-time parameter validation, and causes silent runtime 404s if backend routes are refactored.
- **Current Code Snippet (`resources/js/pages/trees/Create.vue:43, 49`):**
```vue
43:             <Link href="/trees" class="text-sm text-gray-600 hover:text-gray-900">
...
49:             <Form action="/trees" method="post" #default="{ errors, processing }">
```
- **Proposed Refactored Code Snippet (`resources/js/pages/trees/Create.vue`):**
```vue
<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { index, store } from '@/actions/App/Http/Controllers/TreeController';
...
</script>

<template>
    <div class="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
        <Head title="Create Tree" />
        <div class="flex items-center justify-between">
            <h1 class="text-2xl font-bold">Create Tree</h1>
            <Link :href="index.url()" class="text-sm text-gray-600 hover:text-gray-900">
                Back to Trees
            </Link>
        </div>

        <div class="max-w-2xl rounded-lg border bg-white p-6 shadow">
            <Form v-bind="store.form()" #default="{ errors, processing }">
```

---

### ARCH-06: Method Mismatch on Logout Action Triggering HTTP 405 Errors
- **File & Lines:** `resources/js/components/UserMenuContent.vue:43-53` & `resources/js/pages/auth/VerifyEmail.vue:43-45`
- **Severity:** High
- **Description:**  
  Laravel Fortify strictly registers `/logout` as a `POST` route (`vendor/laravel/fortify/routes/routes.php`). In `UserMenuContent.vue:43-53`, the logout button is coded as:  
  `<Link class="..." :href="logout()" @click="handleLogout" as="button" data-test="logout-button">Log out</Link>`  
  `logout()` returns `{ url: '/logout', method: 'post' }`. However, `<Link>` does NOT automatically extract the HTTP method when an object is bound to `:href`; it defaults to `GET`. Consequently, clicking "Log out" sends an HTTP GET request to `/logout`, resulting in an immediate `405 Method Not Allowed` error. The exact same defect is present on line 43 of `VerifyEmail.vue`.
- **Current Code Snippet (`resources/js/components/UserMenuContent.vue:42-53`):**
```vue
42:     <DropdownMenuItem :as-child="true">
43:         <Link
44:             class="block w-full cursor-pointer"
45:             :href="logout()"
46:             @click="handleLogout"
47:             as="button"
48:             data-test="logout-button"
49:         >
50:             <LogOut class="mr-2 h-4 w-4" />
51:             Log out
52:         </Link>
53:     </DropdownMenuItem>
```
- **Proposed Refactored Code Snippet (`resources/js/components/UserMenuContent.vue`):**
```vue
    <DropdownMenuItem :as-child="true">
        <Link
            class="block w-full cursor-pointer"
            v-bind="logout()"
            as="button"
            data-test="logout-button"
        >
            <LogOut class="mr-2 h-4 w-4" />
            Log out
        </Link>
    </DropdownMenuItem>
```

---

### ARCH-07: Global CSS Pollution Leaking `body { overflow: hidden }` in `TreeMap.vue`
- **File & Lines:** `resources/js/components/TreeMap.vue:579-584`
- **Severity:** Medium
- **Description:**  
  `TreeMap.vue` includes an unscoped `<style>` tag containing:  
  `body { margin: 0; padding: 0; overflow: hidden; }`  
  In a single-page application, any `<style>` injected when navigating to the welcome/map page remains in the browser document `<head>`. This prevents scrolling across all other application views (`/trees`, `/settings/profile`, `/dashboard`), breaking layout functionality for the rest of the user session.
- **Current Code Snippet (`resources/js/components/TreeMap.vue:579-584`):**
```css
579: <style>
580: body {
581:     margin: 0;
582:     padding: 0;
583:     overflow: hidden;
584: }
```
- **Proposed Refactored Code Snippet (`resources/js/components/TreeMap.vue`):**
```vue
<!-- Remove unscoped <style> block completely; apply styling directly to the wrapper element using Tailwind: -->
<template>
    <div class="relative h-screen w-screen overflow-hidden">
        ...
    </div>
</template>

<style scoped>
/* Only map-specific third-party Leaflet overrides if needed */
:deep(.custom-tree-div-icon) {
    background: transparent !important;
    border: none !important;
}
</style>
```

---

### ARCH-08: Vue Linting Violation: Combining `v-if` with `v-for` on Same Element
- **File & Lines:** `resources/js/components/TreeMap.vue:352-361`
- **Severity:** Medium
- **Description:**  
  `TreeMap.vue:352-361` pairs `v-if="isDev"` and `v-for="cell in h3Cells"` on `<l-polygon>`. ESLint explicitly fails with:  
  `vue/no-use-v-if-with-v-for: This 'v-if' should be moved to the wrapper element`.  
  In Vue 3, `v-if` has higher priority than `v-for`, meaning the condition cannot access loop variables and is evaluated on every iteration.
- **Current Code Snippet (`resources/js/components/TreeMap.vue:351-361`):**
```vue
351:             <l-polygon
352:                 v-if="isDev"
353:                 v-for="cell in h3Cells"
354:                 :key="cell.id"
355:                 :lat-lngs="cell.boundary"
356:                 :color="'#94a3b8'"
357:                 :weight="1"
358:                 :fillOpacity="0.05"
359:                 :fillColor="'#cbd5e1'"
360:                 :dashArray="'4'"
361:             />
```
- **Proposed Refactored Code Snippet (`resources/js/components/TreeMap.vue`):**
```vue
            <template v-if="isDev">
                <l-polygon
                    v-for="cell in h3Cells"
                    :key="cell.id"
                    :lat-lngs="cell.boundary"
                    :color="'#94a3b8'"
                    :weight="1"
                    :fillOpacity="0.05"
                    :fillColor="'#cbd5e1'"
                    :dashArray="'4'"
                />
            </template>
```

---

### ARCH-09: Unstable Index-Based Keys in `v-for` Render Loops
- **File & Lines:**  
  - `resources/js/components/Breadcrumbs.vue:23`  
  - `resources/js/components/AlertError.vue:24`  
  - `resources/js/components/TwoFactorRecoveryCodes.vue:107`  
  - `resources/js/components/AppHeader.vue:160-162`
- **Severity:** Low
- **Description:**  
  Using array index as `:key` (`:key="index"`) in Vue loops causes Vue's virtual DOM reconciliation algorithm to reuse element instances based on index position rather than item identity. When items are inserted, deleted, or reordered (such as form validation error messages or breadcrumbs), DOM state, transitions, and input associations become corrupted.
- **Current Code Snippet (`resources/js/components/Breadcrumbs.vue:22-24`):**
```vue
22:         <BreadcrumbList>
23:             <template v-for="(item, index) in breadcrumbs" :key="index">
24:                 <BreadcrumbItem>
```
- **Proposed Refactored Code Snippet (`resources/js/components/Breadcrumbs.vue`):**
```vue
        <BreadcrumbList>
            <template v-for="(item, index) in breadcrumbs" :key="item.href || item.title">
                <BreadcrumbItem>
```

---

### ARCH-10: React/JSX `htmlFor` Syntax Defect in Vue Template
- **File & Lines:** `resources/js/pages/auth/ConfirmPassword.vue:44`
- **Severity:** Low
- **Description:**  
  In `ConfirmPassword.vue:44`, the label for the password input is written as `<Label htmlFor="password">Password</Label>`. `htmlFor` is React/JSX syntax. In Vue, this attribute renders literally into the DOM as `htmlfor="password"`, failing to bind to `<input id="password">`. As a result, clicking the label fails to focus the password field, violating web accessibility (a11y) standards.
- **Current Code Snippet (`resources/js/pages/auth/ConfirmPassword.vue:43-45`):**
```vue
43:             <div class="grid gap-2">
44:                 <Label htmlFor="password">Password</Label>
45:                 <PasswordInput
```
- **Proposed Refactored Code Snippet (`resources/js/pages/auth/ConfirmPassword.vue`):**
```vue
            <div class="grid gap-2">
                <Label for="password">Password</Label>
                <PasswordInput
```

---

### ARCH-11: Missing Leaflet Event Listener Cleanup in `TreeFormMap.vue`
- **File & Lines:** `resources/js/components/TreeFormMap.vue:111-121`
- **Severity:** Medium
- **Description:**  
  `onMapReady` attaches an event listener directly to the underlying Leaflet map instance:  
  `leafletMap.on('click', onMapClick);`  
  However, `TreeFormMap.vue` does not implement `onBeforeUnmount` to remove the listener or destroy the map reference. In an SPA where users navigate frequently to and from tree creation and edit pages, orphaned Leaflet map instances and callbacks remain in memory.
- **Current Code Snippet (`resources/js/components/TreeFormMap.vue:111-121`):**
```typescript
111: function onMapReady(leafletMap: LeafletMap): void {
112:     leafletMap.on('click', onMapClick);
113: 
114:     if (props.initialLat && props.initialLng) {
115:         selectedLocation.value = [props.initialLat, props.initialLng];
116:         center.value = [props.initialLat, props.initialLng];
117:         leafletMap.setView([props.initialLat, props.initialLng], 18);
118:     } else {
119:         requestUserLocation();
120:     }
121: }
```
- **Proposed Refactored Code Snippet (`resources/js/components/TreeFormMap.vue`):**
```typescript
import { onBeforeUnmount, ref, watch } from 'vue';

let activeLeafletMap: LeafletMap | null = null;

function onMapReady(leafletMap: LeafletMap): void {
    activeLeafletMap = leafletMap;
    leafletMap.on('click', onMapClick);

    if (props.initialLat && props.initialLng) {
        selectedLocation.value = [props.initialLat, props.initialLng];
        center.value = [props.initialLat, props.initialLng];
        leafletMap.setView([props.initialLat, props.initialLng], 18);
    } else {
        requestUserLocation();
    }
}

onBeforeUnmount(() => {
    if (activeLeafletMap) {
        activeLeafletMap.on('click', () => {}); // or activeLeafletMap.off('click', onMapClick)
        activeLeafletMap = null;
    }
});
```

---

### ARCH-12: Blanket `any` Ambient Declaration Disabling Leaflet Type Checking
- **File & Lines:** `resources/js/types/leaflet.d.ts:1-5` & `package.json:17-41`
- **Severity:** Low
- **Description:**  
  The project includes `resources/js/types/leaflet.d.ts` with:  
  `declare module 'leaflet' { const L: any; export default L; }`  
  Because `@types/leaflet` was not added to `devDependencies` in `package.json`, this ambient stub was created to silence compiler errors. It completely turns off TypeScript static analysis for Leaflet, resulting in pervasive `(marker: any)` casts and handcrafted fragile mock types in tests and components.
- **Current Code Snippet (`resources/js/types/leaflet.d.ts:1-5`):**
```typescript
1: declare module 'leaflet' {
2:     const L: any;
3:     export default L;
4: }
```
- **Proposed Refactored Code Snippet:**
1. Install `@types/leaflet` in `devDependencies`:
```json
"devDependencies": {
    "@types/leaflet": "^1.9.16",
```
2. Delete `resources/js/types/leaflet.d.ts`.

---

### ARCH-13: Invalid `as="button"` Attribute on Inertia `<Form>` and Missing Loading Feedback
- **File & Lines:** `resources/js/pages/trees/Index.vue:126-135` & `resources/js/pages/trees/Show.vue:112-121`
- **Severity:** Medium
- **Description:**  
  In `Index.vue` and `Show.vue`, tree deletion is rendered with:  
  `<Form v-if="tree.deletable" :action="`/trees/${tree.id}`" method="delete" as="button" ...>Delete</Form>`  
  The Inertia v3 `<Form>` component does NOT support an `as` prop; it always renders a `<form>` HTML element. Passing `as="button"` renders `<form as="button">` with clickable text and no `<button type="submit">`. Furthermore, there is no `processing` state bound to disable the form while the DELETE request is in flight, allowing users to spam delete clicks and trigger duplicate requests.
- **Current Code Snippet (`resources/js/pages/trees/Index.vue:126-135`):**
```vue
126:                                 <Form
127:                                     v-if="tree.deletable"
128:                                     :action="`/trees/${tree.id}`"
129:                                     method="delete"
130:                                     as="button"
131:                                     @submit="confirmDelete"
132:                                     class="inline-flex items-center justify-center rounded-md bg-destructive px-3 py-1.5 text-sm font-medium text-white hover:bg-destructive/90"
133:                                 >
134:                                     Delete
135:                                 </Form>
```
- **Proposed Refactored Code Snippet (`resources/js/pages/trees/Index.vue`):**
```vue
<Form
    v-if="tree.deletable"
    v-bind="destroy.form(tree.id)"
    @submit="confirmDelete"
    #default="{ processing }"
>
    <Button
        variant="destructive"
        size="sm"
        type="submit"
        :disabled="processing"
    >
        {{ processing ? 'Deleting...' : 'Delete' }}
    </Button>
</Form>
```

---

### ARCH-14: Alpine.js Directive Injected into Vue Component Template
- **File & Lines:** `resources/js/components/TreeMap.vue:407`
- **Severity:** Low
- **Description:**  
  `TreeMap.vue:407` renders:  
  `<span class="logo-text">🌳 Yito CDMX <p x-text="isDev ? 'DEV' : 'No nooo'"></p> </span>`  
  `x-text` is an Alpine.js directive. In Vue 3, this has no reactive meaning and is rendered as an invalid HTML attribute on an empty paragraph tag.
- **Current Code Snippet (`resources/js/components/TreeMap.vue:407`):**
```vue
407:                     <span class="logo-text">🌳 Yito CDMX <p x-text="isDev ? 'DEV' : 'No nooo'"></p> </span>
```
- **Proposed Refactored Code Snippet (`resources/js/components/TreeMap.vue`):**
```vue
                    <span class="logo-text">🌳 Yito CDMX <span v-if="isDev" class="text-xs text-amber-500 font-bold ml-1">DEV</span></span>
```

---

### ARCH-15: Serializing Raw Eloquent User Model in Shared Inertia Middleware Props
- **File & Lines:** `app/Http/Middleware/HandleInertiaRequests.php:41-43`
- **Severity:** Medium
- **Description:**  
  In `HandleInertiaRequests::share()`, the authenticated user is shared via `'auth' => ['user' => $request->user()]`. This serializes the entire Eloquent model to JSON on every single Inertia navigation, exposing all model attributes (except `$hidden`) and timestamps, while failing to guarantee a typed shape matching `User` in `resources/js/types/index.ts`.
- **Current Code Snippet (`app/Http/Middleware/HandleInertiaRequests.php:41-43`):**
```php
41:             'auth' => [
42:                 'user' => $request->user(),
43:             ],
```
- **Proposed Refactored Code Snippet (`app/Http/Middleware/HandleInertiaRequests.php`):**
```php
            'auth' => [
                'user' => $request->user() ? [
                    'id' => $request->user()->id,
                    'name' => $request->user()->name,
                    'email' => $request->user()->email,
                    'avatar' => $request->user()->avatar ?? null,
                ] : null,
            ],
```

---

## Synthesis Table: Findings by Severity

| ID | Title | Category | Severity | File Reference |
|---|---|---|---|---|
| **ARCH-01** | Broken Vitest Unit Test Suite (100% Failure) from Incomplete Mock | Architecture | **Critical** | `resources/js/components/__tests__/TreeMap.test.ts:60-65` |
| **ARCH-02** | Errant Node Chunk Import Causing TypeScript Compilation Failure | Architecture | **Critical** | `resources/js/components/TreeMap.vue:15` |
| **PERF-01** | Dual Leaflet Library Bundling via Unaliased Vite Module Resolution | Performance | **High** | `vite.config.ts:10-34` |
| **PERF-02** | Native Anchor Navigation Bypassing Inertia SPA Engine | Performance | **High** | `resources/js/pages/trees/Index.vue:61` |
| **PERF-04** | Deep Reactive Proxying of Leaflet Icons and Marker Listener Leakage | Performance | **High** | `resources/js/components/TreeMap.vue:85, 170` |
| **ARCH-03** | Systematic Multi-Root Template Elements Violating Inertia Rule | Architecture | **High** | `resources/js/pages/settings/Security.vue:34` |
| **ARCH-04** | Defective Layout Architecture: `defineOptions` vs `setLayoutProps` | Architecture | **High** | `resources/js/pages/auth/Login.vue:16` |
| **ARCH-06** | Method Mismatch on Logout Action Triggering HTTP 405 Errors | Architecture | **High** | `resources/js/components/UserMenuContent.vue:43` |
| **PERF-03** | Wasteful 183 kB Spatial Index Library Bundle on Edit Page | Performance | **Medium** | `resources/js/pages/trees/Edit.vue:3` |
| **PERF-05** | Main-Thread CPU Overhead Computing Debug Polygon Boundaries | Performance | **Medium** | `resources/js/components/TreeMap.vue:224` |
| **PERF-06** | Omission of Inertia v3 `<Link prefetch>` on Main Navigation | Performance | **Medium** | `resources/js/components/NavMain.vue:30` |
| **ARCH-05** | Widespread Hardcoded URLs Bypassing Laravel Wayfinder | Architecture | **Medium** | `resources/js/pages/trees/Create.vue:43` |
| **ARCH-07** | Global CSS Pollution Leaking `body { overflow: hidden }` | Architecture | **Medium** | `resources/js/components/TreeMap.vue:579` |
| **ARCH-08** | Vue Linting Violation: Combining `v-if` with `v-for` | Architecture | **Medium** | `resources/js/components/TreeMap.vue:352` |
| **ARCH-11** | Missing Leaflet Event Listener Cleanup in `TreeFormMap.vue` | Architecture | **Medium** | `resources/js/components/TreeFormMap.vue:111` |
| **ARCH-13** | Invalid `as="button"` Attribute on `<Form>` and Missing Loading | Architecture | **Medium** | `resources/js/pages/trees/Index.vue:126` |
| **ARCH-15** | Serializing Raw Eloquent User Model in Shared Middleware Props | Architecture | **Medium** | `app/Http/Middleware/HandleInertiaRequests.php:41` |
| **PERF-07** | Unscoped Page Reload after Passkey Registration | Performance | **Low** | `resources/js/components/ManagePasskeys.vue:27` |
| **PERF-08** | Unused Heavy HTTP Client `axios` in Production Dependencies | Performance | **Low** | `package.json:49` |
| **PERF-09** | Redundant External Blocking CDN Stylesheet on Welcome Page | Performance | **Low** | `resources/js/pages/Welcome.vue:20` |
| **ARCH-09** | Unstable Index-Based Keys in `v-for` Render Loops | Architecture | **Low** | `resources/js/components/Breadcrumbs.vue:23` |
| **ARCH-10** | React/JSX `htmlFor` Syntax Defect in Vue Template | Architecture | **Low** | `resources/js/pages/auth/ConfirmPassword.vue:44` |
| **ARCH-12** | Blanket `any` Ambient Declaration Disabling Leaflet Typing | Architecture | **Low** | `resources/js/types/leaflet.d.ts:1` |
| **ARCH-14** | Alpine.js Directive Injected into Vue Component Template | Architecture | **Low** | `resources/js/components/TreeMap.vue:407` |
