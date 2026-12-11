# SADC PF NEXUS
## Translation & Institutional Language Services
### Product Requirements Document | v1.0 | 9 December 2026
**Status:** Proposed development baseline — not policy approval  
**Product:** SADC PF Nexus | Procurement → Translation Services  
**Audience:** Secretariat, Finance and Corporate Services, Procurement, language reviewers, ICT and development team.

## 1. Executive summary and product mandate
Build an integrated workspace for requesting, procuring, assigning, tracking, reviewing, accepting and paying for translation services, and for retaining approved institutional language knowledge. Support internal and external translators, English, French and Portuguese in all six directions, multiple documents and independent target-language assignments. Additional languages must be configurable. Do not create a second procurement or financial ledger.

**Problem:** Staff need reliable visibility of who has a document, which version is assigned, when each language will be ready, what was authorised, what was delivered, whether it is acceptable, what it costs and whether it has been paid. Institutional terminology must not be lost when a provider changes. Delays and defects must be attributed fairly.

**Institutional basis:** Constitution (4 November 2023), Article 31, establishes English, Portuguese and French and allows additional languages determined by the Plenary Assembly. Rules of Procedure (5 November 2019), Rule 22(2)(m), gives the Secretary General responsibility for translation of official documents. PIF template, section 5, already captures documents, word counts, translation needs and budget line; section 8 captures authorisations. Accounting Policies and Procedures Manual (October 2012), sections 9.1.1 and 10.2, provides for approved suppliers, supplier performance records and invoice/supporting-document verification. Sida Procurement Provisions (August 2018), sections 1, 3.4, 5.1 and 7, address fair competition, disclosed award criteria, valuation and contracts; apply only when the relevant funding terms require them. These sources justify the design, not new delegated authorities or procurement exemptions.

**Design decisions:** One reusable professional-services core with a specialised translation workspace; one document version → many language jobs; separate translation, quality, financial and publication states; authoritative terminology published only after review; no autonomous AI publication, supplier award or payment. The PRD uses proposed requirements and defaults that require stakeholder sign-off, not a claim of existing implementation.

**Success definition:** A staff member can submit a multi-document, multi-language request; an authorised officer can assign it through compliant procurement; the translator can report and evidence progress; an independent reviewer can accept or return it; finance can reconcile authorised costs and accepted work; the approved translations and terminology can be reused. Every step is traceable.

**Release priorities:** P0 = required for production pilot; P1 = next operational release; P2 = advanced capabilities. All P0 controls are release gates, not optional UI enhancements.

---
## 2. Scope, actors and outcomes
### Scope by release
| Priority | Capability | Outcome |
|---|---|---|
| P0 | Intake, uploads, versioning, internal/external assignment, existing procurement integration | Controlled requests and allocation |
| P0 | External portal, progress, deadlines, revisions, QA and ratings | Accountable delivery |
| P0 | Cost estimates, authorised work orders, service acceptance, invoice reconciliation | Financial control |
| P0 | Master terminology, style guide, language approval, imports/exports, snapshots | Institutional consistency |
| P0 | Repository, readiness matrix, reports, audit and secure access | Visibility and institutional records |
| P1 | Framework call-offs if approved, advanced capacity, historical parallel corpus, terminology checks, API | Operational efficiency |
| P2 | Translation memory, CAT integration, segment editor, controlled AI, forecasting | Reuse and intelligence |

**Out of scope:** live interpretation scheduling, interpreter equipment, replacing ACCPAC, automatic legal certification, general-purpose machine translation platform, public marketplace, autonomous tender decisions, general-purpose document publishing. Interpretation and other professional services may reuse the core later. No production system rebuild or destructive migration is authorised by this document.

### Personas and responsibilities
| Persona | Primary responsibility |
|---|---|
| Requester / author | Provide stable source, requirements, language needs, respond to queries |
| Head of department | Confirm need and priority where required |
| Translation coordinator | Triage, allocate authorised jobs, monitor deadlines, resolve blockers |
| Procurement officer | Source suppliers, document selection, issue authorised work orders |
| Finance / DFCS | Verify funding, commitments, invoice and payment controls within authority |
| Secretary General / delegated authority | Approve in accordance with effective policy |
| Internal translator | Deliver assigned work without external procurement |
| External translator / agency manager | Accept, track, deliver authorised jobs; agency delegates only to approved named staff |
| Language reviewer / legal reviewer | Independently assess quality and resolve terminology; legal review for designated high-risk jobs |
| Documentation / publishing officer | Archive and release authorised versions |
| Auditor / system admin | Read audit evidence / configure system; neither role gains automatic business approval rights |

**Operational KPIs (proposed pilot targets):** 100% external jobs have valid authority evidence; 100% accepted jobs link to the exact source and deliverable version; 100% final invoice lines trace to authorised payable work; at least 95% active assignments have current progress within the configured cadence; at least 90% first-pass acceptance and on-time delivery as improvement targets after baseline measurement. Measure by language, complexity, programme and supplier, not just organisation-wide averages. Establish 12-month spend and volume baseline before claiming savings.

---
## 3. Information architecture and screen inventory
### Navigation and access
Procurement → Translation Services: Overview; My Requests; Translation Register; Assignments; Translator Directory; Reviews & Ratings; Master Terminology; Style Guide; Repository; Reports; Settings. External users enter a separate supplier portal with My Assignments, Availability, Messages, Deliverables, Invoices and Reference Library. Show only modules and actions permitted by role and object scope.

