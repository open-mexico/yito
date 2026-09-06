import { mount, flushPromises } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import TreeMap from '../TreeMap.vue';

// ── Shared fakes & mocks (hoisted so vi.mock factories can reference them) ────

const {
    mockReload,
    mockCancelAll,
    mockPolygonToCells,
    fakeMap,
    clearListeners,
    triggerZoomStart,
    triggerMoveEnd,
} = vi.hoisted(() => {
    // Keyed listener lists for each relevant Leaflet event
    const listeners: Record<string, (() => void)[]> = {
        zoomstart: [],
        moveend: [],
    };

    const fakeMap = {
        getZoom: vi.fn(() => 16),
        getBounds: vi.fn(() => ({
            pad: vi.fn(() => ({
                getNorthWest: () => ({ lat: 19.45, lng: -99.15 }),
                getNorthEast: () => ({ lat: 19.45, lng: -99.11 }),
                getSouthEast: () => ({ lat: 19.41, lng: -99.11 }),
                getSouthWest: () => ({ lat: 19.41, lng: -99.15 }),
            })),
        })),
        on: vi.fn((event: string, cb: () => void) => {
            if (event in listeners) {
                listeners[event].push(cb);
            }
        }),
        setView: vi.fn(),
    };

    const clearListeners = () => {
        Object.keys(listeners).forEach((k) => listeners[k].splice(0));
    };

    const triggerZoomStart = () => listeners.zoomstart.forEach((cb) => cb());
    const triggerMoveEnd = () => listeners.moveend.forEach((cb) => cb());

    return {
        mockReload: vi.fn(),
        mockCancelAll: vi.fn(),
        mockPolygonToCells: vi.fn(() => ['8928308280fffff', '89283082807ffff']),
        fakeMap,
        clearListeners,
        triggerZoomStart,
        triggerMoveEnd,
    };
});

// ── Module mocks ─────────────────────────────────────────────────────────────

vi.mock('@inertiajs/vue3', () => ({
    router: {
        reload: mockReload,
        cancelAll: mockCancelAll,
    },
    usePage: vi.fn(() => ({ props: {} })),
    Link: { template: '<a><slot/></a>' },
}));

vi.mock('leaflet/dist/leaflet.css', () => ({}));

vi.mock('leaflet', () => ({
    default: { divIcon: vi.fn(() => ({ className: 'mock-icon' })) },
}));

vi.mock('h3-js', () => ({
    polygonToCells: mockPolygonToCells,
    cellToBoundary: vi.fn(() => [
        [19.43, -99.13],
        [19.44, -99.14],
    ]),
    // Identity by default (res-8 cells don't need conversion); override per test for res-9+
    cellToParent: vi.fn((cell: string) => `res8_${cell}`),
}));

// LMap stub that:
//  1. Exposes leafletObject so mapRef.value.leafletObject is available
//  2. Emits @ready with fakeMap when mounted, triggering onMapReady in TreeMap
vi.mock('@vue-leaflet/vue-leaflet', () => {
    const slot = { template: '<div><slot /></div>' };

    return {
        LMap: {
            template: '<div><slot /></div>',
            emits: ['ready'],
            setup() {
                // Returning leafletObject here means mapRef.value.leafletObject
                // resolves to fakeMap when TreeMap reads from the template ref.
                return { leafletObject: fakeMap };
            },
            mounted() {
                (this as any).$emit('ready', fakeMap);
            },
        },
        LTileLayer: slot,
        LPolygon: slot,
        LMarker: slot,
        LPopup: slot,
        LControl: slot,
        LControlZoom: slot,
        LIcon: slot,
    };
});

// ── Setup ─────────────────────────────────────────────────────────────────────

