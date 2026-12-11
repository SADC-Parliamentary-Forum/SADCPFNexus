# Translation & Institutional Language Services

Implementation records for the Translation PRD ([PRD-v1.0.md](PRD-v1.0.md), 9 Dec 2026).

| Record | File |
|---|---|
| Requirements traceability & gap matrix (PRD §19) | [traceability-matrix.md](traceability-matrix.md) |
| Implementation plan & outstanding backlog | [backlog.md](backlog.md) |
| Decisions, assumptions, blockers | [decision-register.md](decision-register.md) |
| Latest verification evidence | [test-results.md](test-results.md) |

## State on 2026-12-11

- Nothing existed for this component before this session (no code, plan or matrix — verified
  in git history and the codebase). Work starts at E0-01.
- **Delivered:** E0-01 discovery (gap matrix) and the Master Translation Register API
  (E1-01 terminology tables + E5-01): import preview/commit of the v0.1 seed files,
  per-language review with author/approver separation, immutable releases with rollback,
  approved-only search, CSV/XLSX export. Behind feature flag `LANGUAGE_SERVICES_ENABLED`
  (default off). **No terminology UI yet.**
- **Editable settings (second slice, same day):** workshop outcomes are now data, not config.
  Effective-dated **policy versions** (procurement profile link, approval workflows,
  internal-capacity limit, turnaround, invoice tolerance, QA, supplier MFA, import-rehearsal
  rule) need a second person to approve and are immutable afterwards. The **named-reviewer
  register** designates reviewers per language and release authorities (two-person
  confirmation, dated, revocable); language authority now comes only from that register.
  **Import rehearsal** runs a full commit against live data inside a rolled-back transaction,
  in place of a staging environment. Web screen: `/procurement/translation/settings`.
- **Not started:** requests/jobs/procurement/QA/finance/repository (see backlog). Procurement
  and finance epics are blocked on the E0-02 policy workshop (decision register B-01).

## Architecture (as built)

Extends the existing Laravel modular backend; no new stack (PRD §13).

```
routes/api/language.php          /api/v1/language/* (inside the authenticated group; EnsureLanguageServicesEnabled)
Http/Controllers/Api/V1/Language TermController · TermImportController · TermReleaseController
Modules/Language/Services        TermImportService (plan → rehearse → commit) · TermReviewService · TermReleaseService
                                 LanguageSettingsService (policy versions · named-reviewer register)
Modules/Language/Import          MasterTermsReader (CSV/XLSX → rows; header, encoding, zip-bomb, bounded read)
Modules/Language/Support         LanguageAuthority (PDP + admin/ICT/auditor rule) · LanguageRegisterLock (pg advisory lock)
                                 TermText (NFC, accent folding, CSV cell escaping) · LanguageRuleViolation (coded errors)
Models/Language                  TermDomain · TermConcept · TermVariant · TermRelease · TermReleaseEntry · TermImport
                                 LanguageServicePolicy · LanguageRoleAssignment
web/app/(app)/procurement/translation/settings   settings screen (catalog lib/i18n/catalog/language.ts; client languageSettingsApi)
```

Data model (`language_term_*`): a **concept** (stable `external_id`, domain, usage note) has
many **variants** (one language value each, with type, evidence, status and revision). A
variant's text never changes; edits are new revisions. A **release** is an immutable snapshot
of every approved variant (`release_entries`, denormalised, with a SHA-256 manifest hash). An
**import** stores the dry-run plan and the file hash.

All register writes take one per-tenant advisory lock (`LanguageRegisterLock`), so imports,
decisions and releases never interleave. Backstops in the database: one approved *preferred*
value per concept and language (partial unique index), a unique revision per slot, and
`app_user` may only SELECT/INSERT release tables.

### API

