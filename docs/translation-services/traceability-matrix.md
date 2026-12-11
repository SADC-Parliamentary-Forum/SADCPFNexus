# Translation Services — Requirements Traceability & Gap Matrix

PRD: [PRD-v1.0.md](PRD-v1.0.md) · Decisions: [decision-register.md](decision-register.md) ·
Evidence: [test-results.md](test-results.md). Last verified **2026-12-11** against branch
`feat/translation-language-services`.

This is the PRD §19 "gap matrix" (requirement → existing capability → missing → implementation →
test). **Status** is only `Done` when an automated test proves the acceptance criterion;
`Partial` names what is missing. Paths are relative to `api/` unless they start with `web/`.

Status key: **Done** · **Partial** · **Not started** · **Blocked** (needs a decision in the
decision register).

> **Verification (2026-12-11):** all 38 terminology tests pass, including the review
> remediation tests. 14 settings tests pass after review fixes. AccessControl, Security and
> Unit regression suites pass. The full Language suite was not re-run locally after the final
> fixes (out of memory); CI's PHPUnit gate runs it. See [test-results.md](test-results.md).

## §2/§15 Editable settings (P0 enablers): Done (API + web)

| Need | Implementation | Test evidence |
|---|---|---|
| Workshop decisions without config files (B-01) | `language_service_policies`: versioned, effective-dated, 4-eyes, immutable once approved; references procurement profile + approval workflows (D-21) | `LanguageSettingsTest` policy tests |
| Named reviewers (B-02, MTR-05) | `language_role_assignments` register, sole source of authority (D-20) | designation/revoke/lapse/eligibility tests; `TerminologyReviewReleaseTest` via `designate()` |
| No staging (B-05) | Import rehearsal: rolled-back full commit, commit gate (D-22) | `test_rehearsal_is_required_by_default_and_leaves_no_trace` |
| Editing UI | `web/app/(app)/procurement/translation/settings` (EN/FR/PT) | web unit + i18n tests |

## §10–§11 Master Translation Register & import (P0) — slice delivered this session