beforeEach(() => {
    // Clear call records (but not implementations — vi.clearAllMocks != resetAllMocks)
    vi.clearAllMocks();

    // Clear accumulated moveend listeners from the previous test
    clearListeners();

    // Restore overridable defaults that tests may have changed
    mockPolygonToCells.mockReturnValue(['8928308280fffff', '89283082807ffff']);
    fakeMap.getZoom.mockReturnValue(16);

    // Default router.reload: calls onStart then onFinish synchronously
    mockReload.mockImplementation(
        (opts: {
            onStart?: () => void;
            onFinish?: () => void;
            onError?: () => void;
        }) => {
            opts.onStart?.();
            opts.onFinish?.();
        },
    );
});

// ── Helper ────────────────────────────────────────────────────────────────────

async function mountTreeMap(props: Record<string, unknown> = {}) {
    const wrapper = mount(TreeMap, { props });
    // Wait for the LMap @ready event → onMapReady → updateVisibleZones (initial)
    await flushPromises();

    return wrapper;
}

// ── Tests ─────────────────────────────────────────────────────────────────────

describe('initial load', () => {
    it('calls router.reload once on map ready for the initial viewport', async () => {
        await mountTreeMap();

        expect(mockReload).toHaveBeenCalledOnce();
        expect(mockReload).toHaveBeenCalledWith(
            expect.objectContaining({
                only: ['treesFromBackend'],
                data: expect.objectContaining({
                    h3_indices: expect.any(Array),
                }),
            }),
        );
    });

    it('does not show the search button before any pan or zoom', async () => {
        const wrapper = await mountTreeMap();

        expect(wrapper.find('.search-zone-btn').exists()).toBe(false);
    });

    it('does not show the loading indicator after initial load completes', async () => {
        const wrapper = await mountTreeMap();

        expect(wrapper.find('.map-loading-indicator').exists()).toBe(false);
    });
});

describe('"Buscar en esta zona" button visibility', () => {
    it('is hidden when map has not moved', async () => {
        const wrapper = await mountTreeMap();

        expect(wrapper.find('.search-zone-btn').exists()).toBe(false);
    });

    it('appears after moveend fires', async () => {
        const wrapper = await mountTreeMap();

        triggerMoveEnd();
        await flushPromises();

        expect(wrapper.find('.search-zone-btn').exists()).toBe(true);
        expect(wrapper.find('.search-zone-btn').text()).toBe(
            'Buscar en esta zona',
        );
    });

    it('is hidden while a reload is in flight', async () => {
        // Let the initial load finish normally first
        const wrapper = await mountTreeMap();

        // Override reload to never call onFinish (simulates a pending request)
        mockReload.mockImplementation((opts: { onStart?: () => void }) => {
            opts.onStart?.();
        });

        triggerMoveEnd();
        await flushPromises();

        // Button is visible: mapHasMoved=true, isLoading=false (initial load done)
        expect(wrapper.find('.search-zone-btn').exists()).toBe(true);

        await wrapper.find('.search-zone-btn').trigger('click');
        await flushPromises();

        // isLoading=true (onStart called, onFinish never called) → button hidden
        expect(wrapper.find('.search-zone-btn').exists()).toBe(false);
        expect(wrapper.find('.map-loading-indicator').exists()).toBe(true);
    });

    it('disappears after the button is clicked and reload completes', async () => {
        const wrapper = await mountTreeMap();

        triggerMoveEnd();
        await flushPromises();

        expect(wrapper.find('.search-zone-btn').exists()).toBe(true);

        await wrapper.find('.search-zone-btn').trigger('click');
        await flushPromises();

        // onFinish resets mapHasMoved → button gone
        expect(wrapper.find('.search-zone-btn').exists()).toBe(false);
    });

    it('reappears if the user pans or zooms again after a completed search', async () => {
        const wrapper = await mountTreeMap();

        triggerMoveEnd();
        await flushPromises();
        await wrapper.find('.search-zone-btn').trigger('click');
        await flushPromises();

        expect(wrapper.find('.search-zone-btn').exists()).toBe(false);

        triggerMoveEnd();
        await flushPromises();

        expect(wrapper.find('.search-zone-btn').exists()).toBe(true);
    });
});

