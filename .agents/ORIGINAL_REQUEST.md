# Original User Request

## 2026-09-03T19:11:36Z

# Teamwork Project Prompt — Draft

The goal is to conduct a comprehensive code audit of the entire project (Laravel backend and frontend), focusing on security rules, validations, and performance improvements.

Working directory: /Users/macarthuror/Herd/yito
Integrity mode: development

## Requirements

### R1. Comprehensive Audit
Conduct a thorough, read-only code review of the Laravel backend and Vue/Inertia frontend. Do not modify the source code. Use static analysis tools (PHPStan, Pint, ESLint) and run tests if helpful to identify issues.

### R2. Focus Areas
Evaluate the codebase specifically for:
- Database performance (e.g., N+1 queries, missing indexes)
- Frontend performance (e.g., unnecessary renders in Vue/Inertia)
- Security (e.g., request validation, authorization, injection vulnerabilities)
- General architectural best practices for Laravel and Vue.

### R3. Final Deliverable
Produce a detailed written report documenting all findings, categorized by severity, along with actionable recommendations and code snippets illustrating the suggested improvements. Save this report as an artifact named `audit_report.md`.

## Acceptance Criteria

### Verification: Independent Agent Review
An independent agent must review the generated `audit_report.md` against the following strict rubric. The report is only complete when all criteria pass:

- [ ] **Exact References:** Every finding explicitly mentions the exact file path and line number(s).
- [ ] **Code Examples:** Every security and performance issue includes both the current code snippet and the proposed refactored code.
- [ ] **Categorization:** The report is clearly organized into exactly these four categories: Security, Performance, Architecture, and Validations.
- [ ] **Executive Summary:** The report begins with a high-level executive summary aimed at developers.
