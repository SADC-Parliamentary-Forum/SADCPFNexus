/** Pure auth/access helpers - no React or path-alias imports (node:test safe). */
export type AuthAccessUser = {
  roles?: string[];
  permissions?: string[];
};

export type AccessEffectivePayloadLike = {
  permissions?: string[];
  roles?: string[];
};
const ADMIN_ROLES = ["System Admin", "System Administrator", "super-admin", "admin", "Admin"];

/**
 * True if the user has a system administrator role (aligns with backend User::isSystemAdmin()).
 */
export function isSystemAdmin(user: AuthAccessUser | null | undefined): boolean {
  if (!user?.roles?.length) return false;
  return user.roles.some((r) => ADMIN_ROLES.includes(r));
}

/**
 * True if the user has the given permission (or any of the given permissions if array).
 */
export function hasPermission(
  user: AuthAccessUser | null | undefined,
  permission: string | string[]
): boolean {
  if (!user?.permissions?.length) return false;
  const list = Array.isArray(permission) ? permission : [permission];
  return list.some((p) => (user.permissions ?? []).includes(p));
}

export function mergeEffectivePermissions<T extends AuthAccessUser>(
  user: T | null | undefined,
  effective: Pick<AccessEffectivePayloadLike, "permissions" | "roles"> | null | undefined
): T | null {
  if (!user) return null;
  if (!effective) return user;

  return {
    ...user,
    roles: Array.from(new Set([...(user.roles ?? []), ...(effective.roles ?? [])])),
    permissions: Array.from(new Set([...(user.permissions ?? []), ...(effective.permissions ?? [])])),
  };
}

export function canAccessRouteWithEffective(
  user: AuthAccessUser | null | undefined,
  pathOrId: string,
  effective: Pick<AccessEffectivePayloadLike, "permissions" | "roles"> | null | undefined
): boolean {
  return canAccessRoute(mergeEffectivePermissions(user, effective), pathOrId);
}

/** Permission(s) that allow adding/managing assets (add asset, approve requests). */
const ASSETS_MANAGE_PERMISSIONS = ["assets.admin", "assets.manage", "assets.create", "assets.import"];

/**
 * True if the user can add or manage assets (not just view/request).
 */
export function canManageAssets(user: AuthAccessUser | null | undefined): boolean {
  if (!user) return false;
  if (isSystemAdmin(user)) return true;
  return hasPermission(user, ASSETS_MANAGE_PERMISSIONS);
}

export function canManageHandovers(user: AuthAccessUser | null | undefined): boolean {
  if (!user) return false;
  if (isSystemAdmin(user)) return true;
  return hasPermission(user, ["assets.handover.manage", "assets.admin", "assets.manage"]);
}

/** True if the user can raise or complete a disposal workflow. */
export function canDisposeAssets(user: AuthAccessUser | null | undefined): boolean {
  if (!user) return false;
  if (isSystemAdmin(user)) return true;
  return hasPermission(user, ["assets.dispose", "assets.admin", "assets.manage"]);
}

/** True if the user can retire an unused asset (soft-status, never a hard delete). */
export function canRetireAssets(user: AuthAccessUser | null | undefined): boolean {
  if (!user) return false;
  if (isSystemAdmin(user)) return true;
  return hasPermission(user, ["assets.admin", "assets.manage"]);
}

/** True if the user can permanently wipe the register for a fresh bulk upload. */
export function canClearAssetRegister(user: AuthAccessUser | null | undefined): boolean {
  if (!user) return false;
  if (isSystemAdmin(user)) return true;
  return hasPermission(user, "assets.admin");
}

export function canViewAssetFinancials(user: AuthAccessUser | null | undefined): boolean {
  if (!user) return false;
  return hasPermission(user, ["assets.financials.view", "finance.admin", "finance.approve", "finance.export"]);
}

const ASSET_LABEL_PRINT_PERMISSIONS = ["assets.print", "assets.admin", "assets.manage"];