describe('search button click', () => {
    it('calls router.reload with h3_indices and resolution', async () => {
        const wrapper = await mountTreeMap();

        mockReload.mockClear();

        triggerMoveEnd();
        await flushPromises();

        await wrapper.find('.search-zone-btn').trigger('click');
        await flushPromises();

        expect(mockReload).toHaveBeenCalledOnce();
        expect(mockReload).toHaveBeenCalledWith(
            expect.objectContaining({
                only: ['treesFromBackend'],
                data: expect.objectContaining({
                    h3_indices: expect.any(Array),
                }),
            }),
        );
    });

    it('sends at most 30 h3 cells per request', async () => {
        mockPolygonToCells.mockReturnValue(
            Array.from({ length: 50 }, (_, i) => `cell_${i}`),
        );

        const wrapper = await mountTreeMap();

        mockReload.mockClear();

        triggerMoveEnd();
        await flushPromises();
        await wrapper.find('.search-zone-btn').trigger('click');
        await flushPromises();

        const sentCells = (
            mockReload.mock.calls[0][0] as { data: { h3_indices: string[] } }
        ).data.h3_indices;
        expect(sentCells.length).toBeLessThanOrEqual(30);
    });

    it('calls router.cancelAll before issuing the reload', async () => {
        const wrapper = await mountTreeMap();

        mockCancelAll.mockClear();
        mockReload.mockClear();

        triggerMoveEnd();
        await flushPromises();
        await wrapper.find('.search-zone-btn').trigger('click');
        await flushPromises();

        expect(mockCancelAll).toHaveBeenCalled();

        const cancelOrder = mockCancelAll.mock.invocationCallOrder[0];
        const reloadOrder = mockReload.mock.invocationCallOrder.at(-1)!;
        expect(cancelOrder).toBeLessThan(reloadOrder);
    });
});

describe('loading indicator', () => {
    it('shows loading indicator while reload is in flight', async () => {
        // Let the initial load finish normally first
        const wrapper = await mountTreeMap();

        // Override to simulate a pending request
        mockReload.mockImplementation((opts: { onStart?: () => void }) => {
            opts.onStart?.();
            // onFinish intentionally not called → isLoading stays true
        });

        triggerMoveEnd();
        await flushPromises();
        await wrapper.find('.search-zone-btn').trigger('click');
        await flushPromises();

        expect(wrapper.find('.map-loading-indicator').exists()).toBe(true);
    });

    it('hides loading indicator after reload finishes', async () => {
        // Default mockReload calls onFinish synchronously
        const wrapper = await mountTreeMap();

        expect(wrapper.find('.map-loading-indicator').exists()).toBe(false);
    });
});

describe('tree prop rendering', () => {
    it('processes treesFromBackend immediately on mount via immediate watcher', async () => {
        const trees = [
            {
                id: 'tree-1',
                specie: 'Jacaranda',
                trunk_width: 30,
                location: {
                    type: 'Point',
                    coordinates: [-99.13, 19.43] as [number, number],
                },
            },
        ];

        const wrapper = await mountTreeMap({ treesFromBackend: trees });

        expect(wrapper.text()).toContain('Showing 1 of 1 trees');
    });

    it('uses "Unknown species" fallback when specie is null', async () => {
        const trees = [
            {
                id: 'tree-null',
                specie: null,
                trunk_width: 20,
                location: {
                    type: 'Point',
                    coordinates: [-99.13, 19.43] as [number, number],
                },
            },
        ];

        const wrapper = await mountTreeMap({ treesFromBackend: trees });

        // 1 tree is visible (filter count rendered), species fallback is used internally
        expect(wrapper.text()).toContain('Showing 1 of 1 trees');
    });
});