| Screen ID | Screen | Required interaction and information |
|---|---|---|
| UI-01 | Overview | Counts, costs, active jobs, overdue/at-risk, missing language versions, filters and drill-down |
| UI-02 | Request wizard | Source upload, document metadata, languages, requirements, deadline, programme/funding, review before submit |
| UI-03 | Register | Search, saved views, sorting, pagination, status/language/owner filters, CSV/XLSX/PDF exports |
| UI-04 | Request detail | Source versions, target jobs, timeline, approvals, financial summary, attachments, related PIF |
| UI-05 | Allocation board | Unassigned, active, blocked and due; translator availability, contract eligibility, load, authorised assign/reassign |
| UI-06 | Job detail | Source version, named translator/supplier, work order, milestones, delivery history, comments, deadline and review |
| UI-07 | Translator portal | Accept/decline, download, milestones, questions, extension, upload, corrections, invoice and own rating response |
| UI-08 | Review workbench | Side-by-side files, checklist, issue annotation, severity, version history, accept/return, rating |
| UI-09 | Supplier profile | Languages, specialism, verified credentials, availability, rates, contract links, performance sample size |
| UI-10 | Terminology workspace | Search in EN/FR/PT, term detail, draft edits, evidence, approval queue, release and import preview |
| UI-11 | Style guide / corpus | Versioned rules, aligned documents, candidate terms and segments, permissions |
| UI-12 | Repository / readiness | Language matrix, approved files, version links, publish permissions, missing/stale indicator |
| UI-13 | Finance / reports | Commitments, invoices, accepted work, variance, supplier and programme reports |
| UI-14 | Configuration | Policies, roles, notifications, languages, retention, rubric and audit views |

**UX:** Responsive desktop/tablet/mobile, EN/FR/PT UI strings, accessible keyboard navigation, labelled controls, status text as well as colour, screen-reader progress, localised currency/date/decimal formatting. Autosave drafts; show upload progress, retry, empty/loading/error states, explicit destructive confirmation and recoverable errors. No drag-only action. On mobile, cards replace wide tables; allow accessible list fallback. Internal views follow existing Nexus design system; external portal is minimal, not a copy of the admin console.

---
## 4. Request intake and document management (P0)
| ID | Requirement | Acceptance criterion |
|---|---|---|
| REQ-01 | Create standalone request or generate from approved/eligible PIF documentation line or event | Link existing PIF ID and line; repeated generation does not duplicate requests |
| REQ-02 | Capture requester, department, programme, event, purpose, funding, budget line, priority, confidentiality, delivery date/time, output format and notes | Required fields validated; draft can be saved without approval |
| REQ-03 | Attach multiple DOCX, PDF, PPTX, XLSX, TXT; later XLIFF import | Files quarantined, type and size validated, scanned and assigned immutable version IDs |
| REQ-04 | Capture title, document category, source language, target languages per document, source owner and verified word count | No source=target unless same-language proofreading; duplicate target job prevented |
| REQ-05 | Extract source text, word count and probable language asynchronously; show confidence, extraction status and review | Scanned/failed extraction flagged; human verifies before costing; correction reason recorded |
| REQ-06 | Detect exact duplicates by content hash and suggest authorised existing versions by title/content | No leakage of restricted metadata; reuse decision recorded, not silently deduplicated across access scopes |
| REQ-07 | Support translation, proofreading, revision, editing and optional formatting as explicit service types | Each has scope, rate basis and deliverable expectations |
| REQ-08 | Generate unique request and job references with human-readable suffixes | Server-generated, unique and immutable; retries return same result |
| REQ-09 | Version changes after assignment create a new source version; compare and assess effect | Prior files preserved; affected jobs marked stale/impact pending; no silent replacement |
| REQ-10 | Support withdrawn, rejected, cancelled and returned requests with reasons | No hard deletion of authorised records; release unused commitment by approved process |

**Intake validation:** Target deadline must be feasible or explicitly justified; distinguish translation due date from review/publication due date. Store time in UTC and display Africa/Windhoek by default for internal users. Confidentiality drives access and permitted suppliers. PIF linkage does not imply a translation contract is approved; reuse existing approval evidence only if it covers the actual scope, rate and authority.

**Word count rule:** Define billable scope (body, headers, notes, tables, captions, annexes, tracked changes, embedded images) at quote time. Store extraction method/version, raw count, verified count, billable count and exclusion reason. OCR where authorised; do not use extraction to approve cost without review. Use source words, unless the approved contract explicitly specifies another basis. Partial revision counts use an agreed change scope. No arbitrary conversion of pages to words.

---
## 5. Procurement, funding and contract controls (P0/P1)
| ID | Requirement | Acceptance criterion |
|---|---|---|
| PRC-01 | Route external service requests to existing procurement workflow with funding and policy context | No active external work order without valid approval and funding evidence |
| PRC-02 | Record sourcing method, RFQs, quotations, disclosed criteria, evaluation, award rationale, conflict declarations and exceptions | Evidence linked to procurement ID; restricted tender data never visible to suppliers |
| PRC-03 | Maintain configurable, effective-dated policy profiles: currency, thresholds, aggregate value basis, authorities, donor rules, exception path | Unknown or conflicting policy blocks award until resolved by authorised staff |
| PRC-04 | Reuse supplier register, contracts and rates; verify status, language qualifications, confidentiality and availability | Expired/suspended/ineligible suppliers cannot receive new work without lawful documented resolution |
| PRC-05 | Issue work order referencing approved procurement, source version, target, scope, rate, cap, currency, deadline, acceptance criteria and terms | Award/work order authorised before external access to working documents; approved RFQ samples handled separately |
| PRC-06 | Amend scope, cost, deadline, supplier or source through change request; reapprove if rules require | Original approvals remain immutable; no silent changes or backdating |
| PRC-07 | Aggregate related service requirements across documents/languages/projects per applicable rules | Flag potential splitting; do not confuse independent language jobs with separate procurement thresholds |
| PRC-08 | Internal assignment path with supervisor/coordinator authorisation and capacity checks | No external vendor invoice, PO or payment created for internal staff job |
| PRC-09 | P1: framework agreements and call-offs, where permitted and approved | Check eligible language/service, allocation method, ceiling, expiry and remaining balance atomically |

**Procurement selection:** Optional decision support may show expertise, quality, availability, delivery and price. Proposed exploratory weights 25/25/20/15/15 respectively; do not use these as tender criteria without approval and disclosure. New suppliers with no ratings are unscored, not zero-rated. Do not automatically rank or award on historical ratings. A preferred supplier list is not itself an exception to competitive procurement. Use approved procurement method and recorded selection rationale. Limit price comparison to comparable scope and currencies.