/** True if the user can print Avery/thermal labels from the register. */
export function canPrintAssetLabels(user: AuthAccessUser | null | undefined): boolean {
  if (!user) return false;
  if (isSystemAdmin(user)) return true;
  return hasPermission(user, ASSET_LABEL_PRINT_PERMISSIONS);
}

/** Permission(s) that allow managing the consumables/stock register. */
const STOCK_MANAGE_PERMISSIONS = ["stock.admin", "stock.manage", "stock.create", "stock.edit"];

/** Permission(s) that allow recording stock movements (in/out/adjustment). */
const STOCK_ISSUE_PERMISSIONS = ["stock.admin", "stock.manage", "stock.issue"];

/** Matches API: only stock managers may create categories and units of measure. */
const STOCK_CATALOGUE_PERMISSIONS = ["stock.admin", "stock.manage"];

/**
 * True if the user can add or manage consumable stock items (not just view).
 */
export function canManageStock(user: AuthAccessUser | null | undefined): boolean {
  if (!user) return false;
  if (isSystemAdmin(user)) return true;
  return hasPermission(user, STOCK_MANAGE_PERMISSIONS);
}

/**
 * True if the user can create or edit stock categories and units of measure.
 */
export function canConfigureStockCatalogue(user: AuthAccessUser | null | undefined): boolean {
  if (!user) return false;
  if (isSystemAdmin(user)) return true;
  return hasPermission(user, STOCK_CATALOGUE_PERMISSIONS);
}

/**
 * True if the user can record stock movements (stock-in / stock-out / adjustment).
 */
export function canIssueStock(user: AuthAccessUser | null | undefined): boolean {
  if (!user) return false;
  if (isSystemAdmin(user)) return true;
  return hasPermission(user, STOCK_ISSUE_PERMISSIONS);
}

export function canViewProcurementVendors(user: AuthAccessUser | null | undefined): boolean {
  if (!user) return false;
  if (isSystemAdmin(user)) return true;
  return hasPermission(user, ["procurement.view", "procurement.manage_vendors", "procurement.admin"]);
}

export function canManageProcurementVendors(user: AuthAccessUser | null | undefined): boolean {
  if (!user) return false;
  if (isSystemAdmin(user)) return true;
  return hasPermission(user, ["procurement.manage_vendors", "procurement.admin"]);
}

export function canViewProcurementRfq(user: AuthAccessUser | null | undefined): boolean {
  if (!user) return false;
  if (isSystemAdmin(user)) return true;
  return hasPermission(user, ["procurement.view", "procurement.approve", "procurement.admin"]);
}

/** Salary Advance permission with finance.* fallbacks (mirrors API). */
const SA_PERM_FALLBACKS: Record<string, string[]> = {
  "salary_advance.view": ["finance.view"],
  "salary_advance.create": ["finance.create"],
  "salary_advance.certify": ["finance.approve"],
  "salary_advance.approve": ["finance.approve"],
  "salary_advance.pay": ["finance.approve", "finance.admin"],
  "salary_advance.recover": ["finance.approve", "finance.admin"],
  "salary_advance.export": ["finance.export"],
  "salary_advance.admin": ["finance.admin"],
};

export function hasSalaryAdvancePermission(
  user: AuthAccessUser | null | undefined,
  permission: string | string[]
): boolean {
  if (!user) return false;
  if (isSystemAdmin(user)) return true;
  const list = Array.isArray(permission) ? permission : [permission];
  return list.some((p) => {
    if (hasPermission(user, p)) return true;
    return (SA_PERM_FALLBACKS[p] ?? []).some((legacy) => hasPermission(user, legacy));
  });
}

export function canAccessSalaryAdvances(user: AuthAccessUser | null | undefined): boolean {
  return hasSalaryAdvancePermission(user, [
    "salary_advance.view",
    "salary_advance.create",
    "salary_advance.certify",
    "salary_advance.approve",
    "salary_advance.pay",
    "salary_advance.recover",
    "salary_advance.admin",
  ]);
}

