"use client";

import Link from "next/link";
import { useState } from "react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { ModulePageHeader, PageBreadcrumbs } from "@/components/ui/ModulePageHeader";
import {
  adminApi,
  languageSettingsApi,
  policyProfilesApi,
  type LanguageRoleAssignment,
  type LanguageServicePolicyVersion,
  type LanguageServiceSettings,
} from "@/lib/api";
import { apiErrorMessage } from "@/lib/apiError";
import { getStoredUser, hasPermission } from "@/lib/auth";
import { useI18n } from "@/lib/i18n/LocaleProvider";
import { useToast } from "@/components/ui/Toast";

const LANGUAGES = ["en", "fr", "pt"] as const;
const WORKFLOW_KEYS = ["request", "external_procurement", "invoice"] as const;

const today = () => new Date().toISOString().slice(0, 10);

type Option = { id: number; label: string };

/** A reference picker that falls back to a numeric id when the list is not readable by this user. */
function RefSelect({ id, value, options, onChange, noneLabel }: {
  id: string;
  value: number | null;
  options: Option[] | null;
  onChange: (v: number | null) => void;
  noneLabel: string;
}) {
  if (options === null) {
    return (
      <input id={id} type="number" min={1} className="form-input max-w-[200px]" value={value ?? ""}
        onChange={(e) => onChange(e.target.value === "" ? null : Number(e.target.value))} />
    );
  }
  return (
    <select id={id} className="form-input max-w-[320px]" value={value ?? ""}
      onChange={(e) => onChange(e.target.value === "" ? null : Number(e.target.value))}>
      <option value="">{noneLabel}</option>
      {options.map((o) => <option key={o.id} value={o.id}>{o.label}</option>)}
    </select>
  );
}

