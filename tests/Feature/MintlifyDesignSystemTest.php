<?php

use App\Models\Tree;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;

/*
|--------------------------------------------------------------------------
| Mintlify Design System Opaque-Box Test Suite (Tiers 1 - 4)
|--------------------------------------------------------------------------
|
| Authoritative specifications:
| - ORIGINAL_REQUEST.md (Requirements R1, R2, R3)
| - DESIGN.md (Mintlify Design System Token and Component Specs)
| - TEST_INFRA.md & PROJECT.md (Feature Mapping and Acceptance Criteria)
|
*/

describe('Tier 1: Styling Configuration & Design Tokens (R1)', function () {
    test('tailwind config exists in project root', function () {
        $tailwindConfigPath = base_path('tailwind.config.js');

        expect(File::exists($tailwindConfigPath))->toBeTrue();
    });

    test('tailwind config explicitly defines mintlify brand color tokens', function () {
        $tailwindConfigPath = base_path('tailwind.config.js');
        expect(File::exists($tailwindConfigPath))->toBeTrue();

        $configContent = File::get($tailwindConfigPath);

        // Core Brand Tokens from DESIGN.md (lines 6-39)
        expect($configContent)
            ->toContain('#00d4a4')
            ->toContain('#0a0a0a')
            ->toContain('brand-green')
            ->toContain('primary')
            ->toContain('#00b48a')
            ->toContain('#7cebcb')
            ->toContain('#e5e5e5')
            ->toContain('#5a5a5c')
            ->toContain('#f7f7f7');
    });

    test('tailwind config explicitly defines Inter and Geist Mono font families with fallbacks', function () {
        $tailwindConfigPath = base_path('tailwind.config.js');
        expect(File::exists($tailwindConfigPath))->toBeTrue();

        $configContent = File::get($tailwindConfigPath);

        // Typography specs from DESIGN.md (lines 510-515)
        expect($configContent)
            ->toContain('Inter')
            ->toContain('Geist Mono')
            ->toContain('sans-serif')
            ->toContain('monospace');
    });

    test('tailwind config configures class-based dark mode', function () {
        $tailwindConfigPath = base_path('tailwind.config.js');
        expect(File::exists($tailwindConfigPath))->toBeTrue();

        $configContent = File::get($tailwindConfigPath);

        expect($configContent)->toContain("darkMode: ['class']");
    });

    test('app.css declares mintlify tokens in theme definition', function () {
        $cssPath = resource_path('css/app.css');
        expect(File::exists($cssPath))->toBeTrue();

        $cssContent = File::get($cssPath);

        // Verify tokens in Tailwind v4 theme block
        expect($cssContent)
            ->toContain('#00d4a4')
            ->toContain('#0a0a0a')
            ->toContain('Inter')
            ->toContain('Geist Mono')
            ->toContain('--radius-full: 9999px')
            ->toContain('--spacing-xxl: 32px');
    });

    test('html entry point includes Inter and Geist Mono font references', function () {
        $bladePath = resource_path('views/app.blade.php');
        expect(File::exists($bladePath))->toBeTrue();

        $bladeContent = File::get($bladePath);

        expect(strtolower($bladeContent))
            ->toContain('inter')
            ->toContain('geist-mono');
    });
});

describe('Tier 2: Base UI Component Primitives (R2)', function () {
    test('button primitive defines pill shape and standard 40px height', function () {
        $buttonVariantsPath = resource_path('js/components/ui/button/index.ts');
        expect(File::exists($buttonVariantsPath))->toBeTrue();

        $buttonContent = File::get($buttonVariantsPath);

        // DESIGN.md: button-primary uses rounded.full (9999px) and standard height 40px (h-10)
        expect($buttonContent)
            ->toContain('rounded-full')
            ->toContain('h-10');
    });

    test('button primitive defines mint focus ring and accent variant', function () {
        $buttonVariantsPath = resource_path('js/components/ui/button/index.ts');
        expect(File::exists($buttonVariantsPath))->toBeTrue();

        $buttonContent = File::get($buttonVariantsPath);

        // DESIGN.md: focus ring uses mint green, and button-accent-green exists
        $hasMintFocus = str_contains($buttonContent, 'brand-green') || str_contains($buttonContent, '#00d4a4');
        expect($hasMintFocus)->toBeTrue();
        expect($buttonContent)->toContain('accent');
    });

    test('card primitive is flat level-0 without drop-shadow and has hairline border', function () {
        $cardPath = resource_path('js/components/ui/card/Card.vue');
        expect(File::exists($cardPath))->toBeTrue();

        $cardContent = File::get($cardPath);

        // DESIGN.md elevation table: Level 0 (flat): No shadow; hairline border
        expect($cardContent)
            ->not->toContain('shadow-sm')
            ->not->toContain('shadow-md')
            ->not->toContain('shadow-lg');

        $hasHairlineBorder = str_contains($cardContent, 'hairline') || str_contains($cardContent, 'border');
        expect($hasHairlineBorder)->toBeTrue();
    });

    test('input primitive defines 40px height and mint focus ring without drop-shadow', function () {
        $inputPath = resource_path('js/components/ui/input/Input.vue');
        expect(File::exists($inputPath))->toBeTrue();

        $inputContent = File::get($inputPath);

        // DESIGN.md text-input: height 40px (h-10), text-input-focused: border 2px solid brand-green
        expect($inputContent)
            ->toContain('h-10')
            ->not->toContain('shadow-xs')
            ->not->toContain('shadow-sm');

        $hasMintFocus = str_contains($inputContent, 'brand-green') || str_contains($inputContent, '#00d4a4');
        expect($hasMintFocus)->toBeTrue();
    });

    test('badge primitive defines semantic mintlify variants', function () {
        $badgeVariantsPath = resource_path('js/components/ui/badge/index.ts');
        expect(File::exists($badgeVariantsPath))->toBeTrue();

        $badgeContent = File::get($badgeVariantsPath);

        // DESIGN.md badge variants: accent (brand-green), tag, type, success
        $hasBrandVariants = (str_contains($badgeContent, 'accent:') || str_contains($badgeContent, "'accent'") || str_contains($badgeContent, '"accent"'))
            && (str_contains($badgeContent, 'brand-green') || str_contains($badgeContent, '#00d4a4') || str_contains($badgeContent, 'brand-tag'));

        expect($hasBrandVariants)->toBeTrue();
    });
});