export function canManageSalaryAdvanceFinance(user: AuthAccessUser | null | undefined): boolean {
  return hasSalaryAdvancePermission(user, [
    "salary_advance.certify",
    "salary_advance.pay",
    "salary_advance.recover",
    "salary_advance.approve",
    "salary_advance.admin",
  ]);
}

export function canIssueProcurementRfq(user: AuthAccessUser | null | undefined): boolean {
  if (!user) return false;
  if (isSystemAdmin(user)) return true;
  return hasPermission(user, ["procurement.create", "procurement.approve", "procurement.admin"]);
}

const WEEKLY_REVIEW_PERMISSIONS = [
  "weekly-reports.review-team",
  "weekly-reports.accept",
  "weekly-reports.admin",
  "weekly-reports.return",
];

const WEEKLY_REVIEW_ROLES = ["Secretary General", "HOD", "Director"];

/** Supervisors (HOD/Director/review permission) and the Secretary General - not plain staff. */
export function canReviewWeeklySummaries(user: AuthAccessUser | null | undefined): boolean {
  if (!user) return false;
  if (isSystemAdmin(user)) return true;
  if (user.roles?.some((role) => WEEKLY_REVIEW_ROLES.includes(role))) return true;
  return hasPermission(user, WEEKLY_REVIEW_PERMISSIONS);
}

/** Routes that require system admin (no permission string; admin-only). */
const ADMIN_ONLY_PATHS: string[] = [
  "/admin",
  "/organogram",
  "/analytics",
  "/finance/budget",
];

interface RouteAccessRule {
  path: string;
  permission?: string | string[];
  roles?: string[];
  allowSystemAdmin?: boolean;
}

