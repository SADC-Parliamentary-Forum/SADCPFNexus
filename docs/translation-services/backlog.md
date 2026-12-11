# Translation Services — Implementation Plan & Outstanding Backlog

Ordered by PRD §17 dependency sequence; P0 before P1/P2. Requirement IDs refer to
[PRD-v1.0.md](PRD-v1.0.md); status evidence is in [traceability-matrix.md](traceability-matrix.md).

## Epic status

| Epic | Priority | Status | Notes |
|---|---|---|---|
| E0-01 Existing Nexus discovery | P0 | **Done (engineering)** | Gap matrix in traceability-matrix.md; migration/rollback plan in README. "Approve migration plan" needs a human sign-off. |
| E0-02 Policy and role workshop | P0 | **Blocked (B-01)**; capture tooling done | The decisions are people's; they are recorded as approved policy versions and register designations (D-20, D-21), not config. |
| E1-01 Schema and state machine | P0 | **Partial** | Terminology tables done. Request/document/job tables and the six state axes not started. |
| E1-02 File service and extraction | P0 | Not started | Reuse `DocumentStorageService`; needs word counter; B-04 AV driver. |
| E2-01 Intake and PIF adapter | P0 | Not started | Depends on E1-01 request/job schema. |
| E2-02 Procurement/finance adapter | P0 | Blocked (B-01) | |
| E3-01..03 Supplier profile, portal, progress | P0 | Not started | E3-02 also needs B-07 (supplier MFA). |
| E4-01..03 QA, rating, invoice reconciliation | P0 | Not started | E4-03 blocked on B-01/B-03. |
| E5-01 Terminology data & importer | P0 | **API done (remediation untested); UI not started** | First 28 tests green; post-review fixes plus 11 newer tests not yet run (test-results.md item 9). Remaining: UI-10 workspace. |
| E5-02 Style guide and job snapshot | P0 | Not started | Style-guide import/releases can start now; job pinning needs E1-01 jobs. |
| E6-01..02 Repository, reports & admin | P0 | Not started | |
| E7-01 Security/UAT/restore pilot | P0 | Not started | Needs all P0. |
| E8-*, E9-* | P1/P2 | Not started | Not prerequisites for P0. |

## Next tickets (in order)

| # | Ticket | Reqs | Depends on | Definition of done |
|---|---|---|---|---|
| 1 | **UI-10 Terminology workspace (web)** — approved-register search, working register with status filter, import preview/commit with row issues + error-report download, review queue with approve/reject (evidence, effective date), releases list/publish/rollback/export. | MTR-03..09, IMP-01..06, §3 UX | This slice | Next.js page under `/procurement/translation/terminology`; EN/FR/PT catalog (`web/lib/i18n/catalog/`); entry added to **all three** nav sources (`Sidebar.tsx`, `web/lib/hubs/procurement.ts`, `NavigationManifestService`) and `authAccess.ts`; `npm run test:unit` convention checks pass; Playwright happy path. |
| 2 | Style-guide typed import + versioned style releases | MTR-08, MTR-06 | This slice | Import "Style Guide" sheet as draft rules (language, example, evidence); per-rule approval; immutable style release; export. |
| 3 | Role templates for Translation Coordinator / Language Reviewer (per language) / Terminology Release Authority | §15 | **B-01/B-02 sign-off** | Template entries + migration + `CanonicalRoleManager::synchronize`; tests that ICT/auditor/admin still cannot review. |
| 4 | E1-01 rest: `translation_requests`, `translation_documents`/`versions`, `translation_jobs`/`work_packages`, `assignment_history`; separate state axes (request, procurement, execution, QA, finance, publication) with transition table (actor, reason, previous/new, correlation id) and optimistic locking | REQ-08, ASN-01, §6 | — | Migrations + state-machine service + transition audit tests (no UI). |
| 5 | E1-02 file intake for translation sources | REQ-03, REQ-05, REQ-09 | 4 | Reuse `DocumentStorageService` (quarantine, sha256, versions); word counter (DOCX/PPTX/XLSX/TXT; PDF text) with verified/billable counts. |
| 6 | E2-01 intake + PIF adapter | REQ-01, REQ-02, REQ-04, REQ-06, REQ-07, REQ-10 | 4, 5 | Idempotent creation from approved `programme_documents` lines; AT-01. |
| 7 | E5-02 job snapshot pinning | ASN-05, MTR-06, AT-14 (assignment half) | 4 | Job stores term release id + style release id at issue; later releases never mutate it. |

## Hardening follow-ups found in review (not blocking the API slice)

| ID | Item | Source |
|---|---|---|
| H-01 | Metadata-change review flow: changes to domain/usage note/source reference on concepts that already have approved values are reported as `metadata_change_requires_review` but there is no endpoint to review/apply them yet. | Code review M5 |
| H-02 | DB-level immutability beyond grants (e.g. triggers blocking UPDATE/DELETE on release tables for the owner role) and RLS policies on the new tables (repo convention so far: GRANT only, controller tenant scoping). | Security review M6 |
| H-03 | Run large imports in a queued job with a lower memory limit; currently synchronous (bounded by 5 MB / 5,000 rows / 20 MB uncompressed). | Security review M3 |
| H-04 | Rollback does not restore concept metadata (usage note/domain) — the rollback release itself carries the target's snapshot, but the next ordinary release uses current metadata. | Code review L10 |
| H-05 | Approving a candidate does not re-check that the approved value it was staged against is still current (it supersedes whatever is approved). | Code review L11 |
| H-06 | Done: second-person confirmation via the named-reviewer register (D-20); direct grants no longer confer authority. | Security review L5 |
| H-08 | Expired designations are closed lazily (on the next proposal for that person and role). Add a scheduled clean-up so their direct permission is removed on the day they lapse; authority is already refused because the register is checked. | Settings slice review |
| H-09 | The approval-workflow and procurement-profile pickers fall back to a numeric id when the settings manager cannot read those admin lists. | Settings slice |
| H-07 | Concurrency tests (parallel commit/decide/publish) need a multi-connection harness; currently protected by advisory lock + unique indexes but only the unique index is tested. | Code review test gaps |
| H-10 | Two-person rule counts accounts, not people: one System Admin who can create users could use two accounts to propose and confirm a designation or approve a policy. Needs account-creation governance (link designations to HR person records; alert when the proposer or confirmer account is new or was created by the designee). | Settings security review H2 (residual risk) |
| H-11 | Refused four-eyes / self-designation attempts are not audited (successes are). | Settings security review L2 |
| H-12 | Any settings manager can revoke a designation alone (fails safe, but a denial-of-service lever). Consider a reason-plus-notification or second-person rule for revocations. | Settings security review L3 |
