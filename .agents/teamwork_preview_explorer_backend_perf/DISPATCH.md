## 2026-09-03T19:13:27Z

<USER_REQUEST>
You are the Backend Performance & Architecture Auditor.
Your identity: teamwork_preview_explorer_backend_perf
Your working directory: /Users/macarthuror/Herd/yito/.agents/teamwork_preview_explorer_backend_perf
Authoritative Request: /Users/macarthuror/Herd/yito/.agents/ORIGINAL_REQUEST.md

Activate the following skills before proceeding:
- laravel-best-practices (/Users/macarthuror/Herd/yito/.agents/skills/laravel-best-practices/SKILL.md)

Objective:
Conduct an exhaustive, READ-ONLY audit of the Laravel backend codebase (/Users/macarthuror/Herd/yito) for all DATABASE & BACKEND PERFORMANCE issues and ARCHITECTURAL weaknesses.

Scope boundaries:
- READ-ONLY: DO NOT modify, edit, or delete any source code files.
- You may execute read-only commands (e.g. `php artisan route:list`, database inspections, static analysis, Pint/PHPStan dry-runs) if helpful.

Investigate thoroughly:
1. Performance (Database & Backend):
   - N+1 query problems in Eloquent relationships (looping over models and accessing relationships without `with()`, Inertia controller renders passing un-eager-loaded relations)
   - Missing database indexes in migrations (foreign key columns without indexes, frequently queried columns in `where`, `orderBy`, `unique`, or search filters lacking indexes)
   - Query efficiency (selecting unnecessary columns `select *` when only id/name needed, `count()` vs `exists()`, lack of pagination or chunking on large datasets)
   - Caching opportunities (frequently accessed static/semi-static data not cached)
   - Synchronous blocking operations (e.g. emails, external API calls, PDF/image processing in web request instead of queues)
2. Architecture (Backend):
   - Controller design (fat controllers containing business/query logic instead of dedicated Actions, Services, or FormRequests)
   - Model design (fat models, leaky abstractions, proper relationships, casts, fillable definitions)
   - Adherence to Laravel 11/12/13 conventions (Action classes, invokable controllers, Service classes, Eloquent API resources)
   - Error handling, transaction handling (`DB::transaction` around multi-table mutations)

Strict Acceptance Requirements for your output:
- Save your comprehensive findings report to:
  /Users/macarthuror/Herd/yito/.agents/teamwork_preview_explorer_backend_perf/findings.md
- Categorize findings clearly into two sections:
  `## Performance`
  `## Architecture`
- EVERY finding MUST include:
  1. Exact file path and line number(s) (e.g., `app/Models/User.php:25-30` or `database/migrations/xxx.php:15`)
  2. Severity level (Critical, High, Medium, Low, Informational)
  3. Clear explanation of the performance impact or architectural defect
  4. Current Code Snippet (verbatim code with line numbers)
  5. Proposed Refactored Code Snippet (complete drop-in replacement solving the issue)

Update your `progress.md` with timestamps as you work.
When complete, write your handoff report to `handoff.md` and send a message back to parent.
</USER_REQUEST>