| Req | Status | Implementation | Test evidence | Gap / next |
|---|---|---|---|---|
| MTR-01 concept, stable immutable ID | Done | `language_term_concepts` (unique tenant+external_id); `Models/Language/TermConcept.php` immutability hook | `TerminologyImportTest::test_commit_imports_80_concepts…` | `definition` field has no edit endpoint yet |
| MTR-02 per-language values, types, per-value approval | Partial | `language_term_variants` (type preferred/alternative/abbreviation/deprecated/forbidden, grammar_note, evidence, legacy_*); approval per value; one approved *preferred* value per concept+language (DB partial unique index) | `test_release_contains_only_approved_values_per_language`, `test_approving_an_alternative_keeps_other_alternatives`, `test_database_allows_one_approved_preferred_value` | Import only creates `preferred`; non-preferred types only via proposals; no UI |
| MTR-03 accent/case-insensitive search, restricted evidence hidden | Done (API) | `TermText::fold`, `normalized_form`; evidence hidden from search and export without `view_working` | `test_search_is_accent_and_case_insensitive…`, `test_working_register_needs_its_own_permission…`, `test_export_hides_evidence_without_working_access` | UI-10 search screen |
| MTR-04 suggestion from job with reason + cited passage → queue | Partial | `POST /language/term-proposals` (reason + cited_passage required, status `submitted`) | `test_proposal_enters_review_queue…` | Link to translation job (jobs not built — E1-01) |
| MTR-05 reviewer approves/rejects with evidence + effective date; author ≠ approver | Done | `TermReviewService::decide`, `LanguageAuthority::holdsAuthority` (system-admin-only, ICT and auditor holders refused) | `test_reviewer_needs_the_permission…`, `test_author_cannot_approve…`, `test_system_admin_does_not_gain…`, `test_auditor_cannot_review_even_when_granted`, `test_approval_needs_evidence…`, `test_stale_revision_is_refused`, `test_decisions_are_audited…` | — |
| MTR-06 immutable releases, pinned by assignments, rollback = new release | Partial | `TermReleaseService::publish`; model hooks + `app_user` granted SELECT/INSERT only on release tables; manifest hash over full entries | `test_earlier_release_is_immutable_and_rollback…` | Style-guide releases (MTR-08); assignment pinning (needs jobs, E5-02) |
| MTR-07 conflicts staged, never auto-overwrite; rationale logged | Partial | Import `conflicting` → candidate with `conflicts_with_variant_id`; metadata changes on concepts with approved values are staged, not applied; others' submitted proposals never superseded by import | `test_conflicting_import_creates_candidate…`, `test_metadata_change_on_approved_concept_is_not_applied`, `test_import_does_not_supersede_a_submitted_proposal` | Metadata-change review flow; conflict-resolution view (UI-10) |
| MTR-08 versioned style guide | Not started | — (seed sheet "Style Guide" has 16 draft rules) | — | E5-02; B-08 Portuguese orthography |
| MTR-09 attach approved glossary; export approved release; drafts separate | Partial | Approved-only `GET /language/terms`; release export CSV/XLSX (audited) | `test_approved_register_is_empty_before_any_release`, `test_release_export_escapes_formula_injection` | Attach to job (E5-02) |
| IMP-01 upload XLSX/CSV, validate header/encoding/rows/types/IDs | Done | `Import/MasterTermsReader.php` (magic bytes, zip entry/size/ratio caps, bounded read filter), `TermImportService::validate` | `test_xlsx_import…`, `test_invalid_rows…`, `test_file_with_missing_required_column…`, `test_non_utf8_csv…`, `test_sparse_workbook_is_read_within_bounds` | — |
| IMP-02 dry run, classify new/unchanged/changed/conflicting/invalid, error report | Done | `TermImportService::plan`; `GET /language/imports/{id}/errors` | `test_preview_of_seed_csv…`, `test_changed_draft_value…`, `test_error_report…` | — |
| IMP-03 explicit authorised commit, transactional, input hash, idempotent | Done | `TermImportService::commit` (per-tenant register lock, plan-hash check) | `test_recommitting_or_reimporting…`, `test_reimport_after_rejection_creates_nothing`, `test_commit_is_refused_when_register_changed…`, `test_import_requires_permission…` | — |
| IMP-04 import never publishes or transfers reviewer authority | Done | All values `draft`, authored by committer; `legacy_status`/`legacy_approved_by` history only | `test_claimed_approval_in_file_stays_draft…`, `test_author_cannot_approve…` (importer) | — |
| IMP-05 export approved release / working register; formula escaping | Partial | `TermReleaseService::export` (CSV `'`-prefix, XLSX explicit text) | `test_release_export_escapes_formula_injection` | Working-register export; TBX (later) |
| IMP-06 rollback via compensating revision; history resolves | Done | Rollback release + withdraw/restore compensation, audited | `test_earlier_release_is_immutable_and_rollback…` | Concept metadata not restored by rollback (backlog H-04) |
| AT-13 import 80 seed terms; preview no changes; draft stays draft; retry no dupes | **Pass** | | `TerminologyImportTest` (preview/commit/recommit tests) | |
| AT-14 FR approved / PT draft → only FR; earlier assignment keeps release | **Partial** | | `test_release_contains_only_approved_values_per_language` | Assignment half needs jobs |
| AT-15 conflict → candidate; imported approver cannot approve; rollback new release | **Pass** | | `test_conflicting_import…`, `test_claimed_approval…`, `test_earlier_release…` | |

## §4 Request intake & documents (P0) — not started