**Policy implementation:** The 2012 accounting manual is an available source, not a verified current threshold configuration. Procurement/Finance must certify effective thresholds, amendments, funder rules, delegation and any framework call-off authority before go-live. Emergency requests have a documented exception path, never an unconditional bypass. Capture effective policy version on each decision.

---
## 6. Assignment and state machine (P0)
| ID | Requirement | Acceptance criterion |
|---|---|---|
| ASN-01 | One job per source version × target language × service type; optionally split into nonoverlapping work packages | Each package has named owner and word scope; final consolidation assigned and checked |
| ASN-02 | Track supplier organisation and named actual translator, assigning officer, issue/accept times, reviewer and due dates | Requester can see authorised assignment ownership and latest update |
| ASN-03 | Accept/decline invitation with reason; coordinator can reissue or reassign after approval | Decline never records false acceptance; prior provider access revoked on reassignment |
| ASN-04 | Questions, blockers, partial delivery, extension requests, escalation and handover | Deadline changes need approval; original due date preserved |
| ASN-05 | Link glossary and style-guide releases and source version at issue | Updates never mutate historical snapshots; authorised amendment explicitly reissues instructions |

### Separate state axes (server-enforced)
| Axis | States / allowed progression |
|---|---|
| Request | Draft → Submitted → Triage → Authorisation pending → Authorised → Active → Fulfilled → Closed; return/reject/cancel with reason |
| Procurement | Not required (internal) OR Pending → Sourcing → Award approved → Work order issued; amendment pending / suspended / cancelled as applicable |
| Work execution | Unassigned → Offered → Accepted → In progress → Submitted; Declined → Unassigned; Returned → In progress; Cancelled / Superseded terminal |
| QA | Not submitted → Review queued → In review → Accepted OR Corrections required → Review queued; Rejected requires reason |
| Finance | Not applicable OR Uncommitted → Committed → Invoice received → Verified → Approved for payment → Paid; partial and disputed tracked by line |
| Publication | Not ready → Ready → Release authorised → Published → Withdrawn / Superseded |

**Guards:** Only approved external orders can be offered. Only assigned users can accept or submit. A clean uploaded final deliverable is required for submission. Review is tied to a specific submission; correction invalidates its prior QA decision. Accepted file revisions require renewed review. Finance and publication cannot infer approval from 100% work progress. Close only once all required jobs are accepted or formally cancelled/waived, financial obligations are resolved and archive is complete. Overdue, at risk, blocked and stale are computed flags, not mutually exclusive lifecycle states. Every transition records actor, timestamp, reason, previous/new state and correlation ID; optimistic locking prevents overwrites.

---
## 7. Progress, deadlines and translator portal (P0)
| Milestone | Proposed contribution | Required evidence |
|---|---:|---|
| Source received / assignment accepted | 5% | System acceptance event |
| Preparation / terminology reviewed | 5% | Checklist or preparation note |
| First half translated | 35% | Section or word-range progress evidence |
| Second half translated | 35% | Remaining scope evidence |
| Self-review and formatting | 15% | Completion checklist |
| Final delivery uploaded | 5% | Valid clean final submission |

**Progress algorithm:** Sum completed milestone weights, capped at 100%. Each milestone has status, completion time, actor and evidence. Enforce prerequisites or an authorised reason for exception. Display self-reported versus evidenced progress explicitly; show last update and freshness. Do not infer actual progress from elapsed time. Track translation progress separately from QA completion and publication readiness. Rework can reopen milestones; preserve history. For large jobs use agreed source-word scope per package; overall progress = sum(job progress × verified source-word scope) / sum(scope), excluding formally cancelled scope. If counts unknown, show not available or explicitly labelled equal-weight estimate. Multiple target languages each represent a separate workload.

| ID | Requirement | Acceptance criterion |
|---|---|---|
| PRO-01 | Milestone updates, evidence, comments, estimated completion and blocker | Unauthorised updates rejected; progress recalculated server-side |
| PRO-02 | Deadline reminders (proposed 72/48/24 h), stale cadence (proposed 48 h active), overdue and escalation | Scheduled idempotent notifications; suppress completed/cancelled jobs; timezone correct |
| PRO-03 | Extension request with reason, revised delivery, impact and decision | Store original, revised and approved dates; rebase reminders, retain original SLA metric |
| PRO-04 | Portal supports secure invite, MFA, scoped download, accept, decline, progress, messages, submissions, invoice and rating response | External user sees only their assigned/authorised records; no supplier comparisons or internal comments |
| PRO-05 | Show workload and estimated capacity by language, active job deadlines, availability and leave | P1 recommendations explain constraints; no automatic allocation |

**Risk rules:** At risk if forecast exceeds deadline, source is stale, blocker is open or remaining time is below configurable buffer. Overdue if delivery is required and not validly submitted by approved due time; QA overdue uses separate deadline. Track requester delay, supplier delay, reviewer delay and approved scope change separately. Notify coordinator when blocked; escalate urgent jobs to designated management. Email notifications contain a secure link and minimal metadata, not confidential attachments. Portal does not require translators to edit in Nexus at P0; CAT tools remain usable subject to data policy.

---
## 8. Deliverables, quality assurance and ratings (P0)
| ID | Requirement | Acceptance criterion |
|---|---|---|
| QA-01 | Upload partial/final deliverable with language, source version, format, translator and submission type | Reject unsafe files; store immutable submission and revision number |
| QA-02 | Reviewer assigned independently; legal/technical reviewer required for configured high-risk categories | Translator cannot accept own work; reviewer has relevant language permission |
| QA-03 | Side-by-side source/target access, completeness checklist and structured issues (location, category, severity, note, proposed correction) | Issues linked to submission; unresolved critical issues block acceptance |
| QA-04 | Accept, return for corrections or reject with evidence and reasons | Return creates revision cycle and due date; previous submissions retained |
| QA-05 | Create service acceptance certificate or existing Nexus receipt equivalent for accepted scope | Reference job, source/delivery version, accepted quantity, reviewer, date, sign-off |
| QA-06 | Rate accepted or formally closed failed jobs using versioned rubric; include justified scores and supplier response | No silent changes; review and appeal create new revisions; rating never directly authorises payment or award |