describe('Tier 3: Navigation, Layouts & Admin Views (R3)', function () {
    test('sidebar navigation defines 240px width', function () {
        $sidebarUtilsPath = resource_path('js/components/ui/sidebar/utils.ts');
        expect(File::exists($sidebarUtilsPath))->toBeTrue();

        $sidebarUtilsContent = File::get($sidebarUtilsPath);

        // DESIGN.md: left sidebar nav (~240px -> 15rem or w-60)
        expect($sidebarUtilsContent)->toContain('15rem');
    });

    test('sidebar layout avoids outer container drop-shadow', function () {
        $sidebarInsetPath = resource_path('js/components/ui/sidebar/SidebarInset.vue');
        expect(File::exists($sidebarInsetPath))->toBeTrue();

        $sidebarInsetContent = File::get($sidebarInsetPath);

        // Flat design removes inset drop shadow
        expect($sidebarInsetContent)->not->toContain('shadow-sm');
    });

    test('topbar header is sticky with hairline border and search pill element', function () {
        $headerPath = resource_path('js/components/AppSidebarHeader.vue');
        expect(File::exists($headerPath))->toBeTrue();

        $headerContent = File::get($headerPath);

        // DESIGN.md: Sticky topbar ~56px with hairline border and search pill
        expect($headerContent)
            ->toContain('sticky')
            ->toContain('top-0');

        $hasSearchPill = str_contains($headerContent, 'search')
            || str_contains($headerContent, 'Search')
            || str_contains($headerContent, 'search-pill');

        expect($hasSearchPill)->toBeTrue();
    });

    test('admin layouts adhere to 1280px container and 32px desktop gutters', function () {
        $appContentPath = resource_path('js/components/AppContent.vue');
        $dashboardPath = resource_path('js/pages/Dashboard.vue');
        $treesIndexPath = resource_path('js/pages/trees/Index.vue');

        $appContent = File::exists($appContentPath) ? File::get($appContentPath) : '';
        $dashboard = File::exists($dashboardPath) ? File::get($dashboardPath) : '';
        $treesIndex = File::exists($treesIndexPath) ? File::get($treesIndexPath) : '';

        $allLayoutContent = $appContent."\n".$dashboard."\n".$treesIndex;

        // DESIGN.md: 1280px max-width (max-w-7xl) and 32px gutters (px-8)
        expect($allLayoutContent)->toContain('max-w-7xl');

        $has32pxGutters = str_contains($allLayoutContent, 'px-8')
            || str_contains($allLayoutContent, 'p-8')
            || str_contains($allLayoutContent, 'gap-8');

        expect($has32pxGutters)->toBeTrue();
    });

    test('admin tree index eliminates legacy badge colors and raw table drop-shadow', function () {
        $treesIndexPath = resource_path('js/pages/trees/Index.vue');
        expect(File::exists($treesIndexPath))->toBeTrue();

        $treesIndexContent = File::get($treesIndexPath);

        // Must remove legacy ad-hoc utility strings
        expect($treesIndexContent)
            ->not->toContain('bg-green-100 text-green-800')
            ->not->toContain('bg-yellow-100 text-yellow-800')
            ->not->toContain('bg-red-100 text-red-800')
            ->not->toContain('bg-white shadow');
    });
});

describe('Tier 4: E2E Route Rendering, Boundaries & Build Verification (R4)', function () {
    test('guests are redirected to login for protected admin routes', function (string $route) {
        $response = $this->get($route);
        $response->assertRedirect(route('login'));
    })->with([
        ['/dashboard'],
        ['/trees'],
        ['/trees/create'],
    ]);

    test('authenticated admin user can render dashboard view with inertia', function () {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertSuccessful();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
        );
    });

    test('authenticated admin user can render tree index view with inertia and user data', function () {
        $user = User::factory()->create();
        Tree::factory()->count(2)->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->get(route('trees.index'));

        $response->assertSuccessful();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('trees/Index')
            ->has('trees.data')
        );
    });

    test('authenticated admin user can render tree create view with inertia and species options', function () {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('trees.create'));

        $response->assertSuccessful();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('trees/Create')
            ->has('speciesOptions')
        );
    });

    test('authenticated admin user can render tree show view with inertia', function () {
        $user = User::factory()->create();
        $tree = Tree::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->get(route('trees.show', $tree));

        $response->assertSuccessful();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('trees/Show')
            ->has('tree')
        );
    });

    test('non-existent tree id returns 404 not found', function () {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/trees/01nonexistenttreeid00000000');

        $response->assertNotFound();
    });

    test('vite build manifest exists confirming frontend assets compile without errors', function () {
        $manifestPath = public_path('build/manifest.json');

        expect(File::exists($manifestPath))->toBeTrue();

        $manifestContent = json_decode(File::get($manifestPath), true);

        expect($manifestContent)
            ->toBeArray()
            ->toHaveKey('resources/js/app.ts')
            ->toHaveKey('resources/css/app.css');
    });
});