| Method & path | Permission | Purpose |
|---|---|---|
| `GET /language/terms` | `language.term.view` | Latest published release (approved only); `q`, `language`, `domain`, `release`. `scope=working` needs `view_working`. |
| `GET /language/domains`, `GET /language/concepts/{id}` | view / view_working | Lookup and concept detail with all revisions |
| `POST /language/term-proposals` | `language.term.propose` | Suggestion with reason + cited passage → `submitted` |
| `GET /language/review-queue?language=fr` | `review.fr` or `manage` | Pending values for one language |
| `POST /language/variants/{id}/submit` | `manage`, or author with `propose` | Draft → submitted |
| `POST /language/variants/{id}/decision` | in-force reviewer designation for `{lang}` (register, D-20) | approve (evidence, effective_date, revision) / reject (reason) |
| `POST /language/imports/preview` | `language.term.import` | Dry run of CSV/XLSX; no register change |
| `GET /language/imports[/{id}[/errors]]` | `language.term.import` | Import list, plan, CSV issue report |
| `POST /language/imports/{id}/rehearse` | `language.term.import` | Full commit in a rolled-back transaction; result stored on the import |
| `POST /language/imports/{id}/commit` | `language.term.import` | Apply exactly the previewed plan; `create_unknown_domains`; needs a clean rehearsal of the same plan while the policy's `require_import_rehearsal` is on (default) |
| `GET /language/settings/policy`, `GET /language/settings/policies` | `language.settings.view` or `manage` | Policy in force (or defaults) and version history |
| `POST /language/settings/policies`, `PUT …/{id}`, `POST …/{id}/approve`, `POST …/{id}/discard` | `language.settings.manage` | Draft / edit / approve (not the author or last editor) / discard a policy version |
| `GET /language/settings/assignments`, `GET /language/settings/candidates?search=` | view / `manage` | Register list; people who may be designated |
| `POST /language/settings/assignments`, `POST …/{id}/decision`, `POST …/{id}/revoke` | `language.settings.manage` | Propose (not yourself) / confirm or reject (not the proposer or designee) / revoke |
| `GET/POST /language/releases`, `GET /language/releases/{id}` | view / `publish_release` | Publish or roll back (`rollback_to_release_id`) |
| `GET /language/releases/{id}/export?format=csv\|xlsx` | `language.term.export` | Export; evidence only for `view_working` holders |

No role grants these permissions yet (decision D-06). Grant the operational ones (`view`,
`import`, `manage`, `settings.*`) per user until the role workshop. Review and release authority
is **not** granted that way: designate the person in the register (D-20).

## Migration & rollback plan (PRD §11, E0-01)

1. **Deploy:** the three migrations are additive (`2026_12_11_100000` tables,
   `2026_12_11_100100` permissions plus role sync, `2026_12_11_100200` settings tables,
   rehearsal columns and `language.settings.*` permissions). No existing table is altered and no data
   is deleted. The flag stays **off** in production.
2. **Rehearse:** a staging environment does not exist (B-05). Use the built-in rehearsal
   (`POST /language/imports/{id}/rehearse`): it runs the full commit against live data and always
   rolls back. Commit is refused until a rehearsal of the current plan succeeds (policy default).
3. **Seed:** an authorised coordinator previews `SADC_PF_Master_Terms_v0.1.csv` and checks
   80 rows new, 0 invalid, and 5 unknown domains. They commit with
   `create_unknown_domains=true`. Result: 80 concepts and 240 draft values (80 EN, 160 FR/PT).
   Nothing is approved.
4. **Review:** named language reviewers (B-02) approve values against official EN/FR/PT texts.
   Publish the first release only after sign-off.
5. **Application rollback:** set `LANGUAGE_SERVICES_ENABLED=false`. Routes return 404 and the
   data is retained. **Schema rollback** (`migrate:rollback`) drops the `language_term_*`
   tables, so use it only before any real data exists. On live records, never roll back the
   schema (PRD §18).
6. **Terminology rollback:** publish a rollback release (`rollback_to_release_id`). History
   is never rewritten.

## Resuming work

```bash
# worktree (keeps the unrelated LPO work in the main checkout untouched)
cd D:/dev/SADCPFNexus/.worktrees/translation-language-services
git log --oneline -5

# local Postgres (Laragon) if it is not running:
/c/laragon/bin/postgresql/postgresql-14.5-1/bin/pg_ctl -D /c/laragon/data/postgresql-14 start
# tests use api/.env.testing → database sadcpfnexus_test_tls (max_locks_per_transaction=1024)
cd api && php -d memory_limit=2G artisan test tests/Feature/Language
./vendor/bin/pint --test app/Modules/Language app/Models/Language app/Http/Controllers/Api/V1/Language
```

The worktree's `api/vendor` is a **copy**, not a junction. With a junction, Composer's
autoloader resolves to the main checkout's `app/` and the tests exercise the wrong code.
`api/.env` and `api/.env.testing` in the worktree are local, test-only and untracked.

Next ticket: **UI-10 terminology workspace** ([backlog.md](backlog.md) #1); include a
"Rehearse" button on the import preview.