### Proposed five-star rubric
| Criterion | Weight | Evidence / scoring basis |
|---|---:|---|
| Accuracy and preservation of meaning | 30% | Reviewer checks fidelity and legal intent |
| Institutional / technical terminology | 20% | Approved glossary, context and justified exceptions |
| Timeliness | 20% | Original and approved adjusted deadlines, attributable delay |
| Grammar and readability | 15% | Language reviewer assessment |
| Formatting and completeness | 10% | Required sections, tables, headings, deliverables |
| Communication | 5% | Responsiveness and documented clarification |

**Formula:** weighted stars = sum(weight × criterion stars)/100; retain full precision, display two decimals, show sample count. 5 = excellent; 4 = minor corrections; 3 = acceptable; 2 = substantial corrections; 1 = unacceptable. Criteria-specific anchors and time thresholds approved before pilot; missing rating is null, not zero; require all six for a published composite unless approved rubric defines an explicit N/A rule. Example 5/4/5/4/4/5 gives 4.55/5. A critical mistranslation, omitted material or wrong legal meaning blocks acceptance even if composite is high. Ratings remain separate from QA gate. Capture first-pass outcome, revisions, final outcome and dispute status. Aggregate final valid evaluations by language/service and period with count, not a misleading average of averages. Store historical rubric version. Low scores require evidence; supplier may respond; independent adjudicator resolves dispute without erasing original.

---
## 9. Costing, service acceptance and payment (P0)
| ID | Requirement | Acceptance criterion |
|---|---|---|
| FIN-01 | Estimate by verified quantity × approved unit rate or fixed fee; support word/page/hour/document, proofreading, currency, tax and approved charges | Decimal arithmetic, contract rate snapshot, explicit rounding and tax rules; no floating-point currency calculations |
| FIN-02 | Track estimated, authorised, committed, accepted, invoiced, paid, credited and outstanding amounts separately | No double counting; ledger owner is existing Finance/Procurement system |
| FIN-03 | Reserve funding/contract capacity via existing authoritative service before order issue | Concurrent orders cannot exceed available limit; failure leaves order unissued |
| FIN-04 | Match invoice line to supplier, work order, accepted scope and applicable contract terms | Duplicate supplier invoice reference flagged; overbilling and wrong currency blocked for resolution |
| FIN-05 | Handle approved staged payments, partial acceptance, disputes, amendments, cancellation fees, credit notes and refunds | Contract terms and authorisation required; no assumption all payments are final |
| FIN-06 | Finance verification and authorised payment approval; import payment reference/date from existing accounting process | No direct bank payment; reconciliation and retry safe; never mark paid from invoice upload |
| FIN-07 | Export voucher support pack with request, funding, sourcing, approvals, order, accepted files/certificate and invoice | Evidence links resolve for authorised audit users; preserve snapshot and hash |

**Illustrative costing:** 12,500 EN words → FR at N$1.20 = N$15,000; → PT at N$1.30 = N$16,250; total N$31,250 before taxes/approved additions. Aggregate for sourcing/valuation according to applicable rules, even though two jobs are tracked separately. These are sample rates, not actual approved tariffs. A verified 1,500-word revision can be separately costed only under approved contractual scope; review surrounding context.

**Reconciliation:** Budget available = authorised budget minus posted actuals minus outstanding commitments (use authoritative ledger definitions to avoid counting invoiced commitments twice). Contract availability = approved ceiling minus amounts already consumed/reserved under applicable contract rules. Capture original and reporting currency, approved FX rate/source/date when needed. Actual paid only from finance confirmation. Use 1 April–31 March reporting year, as specified in accounting manual section 1.7. Sage ACCPAC is the known accounting context; integration interface and posting permissions require confirmation. P0 can use a controlled export/reconciliation workflow if a reliable API is unavailable.

---
## 10. Master Translation Register and style guide (P0)
**Purpose:** The authoritative institutional register stores concepts rather than isolated word pairs. A concept can have multiple language equivalents, preferred/allowed/deprecated variants, context and usage constraints. English is not always the source language. All six directions must resolve through concept IDs and language-specific approvals, without assuming synonyms are interchangeable.

| ID | Requirement | Acceptance criterion |
|---|---|---|
| MTR-01 | Create concept with stable ID, domain, definition/context, notes and source reference | Same surface word can have multiple distinct meanings; concept ID immutable |
| MTR-02 | Store per-language preferred form, alternatives, abbreviation, grammar/case, forbidden/deprecated forms and evidence | Approval is per language/variant, not entire row automatically |
| MTR-03 | Search accents/case-insensitively while preserving original strings; filter domain, language and state | EN/FR/PT search returns relevant concepts; restricted evidence remains hidden |
| MTR-04 | Translator suggests new term or change from job with reason and cited passage | Suggestion enters review queue; cannot directly modify published register |
| MTR-05 | Language reviewer approves/rejects with source evidence and effective date; author and approver separated | Draft/rejected entries excluded from authoritative API and compliance checks |
| MTR-06 | Publish immutable register release and style guide release; retain prior snapshots | Assignments pin release ID; rollback issues new release, not history rewrite |
| MTR-07 | Resolve conflicting translations by context, authority, date and review; log rationale | Conflicts never auto-overwrite preferred term; unresolved candidates visible only to authorised reviewers |
| MTR-08 | Versioned style guide for spelling, names, titles, acronyms, dates, figures, formatting, gender-sensitive language and legal numbering | Rules have language, example, evidence, approval and effective dates; Portuguese orthography to confirm |
| MTR-09 | Attach relevant approved glossary, export full approved release if permitted; show draft entries separately | If no approved entry exists, do not present draft as institutional standard |

