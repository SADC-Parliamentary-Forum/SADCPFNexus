# Translation Services — Verification Evidence

## 2026-12-11 session

Environment: Windows 11, PHP 8.4.4, local PostgreSQL 14.5 (Laragon), database
`sadcpfnexus_test_tls`, `max_locks_per_transaction=1024`. Worktree branch
`feat/translation-language-services` (base `57b04013`).

| # | Check | Command | Result |
|---|---|---|---|
| 1 | Baseline before changes | `php -d memory_limit=2G artisan test tests/Feature/Contracts/ContractClauseTest.php` | **5 passed** (14 assertions) |
| 2 | RED: new terminology tests before implementation | `artisan test tests/Feature/Language` | 28 failed (`PermissionDoesNotExist`), as expected |
| 3 | GREEN: first implementation | `artisan test tests/Feature/Language` | **28 passed** (203 assertions) |
| 4 | Lint | `./vendor/bin/pint --test` on every new/changed PHP file | **passed** |
| 5 | Independent code review (agent) | — | 3 high, 5 medium, 5 low, 6 test gaps; remediated or logged (see below) |
| 6 | Independent security review (agent) | — | 1 high, 6 medium, 5 low; remediated or logged (see below) |
| 7 | Regression: Language + AccessControl + Security + Unit suites | first attempt | Stopped (machine out of memory). Superseded by items 12-16. |
| 8 | Post-remediation syntax + lint | `php -l`, `pint --test` | **passed** |
| 9 | Post-remediation terminology tests | `artisan test tests/Feature/Language` | **38 passed** (266 assertions). The earlier note said 39; the real count is 38. |

| 10 | Settings slice (policy versions, named-reviewer register, rehearsal), tests written after the code, not test-first | `artisan test tests/Feature/Language` | **48 passed** (352 assertions) |
| 11 | Independent code review and security review of the settings slice (agents) | — | Code: 3 high, 5 medium, 2 low. Security: 2 high, 4 medium, 3 low. Fixed: approval by the last editor, unlocked draft edit/discard, lapsed designations (confirm, renewal, permission), eligibility rechecked on confirm, null workflows → 500 error, auditor read, status-transition whitelist, tenant-scoped re-fetch. Logged: H-08, H-10..H-12; RLS remains H-02. 4 tests added. |
| 12 | Settings tests after fixes (run alone) | `artisan test tests/Feature/Language/LanguageSettingsTest.php` | **14 passed** (108 assertions) |
| 13 | Regression: AccessControl | `artisan test tests/Feature/AccessControl` | **83 passed** (441 assertions) |
| 14 | Regression: Security | `artisan test tests/Feature/Security` | **40 passed** (81 assertions) |
| 15 | Regression: Unit | `artisan test tests/Unit` | **153 passed** (965 assertions) |
| 16 | Full Language suite after fixes | `artisan test tests/Feature/Language` | **NOT COMPLETED locally.** Claude Code stopped it (and local Postgres) because the machine was out of memory. Settings tests after the fixes: 14/14; the whole suite before the fixes: 48/48. CI's required PHPUnit check covers the rest before merge. |
| 17 | Web: i18n catalog tests | `node --test lib/i18n/i18n.test.mts` | **31 passed** |
| 18 | Web: all unit/convention tests | `npm run test:unit` | **556 total; 555 passed.** The one failure was my page's `underline` link styles; fixed, and `ux-consistency-p0` re-run: **26/26 passed** |
| 19 | Web: type check of the new page and touched files | `tsc -p` (narrow config) | No errors in new or changed files. A full `tsc --noEmit` was not run locally (memory); CI runs it. |
| 20 | Pint on every changed PHP file | `pint --test` | **passed** |

Note: an earlier AccessControl attempt (61 failed) was invalid. It ran at the same time as another test process on the same test database, and each run dropped the other's tables. Suites must be run one at a time.

### Outstanding verification (do this first next session)

1. Start Postgres:
   `/c/laragon/bin/postgresql/postgresql-14.5-1/bin/pg_ctl -D /c/laragon/data/postgresql-14 start`.
   Close other memory-heavy apps first.
2. `cd api && php -d memory_limit=2G artisan test tests/Feature/Language`. This must pass
   before anything else; the remediation code has only been syntax-checked.
3. Then run the regression set in item 7. Run it **one directory at a time** to stay within
   memory.

### Review remediation map

| Finding | Fix | Test (written, not yet run) |
|---|---|---|
| CR-H1/H2/H3 concurrent approve / propose / commit | `LanguageRegisterLock` on all register writes; partial unique index; unique revision | `test_database_allows_one_approved_preferred_value` (concurrency itself: H-07) |
| CR-M4 re-import after reject not idempotent | `previously_decided` handling | `test_reimport_after_rejection_creates_nothing` |
| CR-M5 import overwrote approved concept metadata | Metadata staged, not applied | `test_metadata_change_on_approved_concept_is_not_applied` |
| CR-M6 N+1 revision query | One grouped `MAX(revision)` query per commit | — |
| CR-M7 approving an alternative superseded other alternatives | Only `preferred` values are exclusive | `test_approving_an_alternative_keeps_other_alternatives` |
| CR-M8 rollback authority | Decision D-18 | existing rollback test |
| CR-L9 manifest hash covered only 6 fields | Hash covers all snapshotted fields | — |
| CR-L12 / SEC-M4 anyone could submit others' drafts | Coordinator, or the author with `propose` | `test_submit_requires_authorship_or_coordination` |
| SEC-H1 sparse-XLSX DoS | Read filter plus bounded `rangeToArray` | `test_sparse_workbook_is_read_within_bounds` |
| SEC-M1 export leaked evidence | Evidence only for `view_working` holders; export audited | `test_export_hides_evidence_without_working_access` |
| SEC-M2 auditors could hold authority | Decision D-19 | `test_auditor_cannot_review_even_when_granted` |
| SEC-M3 zip-bomb check | Entry cap (100), ratio cap (100×), 20 MB total | — |
| SEC-M5 import superseded others' proposals | Staged as a candidate instead | `test_import_does_not_supersede_a_submitted_proposal` |
| SEC-M6 no tenant column / mutable releases | `tenant_id` on entries; `app_user` limited to SELECT/INSERT on release tables | — (RLS policies: H-02) |
| SEC-L1/L2 queue and decide checks | Queue needs review or manage permission; coarse check before lookup | existing tests |
| Remaining lows | Logged as H-01..H-07 in backlog.md | — |
