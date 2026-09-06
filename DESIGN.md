---
version: beta
name: Yito operational design system
description: A restrained, responsive system for Yito's authenticated urban-tree inventory panel.

colors:
    ink: '#0a0a0a'
    canvas: '#ffffff'
    canvas-dark: '#0a0a0a'
    surface: '#f7f7f7'
    surface-soft: '#fafafa'
    hairline: '#e5e5e5'
    hairline-dark: '#1f1f1f'
    steel: '#5a5a5c'
    muted: '#a8a8aa'
    healthy: '#00b48a'
    healthy-soft: '#00d4a4'
    pruned: '#c37d0d'
    removed: '#d45656'

typography:
    ui: Inter
    data: Geist Mono
    page-title: '24px / 1.2 / 600'
    section-title: '16px / 1.35 / 600'
    body: '14px / 1.5 / 400'
    label: '14px / 1.4 / 500'
    metric: '30px / 1.1 / 600'

spacing:
    unit: 4px
    page: 24px
    page-desktop: 32px
    section: 32px
    control: 40px

shape:
    compact: 6px
    control: 8px
    card: 12px
    pill: 9999px
---

# Yito

Yito is an operational panel for recording and maintaining urban-tree inventory. It favors fast scanning, clear status, geographically precise capture, and deliberately calm account management. The application language is Spanish (`es-MX`).

## Product Principles

- Start every authenticated page with context: inventory area, an explicit title, and one primary next action.
- Show only real data. Empty states should explain the next action, never simulate metrics or activity.
- Tree health is semantic information, not decoration: healthy uses mint, pruned uses amber, and removed uses red.
- Preserve a stable reading order from mobile through desktop. Content may stack but controls must not disappear, overlap, or force page-level horizontal scrolling.
- Do not expose controls without behavior. Search, filters, and shortcuts appear only when implemented.

## Foundations

Use Inter for navigation, forms, tables, headings, and explanatory text. Use Geist Mono only for IDs, measurements where alignment matters, and technical map/location metadata.

The page canvas is white. `surface` creates restrained grouping; `surface-soft` supports empty states. Borders use `hairline`. Text uses `ink` for primary content and `steel` for supporting information. Support dark mode through the existing semantic CSS variables, not by hard-coding light colors into shared primitives.

## Layout

- The authenticated shell uses a 240px collapsible sidebar, a 56px sticky header, and a centered `max-w-7xl` content column.
- Pages use `px-6 py-6`, growing to `px-8 py-8` on desktop, with `gap-8` between major sections.
- Page headers stack on mobile and align action controls to the right from `sm` upward.
- Repeated metric cards use a stable minimum height of 144px. Content must never alter the grid track size.
- Maps use a fixed 320px height unless a task explicitly needs a full-screen map workflow.

## Cards

`Card` is a stable primitive: white semantic card background, hairline border, 12px radius, no drop shadow. Do not change its base padding, gap, shadow policy, or dimensions globally.

Cards are for repeated records, metric summaries, dialogs, and genuinely framed tools. Do not nest cards. Do not use cards to frame whole page sections. Use bordered rows or unframed bands for tables, page headers, and pagination.

## Controls

- Primary commands are black, pill-shaped, 40px high, and may pair text with a Lucide icon.
- Secondary commands are outlined pills. Icon-only actions use an accessible `aria-label` and a tooltip when their meaning is not immediately clear.
- Inputs are 40px high with 8px radius. Focus uses a mint border and ring.
- Every destructive action opens a Dialog with a clear consequence, a cancel action, and a processing state. Never use `window.confirm()`.
- Actions and links must use Wayfinder-generated routes; do not hard-code application URLs.

## Inventory Views

The desktop inventory is a compact table with headers for species, trunk width, status, creation date, and actions. On mobile it becomes a one-record-per-card list: species and status first, measurement second, then fixed icon actions in the footer. Pagination remains outside the table/list so the same controls work at every breakpoint.

Tree detail presents identifying information before measurements and status, with the map alongside it on desktop and below it on smaller screens. Create and edit forms group characteristics, condition, then location. The map must communicate permission errors, selection errors, and the 50 m boundary in Spanish with an announced error state.

## Dashboard

The dashboard is a real summary only: total recorded trees, healthy, pruned, removed, and a short recent-record feed. The primary action is `Registrar árbol`. With no data, show one clear empty state and that action. Recent rows contain species, trunk width, date, semantic status, and a link to the detail.

## Settings

Settings preserve the account and security workflows supplied by Fortify. Group profile, password, 2FA, passkeys, appearance, and account deletion into readable sections. Localize all visible UI text, validation explanations, dialogs, and feedback to Spanish without changing authentication endpoints or security requirements.

## Responsive Requirements

| Breakpoint   | Behavior                                                                                        |
| ------------ | ----------------------------------------------------------------------------------------------- |
| `< 640px`    | Single column, 44px effective touch targets, mobile inventory records, wrapping header actions. |
| `640-1023px` | Two-column metrics where space permits; table begins at `sm`.                                   |
| `>= 1024px`  | Collapsible sidebar, four-column metrics, two-column tree detail.                               |

Test the dashboard, inventory, create/edit forms, delete dialog, and settings in light and dark modes. Confirm no page-level horizontal overflow, no clipped text, no layout movement from variable card content, keyboard-accessible dialogs, and no JavaScript console errors.