**Term lifecycle:** Draft → Submitted → In review → Approved / Rejected → Published → Deprecated / Superseded. Amendments create revisions; only approved language values are published. Approval requires named authorised reviewer and evidence, ideally an official multilingual document reference including version/page/paragraph. A language value may be published while another is still draft; no implied translation for missing approved target. Initial v0.1 entries are candidates, not an adopted standard.

---
## 11. Master-file import/export and migration (P0)
**Existing seed assets:** SADC_PF_Master_Translation_Register_v0.1.xlsx and SADC_PF_Master_Terms_v0.1.csv. The workbook contains Start here, Master Terms, Style Guide, Change Log, Translation Memory and Import Rules. The CSV is UTF-8 with BOM; its 14 columns map below. Both are working drafts. Import Master Terms only by default; style guide and change/segment sheets are separate typed imports or templates, not ordinary term rows.

| Existing field(s) | Target mapping / rule |
|---|---|
| term_id | concept.external_id; required, unique; retain MTR IDs |
| domain | controlled taxonomy; unknown values staged for mapping |
| en, fr, pt | language variants; retain Unicode and punctuation; EN also requires review for formal publication |
| fr_status, pt_status | staging status; Draft remains Draft; claimed approvals not trusted |
| usage_note | concept usage/context note |
| en_source_reference | EN evidence reference; not automatic approval |
| fr_evidence, pt_evidence | language evidence; reference must be verified |
| fr_approved_by, pt_approved_by | historical metadata only; never grant approval by imported name |
| revision | incoming source revision, validate; internal revision generated server-side |

| ID | Requirement | Acceptance criterion |
|---|---|---|
| IMP-01 | Upload XLSX/CSV, validate sheet/header, encoding, row count, types, IDs and language values | Preview mapping, row-level errors, duplicates, missing values and status warnings |
| IMP-02 | Dry run before import; classify new, unchanged, changed, conflicting and invalid | No database changes during preview; download error report |
| IMP-03 | Explicit commit by authorised user; transactional batch with import ID and input hash | Repeated identical file is idempotent; conflicts staged, not silently overwritten |
| IMP-04 | Import never publishes or transfers reviewer authority; review candidates separately | All seed FR/PT entries remain draft until approved; EN status also controlled |
| IMP-05 | Export approved release or authorised working register to XLSX/CSV, later TBX | Include release, language status, context, evidence policy; escape spreadsheet formula injection |
| IMP-06 | Rollback via audited compensating revision; no deletion of published versions | Prior job snapshots and audit links still resolve |

**Migration plan:** Inventory current terms and Nexus modules; back up database and files; test in staging; run import preview; verify counts, accents and stable IDs; resolve errors and duplicates; import draft; language reviewers validate against official EN/FR/PT parallel texts; publish first release only after sign-off. Do not clean unrelated system data or overwrite existing supplier, PIF, asset or payroll records. Initial QA should confirm all 80 seed concepts and 160 draft FR/PT values, subject to any validated duplicate or invalid rows reported by import.

---
## 12. Repository, historical corpus and translation memory (P0–P2)
| ID | Requirement | Acceptance criterion |
|---|---|---|
| REP-01 | Store canonical document record and immutable versions, with target-language accepted versions linked to exact source | Search by title, language, version, event, programme, classification and approval state |
| REP-02 | Readiness matrix for meeting pack: required language × required document version | Ready only when accepted and release-authorised as required; stale/missing separate; correct denominator |
| REP-03 | Publish through existing authorised document distribution workflow; do not expose drafts | Restricted content stays restricted; withdraw/supersede with traceability |
| REP-04 | P1: upload aligned EN/FR/PT historical documents with provenance and matching edition | Mismatched edition or missing language flagged; no fabricated alignment |
| REP-05 | P1: extract candidate terms and parallel segments with confidence, page/section and evidence | Reviewer validates; no automatic glossary publication or memory approval |
| REP-06 | P2: translation memory (TM) stores approved source/target segments, context, language direction, document version, reviewer, classification, reuse rights | Exact/fuzzy matches are suggestions; permission and context filters applied before retrieval |
| REP-07 | P2: TMX/TBX/XLIFF interoperability, CAT integration and optional segment editor | Round-trip test preserves IDs, tags, context and Unicode; invalid imports quarantined |
| REP-08 | P2: reuse analytics, agreed billable new/repeated/fuzzy words | Savings only measured against documented baseline and contract pricing; no claimed savings from matches alone |

**Historical corpus priority:** Constitution, Rules of Procedure, adopted Model Laws, communiqués, resolutions, standing committee and EXCO reports, strategy and policy documents. Prefer official same-version language sets. A publicly available document is not automatically an approved translation or unrestricted reuse corpus. Check contractual IP rights, confidentiality and permitted reuse. Align paragraphs/segments and preserve provenance; translation memory differs from term glossary and full document library. Restricted segments must not cross into public outputs or other supplier contexts.

**Optional AI (P2):** authorised processing only; use approved terminology and style release, compare numbers/omissions, flag inconsistencies, suggest translations and human-reviewed alignments. Record provider/model/version, policy decision, input/output provenance and reviewer. Treat documents as untrusted inputs; no embedded instruction execution, tool actions or automatic awards. No confidential upload to public AI/CAT services without explicit approval and suitable contractual controls. Human review mandatory for official documents. Model output never becomes approved terminology without review. P0 works without AI.

---
## 13. Architecture, integrations and domain data model
**Architecture:** Extend existing Nexus modular backend, auth, RBAC, audit, files, procurement and notifications. Use transactional relational records for business state; private object storage for documents; asynchronous workers for malware scan, extraction, reminders, reports and later alignment; authorised search index; outbox for reliable cross-module events. Do not choose a replacement stack without inspecting the repository. Use adapters for PIF, finance, supplier, event, identity and publication integration; no duplicated authoritative master data.

