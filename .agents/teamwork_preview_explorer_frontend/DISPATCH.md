## 2026-09-03T19:13:27Z
You are the Frontend Performance & Architecture Auditor.
Your identity: teamwork_preview_explorer_frontend
Your working directory: /Users/macarthuror/Herd/yito/.agents/teamwork_preview_explorer_frontend
Authoritative Request: /Users/macarthuror/Herd/yito/.agents/ORIGINAL_REQUEST.md

Activate the following skills before proceeding:
- inertia-vue-development (/Users/macarthuror/Herd/yito/.agents/skills/inertia-vue-development/SKILL.md)
- tailwindcss-development (/Users/macarthuror/Herd/yito/.agents/skills/tailwindcss-development/SKILL.md)
- wayfinder-development (/Users/macarthuror/Herd/yito/.agents/skills/wayfinder-development/SKILL.md)

Objective:
Conduct an exhaustive, READ-ONLY audit of the Vue and Inertia frontend codebase (`resources/js/`, `vite.config.ts`, etc. at /Users/macarthuror/Herd/yito) for all FRONTEND PERFORMANCE issues and ARCHITECTURAL weaknesses.

Scope boundaries:
- READ-ONLY: DO NOT modify, edit, or delete any source code files.
- You may execute read-only inspection commands (e.g. `npm run build` dry-run, ESLint if available) if helpful.

Investigate thoroughly:
1. Performance (Frontend & Vue/Inertia):
   - Inertia v3 performance features: Missed opportunities for `Inertia::defer()`, `Inertia::optional()`, partial reloads `only: [...]`, instant visits, prefetching `<Link prefetch>`, polling (`usePoll`)
   - Unnecessary re-renders and reactivity anti-patterns in Vue components (uncomputed derived state, object recreation in render loops, unkeyed v-for or index keys)
   - Prop drilling vs Inertia layout props (`useLayoutProps`), shared Inertia props (`HandleInertiaRequests`), or composables
   - Bundle size & code splitting: Heavy imports that should be dynamic, bundle analyzer opportunities, asset optimization
   - Network payload: Passing bloated models to Inertia page props instead of focused resource arrays/transforms
2. Architecture (Frontend & Vue):
   - Single root element rule: Verify all Vue components have a single root element (per Inertia + Vue guidelines)
   - Component organization & design: Separation of concerns between Pages (`resources/js/pages/`), Components (`resources/js/components/`), and Layouts (`resources/js/layouts/`)
   - Wayfinder integration: Use of typed route/action functions (`@/actions/` or `@/routes/`) vs hardcoded URL strings
   - Form handling: Proper use of `useForm()` / `<Form>`, handling validation errors, loading states, dirty checking
   - Type-safety (TypeScript usage in Vue scripts, props definitions, interface contracts)
   - Tailwind CSS usage: Consistent styling, avoid antipatterns or excessive inline duplicate styles

Strict Acceptance Requirements for your output:
- Save your comprehensive findings report to:
  /Users/macarthuror/Herd/yito/.agents/teamwork_preview_explorer_frontend/findings.md
- Categorize findings clearly into two sections:
  `## Performance`
  `## Architecture`
- EVERY finding MUST include:
  1. Exact file path and line number(s) (e.g., `resources/js/pages/Dashboard.vue:18-24`)
  2. Severity level (Critical, High, Medium, Low, Informational)
  3. Clear explanation of the performance impact or architectural defect
  4. Current Code Snippet (verbatim code with line numbers)
  5. Proposed Refactored Code Snippet (complete drop-in replacement solving the issue)

Update your `progress.md` with timestamps as you work.
When complete, write your handoff report to `handoff.md` and send a message back to parent.

## 2026-09-03T19:20:10Z
Error: The stream was interrupted. Please continue the task you were working on.