export default function TranslationSettingsPage() {
  const { t } = useI18n();
  const qc = useQueryClient();
  const toast = useToast();
  const user = getStoredUser();
  const canManage = hasPermission(user, "language.settings.manage");
  const me = user?.id ?? null;

  const currentQuery = useQuery({
    queryKey: ["language", "settings", "current"],
    queryFn: () => languageSettingsApi.current().then((r) => r.data.data),
    retry: false,
  });
  const versionsQuery = useQuery({
    queryKey: ["language", "settings", "policies"],
    queryFn: () => languageSettingsApi.policies().then((r) => r.data.data),
    enabled: currentQuery.isSuccess,
  });
  const assignmentsQuery = useQuery({
    queryKey: ["language", "settings", "assignments"],
    queryFn: () => languageSettingsApi.assignments().then((r) => r.data.data),
    enabled: currentQuery.isSuccess,
  });
  const profilesQuery = useQuery({
    queryKey: ["procurement", "policy-profiles"],
    queryFn: () => policyProfilesApi.list().then((r) => r.data.data),
    enabled: canManage,
    retry: false,
  });
  const workflowsQuery = useQuery({
    queryKey: ["admin", "workflows"],
    queryFn: () => adminApi.listWorkflows().then((r) => r.data.data),
    enabled: canManage,
    retry: false,
  });

  const profileOptions: Option[] | null = profilesQuery.isError ? null
    : (profilesQuery.data ?? []).map((p) => ({ id: p.id, label: `${p.name} (${p.key})` }));
  const workflowOptions: Option[] | null = workflowsQuery.isError ? null
    : (workflowsQuery.data ?? []).filter((w) => w.is_active).map((w) => ({ id: w.id, label: `${w.name} · ${w.module_type}` }));

  const refresh = () => qc.invalidateQueries({ queryKey: ["language", "settings"] });
  const onError = (title: string) => (err: unknown) => toast.error(title, apiErrorMessage(err, t("language.settings.failed")));

  // ── Policy drafting ───────────────────────────────────────────────────
  const [draft, setDraft] = useState<{ id: number | null; effective_from: string; policy_reference: string; notes: string; settings: LanguageServiceSettings } | null>(null);

  const startDraft = (from?: LanguageServicePolicyVersion) => {
    const base = from?.settings ?? currentQuery.data?.settings ?? currentQuery.data?.defaults;
    if (!base) return;
    setDraft({
      id: from?.status === "draft" ? from.id : null,
      effective_from: from?.status === "draft" ? from.effective_from : today(),
      policy_reference: from?.status === "draft" ? from.policy_reference ?? "" : "",
      notes: from?.status === "draft" ? from.notes ?? "" : "",
      settings: { ...base, approval_workflows: { ...base.approval_workflows } },
    });
  };

  const saveDraftMut = useMutation({
    mutationFn: () => {
      if (!draft) throw new Error("no draft");
      const payload = {
        effective_from: draft.effective_from,
        policy_reference: draft.policy_reference || null,
        notes: draft.notes || null,
        settings: draft.settings,
      };
      return draft.id ? languageSettingsApi.updatePolicy(draft.id, payload) : languageSettingsApi.createPolicy(payload);
    },
    onSuccess: () => { setDraft(null); refresh(); toast.success(t("language.settings.draftSaved"), t("language.settings.draftSavedHelp")); },
    onError: onError(t("language.settings.draftNotSaved")),
  });
  const approveMut = useMutation({
    mutationFn: (id: number) => languageSettingsApi.approvePolicy(id),
    onSuccess: () => { refresh(); toast.success(t("language.settings.policyApproved")); },
    onError: onError(t("language.settings.policyNotApproved")),
  });
  const discardMut = useMutation({
    mutationFn: (id: number) => languageSettingsApi.discardPolicy(id),
    onSuccess: () => { refresh(); toast.success(t("language.settings.policyDiscarded")); },
    onError: onError(t("language.settings.policyNotDiscarded")),
  });

  // ── Register ──────────────────────────────────────────────────────────
  const emptyProposal = { search: "", userId: null as number | null, userLabel: "", role: "reviewer" as "reviewer" | "release_authority",
    language: "fr", starts_on: today(), ends_on: "", reason: "", policy_reference: "" };
  const [proposal, setProposal] = useState(emptyProposal);
  const [reasonFor, setReasonFor] = useState<{ id: number; action: "reject" | "revoke" } | null>(null);
  const [reasonText, setReasonText] = useState("");

  const candidatesQuery = useQuery({
    queryKey: ["language", "settings", "candidates", proposal.search],
    queryFn: () => languageSettingsApi.candidates(proposal.search).then((r) => r.data.data),
    enabled: canManage && proposal.search.trim().length >= 2 && proposal.userId === null,
  });

  const proposeMut = useMutation({
    mutationFn: () => languageSettingsApi.propose({
      user_id: proposal.userId as number,
      role: proposal.role,
      language: proposal.role === "reviewer" ? proposal.language : null,
      starts_on: proposal.starts_on,
      ends_on: proposal.ends_on || null,
      reason: proposal.reason,
      policy_reference: proposal.policy_reference || null,
    }),
    onSuccess: () => { setProposal(emptyProposal); refresh(); toast.success(t("language.settings.proposed"), t("language.settings.proposedHelp")); },
    onError: onError(t("language.settings.notProposed")),
  });
  const confirmMut = useMutation({
    mutationFn: (id: number) => languageSettingsApi.decide(id, "confirm"),
    onSuccess: () => { refresh(); toast.success(t("language.settings.confirmed")); },
    onError: onError(t("language.settings.notConfirmed")),
  });
  const reasonMut = useMutation({
    mutationFn: () => {
      if (!reasonFor) throw new Error("no target");
      return reasonFor.action === "reject"
        ? languageSettingsApi.decide(reasonFor.id, "reject", reasonText)
        : languageSettingsApi.revoke(reasonFor.id, reasonText);
    },
    onSuccess: () => { setReasonFor(null); setReasonText(""); refresh(); toast.success(t("language.settings.updated")); },
    onError: onError(t("language.settings.notUpdated")),
  });

  const roleLabel = (a: Pick<LanguageRoleAssignment, "role" | "language">) =>
    a.role === "reviewer" ? t("language.settings.reviewerFor", { language: t(`language.lang.${a.language}`) }) : t("language.settings.releaseAuthority");

  if (currentQuery.isError) {
    return (
      <div className="space-y-4">
        <ModulePageHeader title="language.settings.title" subtitle="language.settings.subtitle"
          breadcrumbs={<PageBreadcrumbs items={[{ label: "nav.procurement", href: "/procurement" }, { label: "language.settings.title" }]} />} />
        <div className="card p-5 text-sm text-neutral-700">{t("language.settings.unavailable")}</div>
      </div>
    );
  }

  const current = currentQuery.data;
  const s = current?.settings;
  const yesNo = (v: boolean) => (v ? t("language.settings.yes") : t("language.settings.no"));

  return (
    <div className="space-y-4">
      <ModulePageHeader title="language.settings.title" subtitle="language.settings.subtitle"
        breadcrumbs={<PageBreadcrumbs items={[{ label: "nav.procurement", href: "/procurement" }, { label: "language.settings.title" }]} />} />

      {/* Effective policy */}
      <section className="card p-5 space-y-3" aria-labelledby="lang-effective">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <h2 id="lang-effective" className="text-base font-semibold text-neutral-900">{t("language.settings.effectiveTitle")}</h2>
          {current && (
            <span className="text-xs text-neutral-600">
              {current.policy
                ? t("language.settings.effectiveFrom", { version: String(current.policy.version), date: current.policy.effective_from })
                : t("language.settings.usingDefaults")}
            </span>
          )}
        </div>
        {s && (
          <dl className="grid gap-x-6 gap-y-2 sm:grid-cols-2 text-sm">
            <div><dt className="text-xs text-neutral-500">{t("language.settings.workshopStatus")}</dt><dd>{t(`language.settings.workshop.${s.workshop_status}`)}</dd></div>
            <div>
              <dt className="text-xs text-neutral-500">{t("language.settings.procurementProfile")}</dt>
              <dd>
                {current?.procurement_profile
                  ? t("language.settings.profileBands", {
                    name: current.procurement_profile.name,
                    direct: Number(current.procurement_profile.direct_purchase_limit).toLocaleString(),
                    quotation: Number(current.procurement_profile.quotation_limit).toLocaleString(),
                    quotes: String(current.procurement_profile.minimum_quotes_required),
                  })
                  : <>{t("language.settings.profileNone")} <Link href="/procurement/settings" className="btn-secondary text-xs py-1 px-2 ml-1">{t("language.settings.profileManage")}</Link></>}
              </dd>
            </div>
            <div><dt className="text-xs text-neutral-500">{t("language.settings.internalLimit")}</dt><dd>{s.internal_capacity_word_limit?.toLocaleString() ?? t("language.settings.notSet")}</dd></div>
            <div><dt className="text-xs text-neutral-500">{t("language.settings.turnaround")}</dt><dd>{s.default_turnaround_working_days}</dd></div>
            <div><dt className="text-xs text-neutral-500">{t("language.settings.variance")}</dt><dd>{s.invoice_variance_tolerance_percent}%</dd></div>
            <div><dt className="text-xs text-neutral-500">{t("language.settings.independentQa")}</dt><dd>{yesNo(s.independent_qa_required)}</dd></div>
            <div><dt className="text-xs text-neutral-500">{t("language.settings.rehearsal")}</dt><dd>{yesNo(s.require_import_rehearsal)}</dd></div>
            <div><dt className="text-xs text-neutral-500">{t("language.settings.supplierMfa")}</dt><dd>{yesNo(s.supplier_mfa_required)}</dd></div>
            {WORKFLOW_KEYS.map((k) => (
              <div key={k}><dt className="text-xs text-neutral-500">{t(`language.settings.workflow.${k}`)}</dt><dd>{s.approval_workflows[k] ? `#${s.approval_workflows[k]}` : t("language.settings.notSet")}</dd></div>
            ))}
          </dl>
        )}
      </section>

      {/* Policy versions */}
      <section className="card p-5 space-y-3" aria-labelledby="lang-versions">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <div>
            <h2 id="lang-versions" className="text-base font-semibold text-neutral-900">{t("language.settings.versionsTitle")}</h2>
            <p className="text-xs text-neutral-500 mt-1">{t("language.settings.versionsHelp")}</p>
          </div>
          {canManage && !draft && (
            <button type="button" className="btn-primary" onClick={() => startDraft()}>{t("language.settings.newDraft")}</button>
          )}
        </div>

        {draft && (
          <div className="rounded-lg border border-neutral-200 bg-neutral-50 p-4 grid gap-3 sm:grid-cols-2">
            <div>
              <label htmlFor="lang-effective-from" className="block text-xs font-semibold text-neutral-700 mb-1">{t("language.settings.effectiveDate")}</label>
              <input id="lang-effective-from" type="date" className="form-input max-w-[200px]" value={draft.effective_from} min={today()}
                onChange={(e) => setDraft({ ...draft, effective_from: e.target.value })} />
            </div>
            <div>
              <label htmlFor="lang-policy-reference" className="block text-xs font-semibold text-neutral-700 mb-1">{t("language.settings.policyReference")}</label>
              <input id="lang-policy-reference" className="form-input" value={draft.policy_reference} maxLength={255}
                placeholder={t("language.settings.policyReferenceHint")}
                onChange={(e) => setDraft({ ...draft, policy_reference: e.target.value })} />
            </div>
            <div>
              <label htmlFor="lang-workshop-status" className="block text-xs font-semibold text-neutral-700 mb-1">{t("language.settings.workshopStatus")}</label>
              <select id="lang-workshop-status" className="form-input max-w-[240px]" value={draft.settings.workshop_status}
                onChange={(e) => setDraft({ ...draft, settings: { ...draft.settings, workshop_status: e.target.value as "provisional" | "ratified" } })}>
                <option value="provisional">{t("language.settings.workshop.provisional")}</option>
                <option value="ratified">{t("language.settings.workshop.ratified")}</option>
              </select>
            </div>
            <div>
              <label htmlFor="lang-profile" className="block text-xs font-semibold text-neutral-700 mb-1">{t("language.settings.procurementProfile")}</label>
              <RefSelect id="lang-profile" value={draft.settings.procurement_policy_profile_id} options={profileOptions}
                noneLabel={t("language.settings.notSet")}
                onChange={(v) => setDraft({ ...draft, settings: { ...draft.settings, procurement_policy_profile_id: v } })} />
              <p className="text-xs text-neutral-500 mt-1">{t("language.settings.profileHelp")}</p>
            </div>
            <div>
              <label htmlFor="lang-internal-limit" className="block text-xs font-semibold text-neutral-700 mb-1">{t("language.settings.internalLimit")}</label>
              <input id="lang-internal-limit" type="number" min={0} className="form-input max-w-[200px]"
                value={draft.settings.internal_capacity_word_limit ?? ""}
                onChange={(e) => setDraft({ ...draft, settings: { ...draft.settings, internal_capacity_word_limit: e.target.value === "" ? null : Number(e.target.value) } })} />
              <p className="text-xs text-neutral-500 mt-1">{t("language.settings.internalLimitHelp")}</p>
            </div>
            <div>
              <label htmlFor="lang-turnaround" className="block text-xs font-semibold text-neutral-700 mb-1">{t("language.settings.turnaround")}</label>
              <input id="lang-turnaround" type="number" min={1} max={120} className="form-input max-w-[200px]"
                value={draft.settings.default_turnaround_working_days}
                onChange={(e) => setDraft({ ...draft, settings: { ...draft.settings, default_turnaround_working_days: Number(e.target.value) || 1 } })} />
            </div>
            <div>
              <label htmlFor="lang-variance" className="block text-xs font-semibold text-neutral-700 mb-1">{t("language.settings.variance")}</label>
              <input id="lang-variance" type="number" min={0} max={25} step={0.5} className="form-input max-w-[200px]"
                value={draft.settings.invoice_variance_tolerance_percent}
                onChange={(e) => setDraft({ ...draft, settings: { ...draft.settings, invoice_variance_tolerance_percent: parseFloat(e.target.value) || 0 } })} />
            </div>
            {WORKFLOW_KEYS.map((k) => (
              <div key={k}>
                <label htmlFor={`lang-workflow-${k}`} className="block text-xs font-semibold text-neutral-700 mb-1">{t(`language.settings.workflow.${k}`)}</label>
                <RefSelect id={`lang-workflow-${k}`} value={draft.settings.approval_workflows[k]} options={workflowOptions}
                  noneLabel={t("language.settings.notSet")}
                  onChange={(v) => setDraft({ ...draft, settings: { ...draft.settings, approval_workflows: { ...draft.settings.approval_workflows, [k]: v } } })} />
              </div>
            ))}
            {(["independent_qa_required", "require_import_rehearsal", "supplier_mfa_required"] as const).map((k) => (
              <label key={k} htmlFor={`lang-${k}`} className="flex items-start gap-2 text-sm text-neutral-800 sm:col-span-2">
                <input id={`lang-${k}`} type="checkbox" className="mt-0.5" checked={draft.settings[k]}
                  onChange={(e) => setDraft({ ...draft, settings: { ...draft.settings, [k]: e.target.checked } })} />
                <span>
                  <span className="font-semibold">{t(`language.settings.toggle.${k}`)}</span>
                  <span className="block text-xs text-neutral-500 mt-0.5">{t(`language.settings.toggle.${k}Help`)}</span>
                </span>
              </label>
            ))}
            <div className="sm:col-span-2">
              <label htmlFor="lang-notes" className="block text-xs font-semibold text-neutral-700 mb-1">{t("language.settings.notes")}</label>
              <textarea id="lang-notes" className="form-input" rows={2} maxLength={5000} value={draft.notes}
                onChange={(e) => setDraft({ ...draft, notes: e.target.value })} />
            </div>
            <div className="sm:col-span-2 flex gap-2">
              <button type="button" className="btn-primary disabled:opacity-50" disabled={saveDraftMut.isPending} onClick={() => saveDraftMut.mutate()}>
                {saveDraftMut.isPending ? t("language.settings.saving") : t("language.settings.saveDraft")}
              </button>
              <button type="button" className="btn-secondary" onClick={() => setDraft(null)}>{t("language.settings.cancel")}</button>
            </div>
          </div>
        )}

        <ul className="space-y-2">
          {(versionsQuery.data ?? []).length === 0 && <li className="text-sm text-neutral-500">{t("language.settings.noVersions")}</li>}
          {(versionsQuery.data ?? []).map((v) => (
            <li key={v.id} className="flex flex-wrap items-center justify-between gap-2 border border-neutral-200 rounded-lg px-3 py-2">
              <div>
                <p className="text-sm font-medium text-neutral-900">
                  {t("language.settings.versionLabel", { version: String(v.version) })}{" "}
                  <span className="ml-1 text-[10px] uppercase text-neutral-600">{t(`language.settings.policyStatus.${v.status}`)}</span>
                </p>
                <p className="text-xs text-neutral-500">
                  {t("language.settings.versionMeta", { date: v.effective_from, reference: v.policy_reference ?? "—" })}
                </p>
              </div>
              {canManage && v.status === "draft" && (
                <div className="flex flex-wrap gap-2">
                  <button type="button" className="btn-secondary" onClick={() => startDraft(v)}>{t("language.settings.edit")}</button>
                  <button type="button" className="btn-primary disabled:opacity-50" disabled={v.created_by === me || approveMut.isPending}
                    title={v.created_by === me ? t("language.settings.ownDraft") : undefined} onClick={() => approveMut.mutate(v.id)}>
                    {t("language.settings.approve")}
                  </button>
                  <button type="button" className="btn-secondary" onClick={() => discardMut.mutate(v.id)}>{t("language.settings.discard")}</button>
                </div>
              )}
            </li>
          ))}
        </ul>
      </section>

      {/* Named-reviewer register */}
      <section className="card p-5 space-y-3" aria-labelledby="lang-register">
        <div>
          <h2 id="lang-register" className="text-base font-semibold text-neutral-900">{t("language.settings.registerTitle")}</h2>
          <p className="text-xs text-neutral-500 mt-1">{t("language.settings.registerHelp")}</p>
        </div>

        {canManage && (
          <div className="rounded-lg border border-neutral-200 bg-neutral-50 p-4 grid gap-3 sm:grid-cols-2">
            <div className="sm:col-span-2">
              <label htmlFor="lang-person" className="block text-xs font-semibold text-neutral-700 mb-1">{t("language.settings.person")}</label>
              {proposal.userId === null ? (
                <>
                  <input id="lang-person" className="form-input max-w-[360px]" value={proposal.search}
                    placeholder={t("language.settings.personHint")}
                    onChange={(e) => setProposal({ ...proposal, search: e.target.value })} />
                  {(candidatesQuery.data ?? []).length > 0 && (
                    <ul className="mt-1 max-w-[360px] rounded border border-neutral-200 bg-white" aria-label={t("language.settings.person")}>
                      {(candidatesQuery.data ?? []).map((c) => (
                        <li key={c.id}>
                          <button type="button" className="w-full text-left px-3 py-1.5 text-sm hover:bg-neutral-100"
                            onClick={() => setProposal({ ...proposal, userId: c.id, userLabel: `${c.name} (${c.email})` })}>
                            {c.name} <span className="text-xs text-neutral-500">{c.email}</span>
                          </button>
                        </li>
                      ))}
                    </ul>
                  )}
                </>
              ) : (
                <p className="text-sm">
                  {proposal.userLabel}{" "}
                  <button type="button" className="btn-secondary text-xs py-1 px-2" onClick={() => setProposal({ ...proposal, userId: null, userLabel: "" })}>
                    {t("language.settings.change")}
                  </button>
                </p>
              )}
            </div>
            <div>
              <label htmlFor="lang-role" className="block text-xs font-semibold text-neutral-700 mb-1">{t("language.settings.role")}</label>
              <select id="lang-role" className="form-input max-w-[240px]" value={proposal.role}
                onChange={(e) => setProposal({ ...proposal, role: e.target.value as "reviewer" | "release_authority" })}>
                <option value="reviewer">{t("language.settings.roleReviewer")}</option>
                <option value="release_authority">{t("language.settings.releaseAuthority")}</option>
              </select>
            </div>
            {proposal.role === "reviewer" && (
              <div>
                <label htmlFor="lang-language" className="block text-xs font-semibold text-neutral-700 mb-1">{t("language.settings.language")}</label>
                <select id="lang-language" className="form-input max-w-[200px]" value={proposal.language}
                  onChange={(e) => setProposal({ ...proposal, language: e.target.value })}>
                  {LANGUAGES.map((l) => <option key={l} value={l}>{t(`language.lang.${l}`)}</option>)}
                </select>
              </div>
            )}
            <div>
              <label htmlFor="lang-starts" className="block text-xs font-semibold text-neutral-700 mb-1">{t("language.settings.startsOn")}</label>
              <input id="lang-starts" type="date" className="form-input max-w-[200px]" min={today()} value={proposal.starts_on}
                onChange={(e) => setProposal({ ...proposal, starts_on: e.target.value })} />
            </div>
            <div>
              <label htmlFor="lang-ends" className="block text-xs font-semibold text-neutral-700 mb-1">{t("language.settings.endsOn")}</label>
              <input id="lang-ends" type="date" className="form-input max-w-[200px]" min={proposal.starts_on} value={proposal.ends_on}
                onChange={(e) => setProposal({ ...proposal, ends_on: e.target.value })} />
            </div>
            <div className="sm:col-span-2">
              <label htmlFor="lang-reason" className="block text-xs font-semibold text-neutral-700 mb-1">{t("language.settings.reason")}</label>
              <textarea id="lang-reason" className="form-input" rows={2} maxLength={2000} value={proposal.reason}
                placeholder={t("language.settings.reasonHint")}
                onChange={(e) => setProposal({ ...proposal, reason: e.target.value })} />
            </div>
            <div>
              <label htmlFor="lang-assign-reference" className="block text-xs font-semibold text-neutral-700 mb-1">{t("language.settings.policyReference")}</label>
              <input id="lang-assign-reference" className="form-input" maxLength={255} value={proposal.policy_reference}
                onChange={(e) => setProposal({ ...proposal, policy_reference: e.target.value })} />
            </div>
            <div className="sm:col-span-2">
              <button type="button" className="btn-primary disabled:opacity-50"
                disabled={proposal.userId === null || proposal.reason.trim().length < 5 || proposeMut.isPending}
                onClick={() => proposeMut.mutate()}>
                {t("language.settings.propose")}
              </button>
            </div>
          </div>
        )}

        <div className="overflow-x-auto">
          <table className="w-full text-sm">
            <thead>
              <tr className="text-left text-xs text-neutral-500">
                <th className="py-2 pr-3">{t("language.settings.person")}</th>
                <th className="py-2 pr-3">{t("language.settings.role")}</th>
                <th className="py-2 pr-3">{t("language.settings.period")}</th>
                <th className="py-2 pr-3">{t("language.settings.status")}</th>
                <th className="py-2 pr-3">{t("language.settings.reason")}</th>
                {canManage && <th className="py-2"><span className="sr-only">{t("language.settings.actions")}</span></th>}
              </tr>
            </thead>
            <tbody>
              {(assignmentsQuery.data ?? []).length === 0 && (
                <tr><td colSpan={6} className="py-3 text-neutral-500">{t("language.settings.noAssignments")}</td></tr>
              )}
              {(assignmentsQuery.data ?? []).map((a) => (
                <tr key={a.id} className="border-t border-neutral-100 align-top">
                  <td className="py-2 pr-3">{a.user?.name ?? "—"}<span className="block text-xs text-neutral-500">{a.user?.email}</span></td>
                  <td className="py-2 pr-3">{roleLabel(a)}</td>
                  <td className="py-2 pr-3">{a.starts_on} → {a.ends_on ?? t("language.settings.openEnded")}</td>
                  <td className="py-2 pr-3">
                    {t(`language.settings.assignmentStatus.${a.status}`)}
                    {a.status === "active" && !a.in_force && <span className="block text-xs text-amber-700">{t("language.settings.notInForce")}</span>}
                  </td>
                  <td className="py-2 pr-3 max-w-[280px]">{a.reason}</td>
                  {canManage && (
                    <td className="py-2 space-y-1">
                      {reasonFor?.id === a.id ? (
                        <div className="space-y-1 min-w-[220px]">
                          <label htmlFor={`lang-reason-${a.id}`} className="sr-only">{t("language.settings.reason")}</label>
                          <input id={`lang-reason-${a.id}`} className="form-input" value={reasonText}
                            placeholder={t("language.settings.reasonRequired")} onChange={(e) => setReasonText(e.target.value)} />
                          <div className="flex gap-2">
                            <button type="button" className="btn-primary disabled:opacity-50"
                              disabled={reasonText.trim().length < 5 || reasonMut.isPending} onClick={() => reasonMut.mutate()}>
                              {reasonFor.action === "reject" ? t("language.settings.reject") : t("language.settings.revoke")}
                            </button>
                            <button type="button" className="btn-secondary" onClick={() => { setReasonFor(null); setReasonText(""); }}>
                              {t("language.settings.cancel")}
                            </button>
                          </div>
                        </div>
                      ) : (
                        <div className="flex flex-wrap gap-2">
                          {a.status === "pending" && a.assigned_by !== me && a.user?.id !== me && (
                            <>
                              <button type="button" className="btn-primary disabled:opacity-50" disabled={confirmMut.isPending}
                                onClick={() => confirmMut.mutate(a.id)}>{t("language.settings.confirm")}</button>
                              <button type="button" className="btn-secondary" onClick={() => setReasonFor({ id: a.id, action: "reject" })}>
                                {t("language.settings.reject")}
                              </button>
                            </>
                          )}
                          {(a.status === "pending" || a.status === "active") && (
                            <button type="button" className="btn-secondary" onClick={() => setReasonFor({ id: a.id, action: "revoke" })}>
                              {t("language.settings.revoke")}
                            </button>
                          )}
                        </div>
                      )}
                    </td>
                  )}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </section>

      <section className="card p-5 space-y-1" aria-labelledby="lang-rehearsal">
        <h2 id="lang-rehearsal" className="text-base font-semibold text-neutral-900">{t("language.settings.rehearsalTitle")}</h2>
        <p className="text-sm text-neutral-700">{t("language.settings.rehearsalHelp")}</p>
      </section>
    </div>
  );
}