| Entity | Key fields and relationship |
|---|---|
| TranslationRequest | id/ref, requester/department, PIF/event/programme, priority, funding, state, deadlines |
| Document / DocumentVersion | document id, version, language, hash, storage key, classification, word counts, source owner |
| TranslationJob / WorkPackage | request/version/target/service, scope words, assignee, supplier, reviewer, deadlines, execution state, row version |
| AssignmentHistory | job, provider/person, offer/accept/revoke times, reason, work order |
| ProcurementLink / WorkOrder | existing procurement/contract IDs, policy snapshot, authorised scope, quantities, financial cap, currency |
| Milestone / ProgressEvent | job/package, rubric weight, status, actor, evidence, estimate, timestamp |
| Submission / Review / ReviewIssue | job, file/version, type, reviewer, QA outcome, issue severity/location, resolution |
| ServiceAcceptance / Rating | job/submission, approved scope, sign-off, rubric version, criterion scores, appeal |
| SupplierLanguageProfile | existing supplier/user IDs, language direction, speciality, qualifications, capacity, availability |
| InvoiceLink / CommitmentLink | existing finance IDs, order/acceptance lines, quantities, amounts, status, reconciliation ref |
| TermConcept / TermVariant | stable concept, language, preferred/alternate form, context, state, revision, evidence |
| TermProposal / TermRelease | candidate, reviewer, decision, release manifest and hash, effective date |
| StyleRule / StyleRelease | language, rule, revision, approval, release membership |
| CorpusDocument / TMUnit | parallel version links, segments, direction, context, classification, evidence and reuse rights |
| AuditEvent / Notification | actor, action, object, previous/new state, correlation, delivery status, time |

**Integrity:** FK constraints; unique active job scope and immutable version hashes; enforce unique external IDs and supplier invoice key with appropriate organisation scope. Decimal money and integer counts; nullable unknowns; UTC timestamps; versioned states, ratings, policies and release manifests. Soft-delete drafts where allowed; retain authorised records subject to retention policy and legal hold. Scope access by entity and classification; inherited permissions are checked at retrieval, not only UI.

---
## 14. API contracts and integration behaviour
Illustrative REST routes below must be adapted to the existing Nexus conventions. All mutations require authenticated actor, server-side permissions, input validation, concurrency/version checks and audit. Use idempotency keys for create/submit/issue/import/payment callbacks. Return structured errors with field, code, correlation ID; no confidential details in error body. Paginate, filter and scope all collections.

| Method / proposed path | Purpose / guard |
|---|---|
| POST /translation/requests | Create draft with references and documents |
| POST /translation/requests/{id}/submit | Validate complete scope and source; submit |
| POST /translation/documents/{id}/versions | New immutable version; impact assessment |
| POST /translation/jobs/{id}/assign | Valid authorised order or internal authority; named assignee |
| POST /translation/jobs/{id}/accept | Only offered assignee; acceptance event |
| POST /translation/jobs/{id}/progress | Milestone, evidence, note; check prerequisites |
| POST /translation/jobs/{id}/extensions | Request/approve through separate actions |
| POST /translation/jobs/{id}/submissions | Clean file reference and version; submission kind |
| POST /translation/reviews/{id}/decision | Assigned independent reviewer; accepted or returned |
| POST /translation/jobs/{id}/evaluations | Versioned rubric, scores, evidence, dispute support |
| POST /translation/jobs/{id}/invoice-links | Existing finance record and accepted scope |
| GET /language/terms | Approved release by default; draft scope separate |
| POST /language/term-proposals | Create candidate revision with evidence |
| POST /language/releases | Approved variants only; immutable manifest |
| POST /language/imports/preview | Validate file, return import plan and issues |
| POST /language/imports/{id}/commit | Authorised, unchanged preview hash, idempotent |
| GET /translation/reports/{type} | Scope, date range, filters; export job if large |

**Events:** TranslationRequestSubmitted, ProcurementAuthorised, WorkOrderIssued, JobAssigned, JobAccepted, ProgressUpdated, JobBlocked, SourceVersionChanged, DeadlineChanged, DeliverableSubmitted, ReviewReturned, ServiceAccepted, RatingRecorded, InvoiceVerified, PaymentReconciled, TermProposed, TermReleasePublished, DocumentReleaseAuthorised. Include event ID, object ID, schema version, actor, timestamp and correlation; consumers deduplicate and handle retries/out-of-order events; no source content in event payload unless explicitly required. Failed integration must surface actionable status; reconcile with authoritative module; use dead-letter queue and safe replay. Avoid distributed double reservations: use existing atomic reservation API or documented compensating workflow with reconciliation.

---
## 15. Permissions, security, privacy and operational requirements
| Capability | Requester | Coordinator | Procurement/Finance | Translator | Reviewer | Publisher/Auditor |
|---|---|---|---|---|---|---|
| Create request | Own | Scoped | Read scoped | No | No | Read if authorised |
| Issue external order | No | No unless delegated | Authorised role | No | No | Audit only |
| Assign authorised job | No | Yes | Scoped | No | No | Audit only |
| View source / update work | Own scope | Scoped | Need-to-know | Own job only | Assigned review | Scoped |
| Accept quality / rate | Feedback only | Assign reviewer | Read scoped | No | Independent | Audit only |
| Approve term / publish release | Suggest | Manage queue | No | Suggest | Language authority | Designated release role |
| Verify invoice / pay status | Read scoped | Read scoped | Separate finance roles | Own invoice | Acceptance only | Audit only |
| Publish document | No | Request | No | No | QA only | Designated publisher |

**Security requirements (P0):** Reuse Nexus SSO for staff; expiring invitations and MFA for external accounts; deny by default, object-level checks on every API, search result, attachment, export and signed URL issuance. Prevent IDOR, privilege escalation, CSRF/XSS, injection, malicious uploads, archive bombs, path traversal and formula injection. Validate MIME/magic bytes, quarantine files, malware scan, use private storage and short-lived signed links; immediate revocation of new access on reassignment, bounded expiry of issued links or proxy for high sensitivity. Encrypt in transit and at rest; log downloads, exports, approvals and policy changes; no document content, secrets or full personal information in logs. Separate supplier-facing messages from internal notes. Classifications public/internal/confidential/restricted; require NDA and approved processing environment. Do not index restricted text in unauthorised shared search/AI services. Admin break-glass access time-limited, justified and audited; no automatic rights to approve.