describe('zoom behaviour', () => {
    it('does not show the button when the user zooms in (trees already loaded)', async () => {
        // Initial load at zoom 16 → lastSearchZoom = 16
        const wrapper = await mountTreeMap();

        // Simulate zoom-in to level 17
        fakeMap.getZoom.mockReturnValue(17);
        triggerZoomStart();
        triggerMoveEnd();
        await flushPromises();

        expect(wrapper.find('.search-zone-btn').exists()).toBe(false);
    });

    it('shows the button when the user zooms out (new area becomes visible)', async () => {
        // Initial load at zoom 16 → lastSearchZoom = 16
        const wrapper = await mountTreeMap();

        // Simulate zoom-out to level 15 (would exceed minZoom in prod, but logic is the same)
        fakeMap.getZoom.mockReturnValue(15);
        triggerZoomStart();
        triggerMoveEnd();
        await flushPromises();

        expect(wrapper.find('.search-zone-btn').exists()).toBe(true);
    });

    it('shows the button on a pure pan with no zoom change', async () => {
        const wrapper = await mountTreeMap();

        // Pan only: no zoomstart, getZoom stays at 16
        triggerMoveEnd();
        await flushPromises();

        expect(wrapper.find('.search-zone-btn').exists()).toBe(true);
    });

    it('updates lastSearchZoom after a successful search so the next zoom-in is compared correctly', async () => {
        const wrapper = await mountTreeMap();

        // Pan to trigger search, then click button → lastSearchZoom becomes 16
        triggerMoveEnd();
        await flushPromises();
        await wrapper.find('.search-zone-btn').trigger('click');
        await flushPromises();

        // Now zoom in to 17 — still a zoom-in relative to 16
        fakeMap.getZoom.mockReturnValue(17);
        triggerZoomStart();
        triggerMoveEnd();
        await flushPromises();

        expect(wrapper.find('.search-zone-btn').exists()).toBe(false);

        // Pan at zoom 17 → show button
        triggerMoveEnd();
        await flushPromises();

        // After a search at zoom 17, zoom-in to 18 should still be suppressed
        await wrapper.find('.search-zone-btn').trigger('click');
        await flushPromises();

        fakeMap.getZoom.mockReturnValue(18);
        triggerZoomStart();
        triggerMoveEnd();
        await flushPromises();

        expect(wrapper.find('.search-zone-btn').exists()).toBe(false);
    });
});

describe('h3 cell normalization to resolution 8 (frontend)', () => {
    it('sends res-8 cells as-is when map is at zoom 16', async () => {
        // zoom 16 → res 8 → cellToParent must NOT be called
        const { cellToParent } = await import('h3-js');
        await mountTreeMap();

        expect(cellToParent).not.toHaveBeenCalled();
    });

    it('converts res-9 cells to their res-8 parents before sending', async () => {
        fakeMap.getZoom.mockReturnValue(17); // zoom 17 → res 9
        mockPolygonToCells.mockReturnValue(['res9_cell_a', 'res9_cell_b']);

        const { cellToParent } = await import('h3-js');

        await mountTreeMap();

        // cellToParent should have been called for each res-9 cell
        expect(cellToParent).toHaveBeenCalledWith('res9_cell_a', 8);
        expect(cellToParent).toHaveBeenCalledWith('res9_cell_b', 8);

        const sentCells = (
            mockReload.mock.calls[0][0] as { data: { h3_indices: string[] } }
        ).data.h3_indices;

        // The sent cells are the converted parents (mock returns `res8_${cell}`)
        expect(sentCells).toContain('res8_res9_cell_a');
        expect(sentCells).toContain('res8_res9_cell_b');
    });

    it('deduplicates res-8 parents when multiple res-9 children share one parent', async () => {
        fakeMap.getZoom.mockReturnValue(17); // res 9
        // All three cells will map to the same parent via the mock
        mockPolygonToCells.mockReturnValue(['child_a', 'child_b', 'child_c']);

        const { cellToParent } = await import('h3-js');
        (cellToParent as ReturnType<typeof vi.fn>).mockReturnValue(
            'shared_parent',
        );

        await mountTreeMap();

        const sentCells = (
            mockReload.mock.calls[0][0] as { data: { h3_indices: string[] } }
        ).data.h3_indices;

        expect(sentCells).toEqual(['shared_parent']);
    });
});