| Req | Existing Nexus capability (discovery 2026-12-11) | Gap |
|---|---|---|
| REQ-01 request from approved PIF line, idempotent | `programme_documents` (title, word_count, translation_required, source_language, target_languages, budget_line text), `Programme::isApprovedOrAmended()`; idempotent-link precedent `ProgrammeService::sendToProcurement` (409 if linked). Amendments re-create document rows. | TranslationRequest entity, PIF adapter keyed on approved programme + document lineage |
| REQ-02 request metadata, draft save | Departments, programmes, `workplan_events` exist | Entity + validation |
| REQ-03 multi-file upload, quarantine, scan, immutable version IDs | `DocumentStorageService` (private disk, sha256, quarantine, versions, download tokens), `UploadContentSniffer` | **B-04** AV driver defaults to `null` |
| REQ-04 per-document targets, no source=target, no duplicate job | — | Job schema + unique active scope |
| REQ-05 async extraction, word count, confidence | `DocumentTextExtractor` (no word counting; weak PDF/no PPTX/XLSX) | Word counter + human verification |
| REQ-06 duplicate detection by hash without leakage | `DuplicateDocumentDetector` (procurement intake) | Scope-aware reuse |
| REQ-07 service types | — | Enum + rate basis |
| REQ-08 server-generated immutable refs | `LpoSequenceAllocator`, `ContractNumberAllocator` patterns | Allocator |
| REQ-09 new source version → stale jobs | Document versioning exists | Impact assessment |
| REQ-10 withdraw/reject/cancel with reasons | — | State machine |

## §5 Procurement & funding (P0/P1) — blocked on E0-02

| Req | Existing capability | Gap |
|---|---|---|
| PRC-01 route external work to procurement with funding | `ProcurementService` lifecycle, `WorkflowService::initiate` | Adapter; **B-01** |
| PRC-02 sourcing evidence, RFQ, evaluation, COI | `TenderService`, `SealedBidService`, `ProcurementCoiService`, evaluation controller | Link translation request ↔ procurement ID |
| PRC-03 effective-dated policy profiles | `ProcurementPolicyProfileService` (**not effective-dated**; overwrites tenant settings) | Policy snapshot per decision; **B-01** |
| PRC-04 supplier eligibility, languages | `SupplierEligibilityService::evaluate`; category `translation_interpretation` | **No language-pair/specialism fields, no rate cards** |
| PRC-05 work order | `PurchaseOrderService::create/issue` (needs procurement request) | Translation work-order mapping |
| PRC-06 change requests / reapproval | `ContractLifecycleService` amendments | — |
| PRC-07 aggregation / splitting | `ProcurementService::detectSplitPurchase` (heuristic) | Translation-aware aggregation |
| PRC-08 internal assignment path | — | Internal path without PO |
| PRC-09 (P1) framework call-offs | `ContractFrameworkService::createCallOff` (**ceiling check not locked → race**) | Fix before reuse (AT-04) |

## §6–§9 Assignment, progress, QA, finance (P0) — not started

| Area | Reqs | Existing capability | Gap |
|---|---|---|---|
| Assignment & state axes | ASN-01..05 | WorkflowEngine (approval chains), AuditLog | Job/WorkPackage schema, 6 separate state axes, transition audit + optimistic locking (E1-01) |
| Progress & portal | PRO-01..05 | Supplier portal scoped by `vendor_id`; `NotificationService` (outbox, idempotency key, locale templates); scheduler pattern | Milestones, reminders, extension flow; **B-07** supplier MFA |
| Deliverables & QA | QA-01..06 | `GoodsReceiptService` (goods-oriented) | Submission/review/issue entities, independent reviewer, rubric (4.55 formula) |
| Costing & payment | FIN-01..07 | `BudgetCommitmentService` (locked, idempotent reservations — reuse), `InvoiceService` (**no duplicate invoice key**), three-way match | Decimal costing, invoice-line matching to accepted scope, voucher pack; **B-01**, **B-03** |

## §12, §15–§16 Repository, security, reports

| Area | Reqs | Status |
|---|---|---|
| Repository & readiness | REP-01..03 (P0), REP-04..08 (P1/P2) | Not started |
| Security P0 (§15) for the register | object-level checks, tenant scoping, upload/formula hardening, audit | Done for `/language/*` after review remediation (see test-results.md) |
| Reports & notifications | §16 | Not started |
| UI (§3) UI-10 terminology workspace | EN/FR/PT UI | Not started (API-only slice) |