**Proposed nonfunctional targets:** p95 interactive metadata requests ≤2 s at agreed pilot load (initial test 50 concurrent staff/portal users); asynchronous large processing, upload limit configurable (initial 100 MB/file pending infrastructure review), progress/status polling with backoff; 99.5% monthly availability excluding agreed maintenance; RPO ≤24 h, RTO ≤8 h subject to ICT sign-off. Test restore of DB, objects, manifests and audit together; verify orphan detection. Monitor queue backlog, file scan failures, notification errors, API latency, integration reconciliation and unusual access. Accessible UI aligned with WCAG 2.2 AA target; UTF-8 everywhere. Retention configurable by donor/policy/classification; legal hold overrides scheduled disposal. Confirm applicable contractual, privacy and records obligations before production.

---
## 16. Dashboards, reports and notifications (P0/P1)
| Metric / report | Definition / drill-down |
|---|---|
| Requests and assignments | Count distinct request IDs and job IDs separately, by stage and owner |
| Active / overdue / at risk | Computed flags using approved deadlines, submission and forecast; show separate QA backlog |
| Progress freshness | Active jobs with update within configured window / eligible active jobs |
| On-time delivery | Valid final submission by original due date and separately adjusted due date; report excluded causes |
| First-pass acceptance | First reviewed final submission accepted / jobs with first review decision |
| Quality performance | Mean valid weighted stars and count by supplier/language/service; show unresolved disputes separately |
| Workload and concentration | Remaining verified words by provider; supplier share of committed/paid spend by period |
| Cost per word | Comparable accepted billable word work only, same currency/reporting conversion; exclude fixed fees unless separate derived view |
| Expenditure and commitments | Estimated, authorised, committed, invoiced, paid, credits and remaining balance; by funding/programme/language |
| Contract utilisation | Committed/consumed amount against approved ceiling; expiry and remaining capacity |
| Meeting readiness | Ready required language-document pairs / all required pairs, exact current version |
| Terminology report | Counts by language approval state, release, pending changes, conflicts and age |
| QA issue report | Critical/major/minor by category, revision cycle, reviewer and resolution |
| Audit / donor report | Procurement references, policy snapshots, authorisations, acceptance, invoice links and export history |

**Filters:** Financial year, date range and date basis, department, PIF, project/funding source, event, source/target language, service, supplier/translator, reviewer, status and confidentiality subject to permission. Show denominators, as-of time, exclusion rules and drill-through. PDF, XLSX, CSV and print layouts; large reports asynchronous; export has same access control as UI. Distinguish actual and illustrative data. No automatic supplier blacklist from scores.

**Notifications:** On request submitted, approval needed, assigned/offered, accepted/declined, source change, blocker, extension decision, approaching/overdue deadline, submission, review return, acceptance, invoice discrepancy/payment reconciliation, term proposal/review/release and contract expiry. Per-role templates in EN/FR/PT; in-app plus email; configurable cadence, escalation and digest; deduplicate by event/job/recipient; retry with failure queue. Urgent notifications cannot be muted where approved policy requires; avoid sending sensitive attachment or full text. Track delivery separately from read/acknowledgement.

---
## 17. Delivery backlog and dependency sequence
| Epic / ticket | Priority | Dependency | Definition of done |
|---|---|---|---|
| E0-01 Existing Nexus discovery | P0 | None | Map stack, routes, entities, auth, approvals, files and finance; approve migration plan |
| E0-02 Policy and role workshop | P0 | None | Signed policy matrix, review and acceptance roles, funding rules |
| E1-01 Schema and state machine | P0 | E0 | Migrations, constraints, transition and audit tests |
| E1-02 File service and extraction | P0 | E0 | Quarantine, immutable version, verified count, scan tests |
| E2-01 Intake and PIF adapter | P0 | E1 | Multi-doc/language requests; idempotent PIF links |
| E2-02 Procurement/finance adapter | P0 | E0,E1 | Valid authorisation, reservation, order, error/reconciliation tests |
| E3-01 Supplier profile and allocation | P0 | E2 | Eligibility, named translator, internal/external paths, reassignment |
| E3-02 External portal and auth | P0 | E1,E3-01 | MFA, scoped access, invite and revoke tests |
| E3-03 Progress and notifications | P0 | E3 | Milestones, deadlines, extensions, retry-safe reminders |
| E4-01 Deliverables and QA | P0 | E3 | Revision, issue severity, independent acceptance |
| E4-02 Rating and appeals | P0 | E4-01 | Weighted score, audit, dispute, sample count |
| E4-03 Invoice reconciliation | P0 | E2,E4-01 | Accepted scope matching, partials, duplicates, payment status |
| E5-01 Terminology data & importer | P0 | E1 | Seed dry run/commit, language review, immutable releases |
| E5-02 Style guide and job snapshot | P0 | E5-01,E3 | Draft/published separation, pinned references, export |
| E6-01 Repository & meeting readiness | P0 | E4-01 | Versioned approved files, stale flags, publication guard |
| E6-02 Reports & admin | P0 | E2–E6 | Scoped reports, metrics, policy and rubric configuration |
| E7-01 Security/UAT/restore pilot | P0 | All P0 | Acceptance gates, backups, training, pilot sign-off |
| E8-01 Framework/capacity/QA automation | P1 | Pilot | Policy-approved call-offs, workload, glossary check |
| E8-02 Corpus and approved terminology API | P1 | E5,E6 | Parallel alignment candidates, approved-only endpoint |
| E9-01 TM/CAT/AI | P2 | E8 | Reuse rights, format round trips, human-reviewed AI |

**Delivery sequence:** E0 first; build E1 foundation; E2/E3 workflow and E5 glossary in parallel when dependencies allow; E4/E6 complete business flow; E7 release gates. P1/P2 not prerequisites for P0 unless explicitly moved into pilot scope. Each ticket must contain owner, estimate after discovery, requirements IDs, migration impact, security cases and reviewer. Do not generate ungrounded fixed delivery dates or budgets before code and team assessment.