/** Path prefix or exact path -> required permission(s). Empty = allow any authenticated. */
const ROUTE_ACCESS: RouteAccessRule[] = [
  { path: "/dashboard" },
  { path: "/approvals", permission: ["approvals.inbox.view", "travel.approve", "leave.approve", "imprest.approve", "procurement.approve", "finance.approve", "governance.approve", "hr.approve"] },
  { path: "/assignments/unassigned", permission: ["assignments.issue", "assignments.admin"] },
  { path: "/assignments/escalations", permission: ["assignments.review", "assignments.admin"] },
  { path: "/assignments/review", permission: ["assignments.review", "assignments.admin"] },
  { path: "/assignments/pending", permission: ["assignments.issue", "assignments.admin"] },
  { path: "/assignments/assigned-by-me", permission: ["assignments.issue", "assignments.admin"] },
  { path: "/assignments/capacity", permission: ["assignments.team", "assignments.admin"] },
  { path: "/assignments/workload", permission: ["assignments.team", "assignments.admin"] },
  { path: "/assignments/handover", permission: ["assignments.team", "assignments.admin"] },
  { path: "/assignments/reports", permission: ["assignments.reports", "assignments.admin"] },
  { path: "/assignments/team", permission: ["assignments.team", "assignments.admin"] },
  { path: "/assignments/recurring", permission: ["assignments.issue", "assignments.admin"] },
  { path: "/assignments/overdue", permission: ["assignments.team", "assignments.admin", "assignments.review"] },
  { path: "/assignments/blocked", permission: ["assignments.team", "assignments.admin"] },
  { path: "/assignments", permission: ["assignments.view", "assignment.read.assigned", "assignments.create"] },
  {
    path: "/weekly-summaries/review",
    permission: WEEKLY_REVIEW_PERMISSIONS,
    roles: WEEKLY_REVIEW_ROLES,
  },
  {
    path: "/weekly-summaries/department",
    permission: ["weekly-reports.view-department", "weekly-reports.consolidate-department", "weekly-reports.admin", "weekly-reports.review-team"],
    roles: WEEKLY_REVIEW_ROLES,
  },
  {
    path: "/weekly-summaries/institutional",
    permission: ["weekly-reports.view-management", "weekly-reports.publish-institutional", "weekly-reports.admin"],
    roles: ["Secretary General", "Director"],
  },
  {
    path: "/weekly-summaries/compliance",
    permission: ["weekly-reports.admin", "weekly-reports.audit", "weekly-reports.view-management", "weekly-reports.view-department"],
    roles: WEEKLY_REVIEW_ROLES,
  },
  {
    path: "/weekly-summaries/trends",
    permission: ["weekly-reports.admin", "weekly-reports.audit", "weekly-reports.view-management"],
    roles: WEEKLY_REVIEW_ROLES,
  },
  { path: "/weekly-summaries", permission: ["weekly-reports.view-own", "weekly-reports.create-own", "weekly_report.module.view", "weekly-reports.view-team"] },
    { path: "/travel/settings", permission: ["travel.admin", "travel.finance-review"] },
  { path: "/travel/reports", permission: ["travel.export", "travel.view", "reports.export"] },
  { path: "/travel/register", permission: ["travel.view", "travel.export", "travel.admin"] },
  { path: "/travel/missions", permission: ["travel.view", "travel.admin"] },
  { path: "/travel/calendar", permission: ["travel.view", "travel.admin"] },
  { path: "/travel/dashboards", permission: ["travel.view", "travel.admin", "travel.finance-review", "travel.admin-review"] },
  // Own Leave-in-Lieu confirmation queue: any traveller can confirm their own
  // detected TOIL days, not just supervisors/HR — must be matched before the
  // broader /travel/toil approval-queue entry below.
  { path: "/travel/toil/mine", permission: ["travel.view", "travel.create", "travel.request.read.self"] },
  { path: "/travel/toil", permission: ["travel.review-toil", "travel.admin", "hr.admin", "leave.approve"] },
  { path: "/travel/queues/finance", permission: ["travel.finance-review", "travel.admin", "finance.approve"] },
  { path: "/travel/queues/director-finance", permission: ["travel.director-finance-confirm", "travel.admin"] },
  { path: "/travel/queues/admin", permission: ["travel.admin-review", "travel.admin"] },
  { path: "/travel/queues/retirement", permission: ["travel.review-retirement", "travel.admin"] },
  { path: "/travel/queues", permission: ["travel.approve", "travel.recommend", "travel.admin", "travel.finance-review", "travel.final-approve"] },
  { path: "/travel/create", permission: ["travel.create", "travel.prepare-for-others"] },
  { path: "/travel", permission: "travel.view" },
  { path: "/leave/settings", permission: ["leave.admin", "hr.admin", "hr_settings.view"] },
  { path: "/leave/queues", permission: ["leave.approve", "leave.admin", "hr.admin"] },
  { path: "/leave", permission: "leave.view" },
  { path: "/budget", permission: ["finance.view", "finance.approve", "finance.admin", "procurement.manage_budget"] },
  // Legacy IA aliases — must beat the /finance prefix so employees can follow the redirect.
  { path: "/finance/advances", permission: ["salary_advance.view", "salary_advance.create", "finance.view", "finance.create"] },
  { path: "/finance", permission: "finance.view" },
  // Salary Advances - more specific paths first (finance queues exclude plain employee view)
  { path: "/salary-advances/settings", permission: ["salary_advance.admin", "finance.admin"] },
  { path: "/salary-advances/reports", permission: ["salary_advance.export", "salary_advance.certify", "finance.export", "finance.approve", "reports.export"] },
  { path: "/salary-advances/register", permission: ["salary_advance.certify", "salary_advance.export", "salary_advance.admin", "finance.approve", "finance.export", "finance.admin"] },
  { path: "/salary-advances/reconciliation", permission: ["salary_advance.recover", "salary_advance.certify", "finance.approve", "finance.admin"] },
  { path: "/salary-advances/outstanding", permission: ["salary_advance.certify", "salary_advance.pay", "salary_advance.recover", "finance.approve", "finance.admin"] },
  { path: "/salary-advances/queues", permission: ["salary_advance.certify", "salary_advance.pay", "salary_advance.recover", "salary_advance.approve", "finance.approve", "finance.admin"] },
  { path: "/salary-advances/finance", permission: ["salary_advance.certify", "salary_advance.pay", "salary_advance.recover", "salary_advance.approve", "salary_advance.admin", "finance.approve", "finance.admin"] },
  { path: "/salary-advances/pending-approval", permission: ["salary_advance.approve", "finance.approve"] },
  { path: "/salary-advances/create", permission: ["salary_advance.create", "finance.create"] },
  { path: "/salary-advances/applications", permission: ["salary_advance.view", "salary_advance.create", "finance.view", "finance.create"] },
  { path: "/salary-advances/history", permission: ["salary_advance.view", "salary_advance.create", "finance.view", "finance.create"] },
  { path: "/salary-advances", permission: ["salary_advance.view", "salary_advance.create", "finance.view", "finance.create"] },
  { path: "/imprest", permission: "imprest.view" },
  { path: "/pif/create", permission: ["pif.create", "programme.request.create"] },
  { path: "/pif", permission: ["pif.view", "programme.module.view", "programme.request.create", "governance.view"] },
  { path: "/my-work/procurement-evaluations", permission: ["procurement.evaluation.read.assigned", "procurement.evaluation.score.assigned"] },
  // Self-scoped: the API only ever returns the caller's own items.
  { path: "/my-actions" },
  { path: "/my-work", permission: ["my_work.view", "approvals.inbox.view", "procurement.evaluation.read.assigned", "assignment.read.assigned"] },
  { path: "/admin/access", permission: ["admin.roles.view", "roles.view", "roles.manage", "admin.access.simulate", "admin.access.explore"] },
  { path: "/workplan", permission: ["workplan.view", "workplan.create", "calendar.view"] },
  { path: "/hr/timesheets/payroll", permission: ["hr.admin", "timesheets.admin", "finance.admin"] },
  { path: "/hr/timesheets/schedules", permission: ["hr.admin", "timesheets.admin"] },
  { path: "/hr/timesheets/templates", permission: ["hr.admin", "timesheets.admin"] },
  { path: "/hr/timesheets/team", permission: ["hr.admin", "hr.approve", "hr.edit"] },
  { path: "/hr/timesheets/capacity", permission: ["hr.admin", "hr.approve", "hr.edit"] },
  {
    path: "/hr/timesheets/admin/import",
    permission: ["timesheets.import-single", "timesheets.import-multi", "timesheets.import-view-batches", "timesheets.admin", "hr.admin"],
  },
  {
    path: "/hr/timesheets/import",
    permission: ["timesheets.import-own", "timesheets.import-single", "timesheets.import-multi", "timesheets.admin", "hr.admin"],
  },
  // Own timesheets — must beat the /hr prefix (hr.view is org-HR admin, not self-service).
  { path: "/hr/timesheets", permission: ["timesheets.view", "timesheets.create", "timesheets.view-own", "timesheet.module.view", "hr.view", "hr.admin"] },
  { path: "/hr/payslips", permission: ["hr.admin", "hr.edit"], roles: ["HR Manager", "HR Administrator"] },
  { path: "/hr/leave/import", permission: ["hr.admin", "hr.edit", "leave.admin", "leave.balance.import"] },
  { path: "/hr/imports", permission: ["hr.admin", "hr.edit", "leave.admin", "leave.balance.import"] },
  { path: "/hr", permission: "hr.view" },
  { path: "/reports", permission: "reports.view" },
  { path: "/assets/scan", permission: ["assets.scan", "assets.view", "assets.verify", "assets.admin", "assets.manage"] },
  { path: "/assets/kits", permission: ["assets.handover.manage", "assets.admin", "assets.manage"] },
  { path: "/assets/operations", permission: ["assets.handover.manage", "assets.admin", "assets.manage", "assets.handover.accept", "assets.view"] },
  { path: "/assets/mine", permission: ["assets.handover.accept", "assets.view", "assets.admin", "assets.manage", "profile.read.self"] },
  { path: "/assets/handovers", permission: ["assets.handover.manage", "assets.handover.accept", "assets.view", "assets.admin", "assets.manage"] },
  { path: "/assets/batches", permission: ["assets.handover.manage", "assets.admin", "assets.manage"] },
  { path: "/assets/checkouts", permission: ["assets.checkout.manage", "assets.view", "assets.admin", "assets.manage"] },
  { path: "/assets/incidents", permission: ["assets.view", "assets.admin", "assets.manage"] },
  { path: "/assets/import", permission: ["assets.import", "assets.admin", "assets.manage"] },
  { path: "/assets/disposal", permission: ["assets.dispose", "assets.admin", "assets.manage"] },
  { path: "/assets/depreciation", permission: ["assets.admin", "assets.manage"] },
  { path: "/assets/serials", permission: ["assets.admin", "assets.manage"] },
  { path: "/assets/labels/templates", permission: ["assets.print", "assets.admin", "assets.manage"] },
  { path: "/assets/labels", permission: ["assets.print", "assets.admin", "assets.manage"] },
  { path: "/assets/verification", permission: ["assets.verify", "assets.admin", "assets.manage"] },
  { path: "/assets/categories", permission: ["assets.create", "assets.edit", "assets.admin", "assets.manage", "assets.import"] },
  { path: "/assets/add", permission: ["assets.create", "assets.admin", "assets.manage", "assets.import"] },
  { path: "/assets", permission: "assets.view" },
  { path: "/fleet", permission: "assets.view" },
  { path: "/stock", permission: "stock.view" },
  { path: "/governance", permission: "governance.view" },
  { path: "/procurement/from-document", permission: ["procurement.create", "procurement.admin", "procurement.manage_po"] },
  { path: "/procurement/exceptions", permission: ["procurement.view", "procurement.admin", "procurement.manage_po"] },
  { path: "/procurement/inbox", permission: ["procurement.create", "procurement.admin", "procurement.manage_po"] },
  { path: "/procurement/create", permission: ["procurement.create", "procurement.admin"] },
  { path: "/procurement/rfq", permission: ["procurement.view", "procurement.approve", "procurement.admin"] },
  { path: "/procurement/vendors", permission: ["procurement.view", "procurement.manage_vendors", "procurement.admin"] },
  { path: "/procurement/purchase-orders", permission: ["procurement.manage_po", "procurement.admin"] },
  { path: "/procurement/receipts", permission: ["procurement.receive_goods", "procurement.admin"] },
  { path: "/procurement/invoices", permission: ["procurement.approve_invoice", "procurement.admin"] },
  { path: "/procurement/contracts", permission: ["contract.view", "contract.view_all", "procurement.manage_po", "procurement.admin"] },
  { path: "/procurement/analytics", permission: ["procurement.view", "procurement.admin"] },
  // Contract Management (first-class module). More specific paths first.
  { path: "/contracts/settings", permission: ["contract.manage_template", "contract.manage_authority"] },
  { path: "/contracts/authority", permission: ["contract.manage_authority"] },
  { path: "/contracts/templates", permission: ["contract.manage_template"] },
  { path: "/contracts/reports", permission: ["contract.report", "contract.view_all", "contract.audit_view"] },
  { path: "/contracts/analytics", permission: ["contract.report", "contract.view_all", "contract.audit_view"] },
  { path: "/contracts/risk", permission: ["contract.report", "contract.view_all", "contract.audit_view"] },
  { path: "/contracts/create", permission: ["contract.create"] },
  { path: "/contracts/register", permission: ["contract.view", "contract.view_all", "contract.audit_view"] },
  { path: "/contracts", permission: ["contract.view", "contract.view_all", "contract.audit_view"] },
  { path: "/procurement/translation/settings", permission: ["language.settings.view", "language.settings.manage"] },
  { path: "/procurement/settings/po-templates", permission: ["procurement.admin"] },
  { path: "/procurement/settings/numbering", permission: ["procurement.admin", "procurement.sequence.manage"] },
  { path: "/procurement/settings", permission: ["procurement.admin"] },
  { path: "/procurement/register", permission: ["procurement.view", "procurement.admin"] },
  { path: "/procurement/budget", permission: ["finance.approve", "finance.admin", "procurement.admin"] },
  { path: "/procurement/intake", permission: ["procurement.view", "procurement.approve", "procurement.admin"] },
  { path: "/procurement", permission: "procurement.view" },
  { path: "/supplier", permission: "supplier.portal", allowSystemAdmin: false },
  { path: "/settings/hr", permission: ["hr.admin", "hr_settings.view", "hr_settings.edit", "hr_settings.approve", "hr_settings.publish"] },
  { path: "/correspondence", permission: "correspondence.view" },
  // Risk Register
  { path: "/risk", permission: ["risk.view", "risk.admin", "risk.manage", "governance.view"] },
  // Notifications
  { path: "/notifications", permission: ["notifications.view", "notifications.view-own", "notifications.view.own", "notifications.inbox", "alerts.view"] },
  { path: "/alerts", permission: ["alerts.view", "notifications.view"] },
  // Documents
  { path: "/documents", permission: ["documents.view", "documents.manage", "documents.admin"] },
  { path: "/admin/documents", permission: ["documents.admin", "documents.manage", "admin.roles.view"] },
  { path: "/admin/notifications", permission: ["notifications.admin", "admin.roles.view"] },
  { path: "/admin/audit-trail", permission: ["audit-trail.search", "audit-trail.admin", "audit-trail.manage-holds", "audit-trail.manage-alerts"] },
  { path: "/admin/users", permission: ["users.view", "users.manage", "admin.roles.view"] },
  { path: "/admin/roles", permission: ["roles.view", "roles.manage", "admin.roles.view"] },
  // Profile / settings (authenticated)
  { path: "/profile" },
  { path: "/settings" },
  { path: "/help" },
  // Decisions / meetings
  { path: "/decisions", permission: ["decisions.view", "governance.view", "meetings.view"] },
  { path: "/meetings", permission: ["meetings.view", "governance.view", "decisions.view"] },
  // Workflow
  { path: "/workflows", permission: ["workflows.view", "workflows.admin"] },
  // M&E / Results Monitoring (PRD section 10) - more specific paths first
  { path: "/mande/strategic-plan", permission: ["mande.admin"] },
  { path: "/mande/results-framework", permission: ["mande.admin", "mande.view"] },
  { path: "/mande/results", permission: ["mande.admin", "mande.view"] },
  { path: "/mande/settings", permission: ["mande.admin"] },
  { path: "/mande/review-queue", permission: ["mande.review", "mande.admin"] },
  { path: "/mande/intake", permission: ["mande.view", "mande.create", "mande.review"] },
  { path: "/mande/activity-reports", permission: ["mande.view", "mande.create", "mande.review"] },
  { path: "/mande/indicators", permission: ["mande.view", "mande.create"] },
  { path: "/mande/reports", permission: ["mande.view"] },
  { path: "/mande/ai-assist", permission: ["mande.view"] },
  { path: "/mande", permission: "mande.view" },
  { path: "/srhr", permission: ["parliaments.view"] },
  { path: "/saam", permission: ["saam.view"] },
  // Audit Management Module (Phase 1)
  { path: "/audit", permission: ["audit.view", "audit.findings.view", "audit.dashboard.auditor", "audit.dashboard.management", "audit.dashboard.sg", "audit.admin"] },
  // People & Authority Module (Phase 1)
  { path: "/people", permission: ["people.view-directory", "people.view-profile", "people.manage", "organisation.view"] },
  // Employee Lifecycle (Phase 1)
  { path: "/lifecycle/admin/templates", permission: ["lifecycle.templates.view", "lifecycle.templates.edit", "lifecycle.admin"] },
  { path: "/lifecycle/onboarding/create", permission: ["lifecycle.manage-onboarding", "lifecycle.admin"] },
  { path: "/lifecycle/journeys/new", permission: ["lifecycle.manage-onboarding", "lifecycle.admin"] },
  { path: "/lifecycle/journeys", permission: ["lifecycle.view", "lifecycle.manage-onboarding", "lifecycle.admin"] },
  { path: "/lifecycle/separation/create", permission: ["lifecycle.manage-separation", "lifecycle.admin"] },
  { path: "/lifecycle/onboarding", permission: ["lifecycle.view", "lifecycle.manage-onboarding", "lifecycle.admin"] },
  { path: "/lifecycle/separation", permission: ["lifecycle.view", "lifecycle.manage-separation", "lifecycle.admin"] },
  { path: "/lifecycle/reports", permission: ["lifecycle.view", "lifecycle.admin"] },
  { path: "/lifecycle/my-tasks", permission: ["lifecycle.view-own", "lifecycle.complete-own-tasks", "lifecycle.view"] },
  { path: "/lifecycle", permission: ["lifecycle.view", "lifecycle.view-own", "lifecycle.manage-onboarding", "lifecycle.manage-separation", "lifecycle.admin"] },
];

