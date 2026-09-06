import { describe, it, expect } from 'vitest';
import { buttonVariants } from '@/components/ui/button';
import { badgeVariants } from '@/components/ui/badge';
import { SIDEBAR_WIDTH } from '@/components/ui/sidebar/utils';

describe('Mintlify Design System Frontend Component Contracts', () => {
    describe('Tier 2: UI Primitives (R2)', () => {
        it('button default variant includes pill shape (rounded-full) and 40px height (h-10)', () => {
            const classes = buttonVariants({
                variant: 'default',
                size: 'default',
            });

            expect(classes).toContain('rounded-full');
            expect(classes).toContain('h-10');
        });

        it('button supports accent variant with mintlify brand green', () => {
            // @ts-expect-error variant 'accent' will be added in M2
            const classes = buttonVariants({ variant: 'accent' });

            expect(classes).toMatch(/(brand-green|#00d4a4)/);
        });

        it('badge variants support mintlify semantic variants', () => {
            // @ts-expect-error variant 'accent' will be added in M2
            const accentClasses = badgeVariants({ variant: 'accent' });

            expect(accentClasses).toMatch(/(brand-green|#00d4a4)/);
        });
    });

    describe('Tier 3: Navigation Layout Contracts (R3)', () => {
        it('sidebar width constant is set to 15rem (240px)', () => {
            expect(SIDEBAR_WIDTH).toBe('15rem');
        });
    });
});