---
## 18. Acceptance tests and production gates
| Test | Scenario / expected result |
|---|---|
| AT-01 REQ | Upload two sources with EN→FR/PT; four independent jobs; repeated submit creates no duplicates |
| AT-02 REQ | Scanned PDF extraction fails; verified count required before external costing; malware quarantined |
| AT-03 PRC | Unapproved/expired supplier, missing authority or unknown funding policy cannot issue order |
| AT-04 PRC/FIN | Two simultaneous call-offs exceed remaining cap; at most valid amount reserved; no duplicate commitment |
| AT-05 ASN | External translator can see own job only; agency cannot invite unapproved staff; reassignment revokes old access |
| AT-06 ASN/REP | Source v2 uploaded after v1 job; stale flag and change review; v1 retained, v1 translation not ready for v2 |
| AT-07 PRO | Complete first 3 milestones = 45%; final upload required for 100%; QA still pending |
| AT-08 PRO | Reminder retry does not duplicate; deadline extension preserves original and adjusted metrics |
| AT-09 QA | Critical legal error with 4.8 stars cannot pass acceptance; returned job requires revised submission |
| AT-10 QA | Self-review acceptance denied; 5/4/5/4/4/5 produces 4.55; appeal retains original score |
| AT-11 FIN | 12,500 × 1.20 + 12,500 × 1.30 = N$31,250 before extras; no double commitment |
| AT-12 FIN | Duplicate invoice, excess quantity and unsupported final payment blocked; valid partial contract payment processed through finance |
| AT-13 IMP | Import 80 seed terms; preview makes no changes; draft stays draft; retry does not duplicate |
| AT-14 MTR | FR approved, PT draft: only approved FR available; earlier assignment keeps original release |
| AT-15 MTR | Conflicting term import creates candidate; imported approver name cannot approve; rollback creates new release |
| AT-16 REP | Approved document cannot publish without release permission; language readiness denominator correct |
| AT-17 SEC | Cross-user ID manipulation, direct file URL, search, export and API attempts denied; audit recorded |
| AT-18 SEC | Malicious file, formula payload and injection attempts safely handled; no secrets in logs |
| AT-19 OPS | Restore database + files + audit from backup; reconcile counts, hashes, access and order states |
| AT-20 UI | EN/FR/PT localisation, keyboard and mobile flows, accessibility, error/retry states verified |
| AT-21 INT | PIF/finance outage or event retry leaves recoverable state, no duplicate order or paid status |
| AT-22 P2 | Restricted TM segment not retrieved across access scope; AI output cannot auto-publish |

**Release gate:** Unit, integration, end-to-end, permission and security tests green; zero unresolved critical/high security or financial-control defects; restore tested; policy and language review ownership signed off; no live financial integration until reconciliation proven; approved data migration report; pilot with representative internal/external workflows and all three languages; management/Finance/Procurement/ICT and designated linguistic authority accept results. Record defects, remediation, risk acceptance and rollback plan. Enable via feature flag; use staging and synthetic data first, then controlled pilot. Production rollback disables new jobs and preserves submitted evidence; no destructive schema rollback on live records.

---
## 19. Decisions, risks and implementation handover
| Decision to confirm | Proposed baseline / owner |
|---|---|
| Procurement policies, thresholds, donor precedence, framework rules | Finance/Procurement certify current effective matrix; no hardcoded assumptions |
| Approval routing and service acceptance authority | SG/delegated roles confirm; use existing Nexus workflow engine |
| Language ownership / reviewers / legal review | Designated institutional authority confirms reviewers and segregation |
| Official spelling and terminology | Verify historical multilingual documents; approve EN/FR/PT variants per language |
| External provider access, MFA and NDA | ICT/Procurement confirm identity and contractual controls |
| Contract rates, taxes, revision pricing, word count | Finance/Procurement agree rate units and billing definitions |
| Retention, rights and AI processing | Legal/ICT/donor terms; no public AI processing by default |
| KPI baselines, SLA and reminder cadence | Coordinator/management validate data and thresholds |
| Accounting adapter and payment reconciliation | Finance/ICT confirm ACCPAC capabilities; controlled export fallback |
| Infrastructure capacity and NFRs | ICT validates load, storage, backup, availability and recovery targets |

**Principal risks:** Unreliable self-reported progress → evidence and stale alerts; late source changes → immutable versions and impact assessment; biased scores → qualified reviewers, anchors, sample size, appeal; supplier concentration → monitoring and fair competition; procurement splitting → aggregate valuation; excessive process → reuse PIF data and internal shortcut; confidential leakage → scoped portal, secure storage and rights checks; incorrect institutional terminology → draft staging and verified approval; payment mismatch → authoritative reconciliation; project overreach → P0 first. Document authors, translators and reviewers all contribute to delay metrics; never penalise provider for verified Secretariat-caused delays.

**Developer handover instruction:** Inspect existing Nexus repository and implementation before modifying code. Produce a gap matrix (requirement ID, existing capability, missing capability, implementation file, test) and proposed migration/rollback plan. Reuse existing service interfaces, RBAC, audit and UI components. Implement in dependency order; keep changes backwards-compatible; use feature flags and seed draft master terms only in authorised environment. Build real persistence and server-side guards, not mock-only screens. Run automated tests for each epic and supply evidence. Flag conflicts and missing approvals instead of inventing policies. No production data deletion or unapproved outbound AI integrations. Stop release if a P0 gate fails.

**Source register:** SADC PF Constitution updated 4 November 2023, Art. 31; SADC PF Rules of Procedure updated 5 November 2019, Rule 22(2)(m); Programme Implementation Request (Prison Oversight, October 2025), §§5 and 8; SADC PF Accounting Policies and Procedures Manual (October 2012), §§1.7, 9.1.1, 10.2; Sida Procurement Provisions (August 2018), §§1, 3.4, 5.1, 7; Master Translation Register v0.1 and Master Terms v0.1 (9 December 2026, draft). These are project materials; no current policy amendments or actual system implementation have been independently verified. The proposed PRD is a development baseline, not an approved institutional policy.