/**
 * Most specific rule for a path: the longest matching prefix wins, so a rule
 * such as `/hr/payslips` always takes precedence over `/hr` regardless of the
 * order the rules are listed in.
 */
export function findRouteAccessRule(path: string): RouteAccessRule | undefined {
  let best: RouteAccessRule | undefined;
  for (const rule of ROUTE_ACCESS) {
    if ((path === rule.path || path.startsWith(rule.path + "/")) && (!best || rule.path.length > best.path.length)) {
      best = rule;
    }
  }
  return best;
}

/**
 * True if the user can access the given path. Uses admin-only list and permission map.
 * Unknown / unregistered routes deny by default (Access Control Phase 7-8 residual).
 */
export function canAccessRoute(user: AuthAccessUser | null | undefined, pathOrId: string): boolean {
  if (!user) return false;
  const path = pathOrId.split("?")[0];
  const systemAdmin = isSystemAdmin(user);

  if (ADMIN_ONLY_PATHS.some((p) => path === p || path.startsWith(p + "/"))) {
    return systemAdmin;
  }

  // System administrators are the platform-wide fallback for routes that are
  // not yet represented in the client-side registry. Keep explicitly
  // restricted external portals opt-out below. This prevents a stale route
  // catalogue from hiding or blocking a deployed Nexus module while ordinary
  // users still fail closed on unknown routes.
  if (systemAdmin && path !== "/supplier" && !path.startsWith("/supplier/")) {
    return true;
  }

  const entry = findRouteAccessRule(path);
  if (!entry) return false; // unknown route: deny-default
  if (systemAdmin && entry.allowSystemAdmin !== false) return true;
  if (systemAdmin && entry.allowSystemAdmin === false) return false;
  if (entry.roles?.some((role) => user.roles?.includes(role))) return true;

  // Own records live under the module prefix (e.g. /travel/42) but must not
  // unlock the module hub, register, or queues that require *.view.
  if (entry.path === "/travel" && /^\/travel\/\d+(\/|$)/.test(path)) {
    return hasPermission(user, ["travel.view", "travel.create", "travel.request.read.self"]);
  }
  if (entry.path === "/procurement" && /^\/procurement\/\d+(\/|$)/.test(path)) {
    return hasPermission(user, ["procurement.view", "procurement.create", "procurement.request.read.created"]);
  }
  if (entry.path === "/assets/handovers" && /^\/assets\/handovers\/\d+(\/|$)/.test(path)) {
    return hasPermission(user, [
      "assets.handover.accept",
      "assets.handover.manage",
      "assets.view",
      "assets.admin",
      "assets.manage",
      "profile.read.self",
    ]);
  }

  if (!entry.permission) return true;
  return hasPermission(user, entry.permission);
}