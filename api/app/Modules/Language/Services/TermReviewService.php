<?php

namespace App\Modules\Language\Services;

use App\Models\AuditLog;
use App\Models\Language\TermConcept;
use App\Models\Language\TermVariant;
use App\Models\User;
use App\Modules\Language\Support\LanguageAuthority;
use App\Modules\Language\Support\LanguageRegisterLock;
use App\Modules\Language\Support\LanguageRuleViolation;
use App\Modules\Language\Support\TermText;
use Illuminate\Support\Facades\DB;

/**
 * Proposals and per-language review decisions (Translation PRD §10, MTR-04,
 * MTR-05). A proposal never changes a published value; it enters the review
 * queue. Only a reviewer holding that language's authority decides, and never
 * on a value they authored.
 */
class TermReviewService
{
    public function __construct(private readonly LanguageAuthority $authority) {}

    /** @param array{concept_id: int, language: string, form: string, variant_type?: string, reason: string, cited_passage: string, evidence?: ?string, grammar_note?: ?string} $data */
    public function propose(User $user, TermConcept $concept, array $data): TermVariant
    {
        return DB::transaction(function () use ($user, $concept, $data): TermVariant {
            LanguageRegisterLock::acquire((int) $concept->tenant_id);
            $type = $data['variant_type'] ?? 'preferred';
            $form = TermText::clean($data['form']);
            $siblings = $concept->variants()->where('language', $data['language'])->where('variant_type', $type)
                ->lockForUpdate()->get();

            $live = $siblings->whereIn('status', [...TermVariant::PENDING_STATUSES, TermVariant::STATUS_APPROVED]);
            if ($live->contains(fn (TermVariant $v) => $v->form === $form)) {
                throw new LanguageRuleViolation('duplicate_value', 'This value is already approved or awaiting review.');
            }

            $variant = TermVariant::create([
                'tenant_id' => $concept->tenant_id, 'concept_id' => $concept->id,
                'language' => $data['language'], 'variant_type' => $type,
                'form' => $form, 'normalized_form' => TermText::fold($form),
                'grammar_note' => $data['grammar_note'] ?? null, 'evidence' => $data['evidence'] ?? null,
                'status' => TermVariant::STATUS_SUBMITTED,
                'revision' => (int) $siblings->max('revision') + 1,
                'conflicts_with_variant_id' => $siblings->firstWhere('status', TermVariant::STATUS_APPROVED)?->id,
                'proposal_reason' => $data['reason'], 'cited_passage' => $data['cited_passage'],
                'created_by' => $user->id,
            ]);

            AuditLog::record('language.variant.proposed', [
                'auditable_type' => TermVariant::class, 'auditable_id' => $variant->id,
                'new_values' => ['status' => $variant->status, 'language' => $variant->language, 'concept' => $concept->external_id],
                'tags' => ['language', 'terminology'],
            ]);

            return $variant;
        });
    }

    public function submit(User $user, TermVariant $variant): TermVariant
    {
        return DB::transaction(function () use ($user, $variant): TermVariant {
            LanguageRegisterLock::acquire((int) $variant->tenant_id);
            $variant = TermVariant::whereKey($variant->id)->lockForUpdate()->firstOrFail();
            if ($variant->status !== TermVariant::STATUS_DRAFT) {
                throw new LanguageRuleViolation('not_draft', 'Only a draft value can be submitted for review.', 409);
            }
            $variant->update(['status' => TermVariant::STATUS_SUBMITTED]);
            $this->audit('language.variant.submitted', $variant, TermVariant::STATUS_DRAFT, $user);

            return $variant;
        });
    }

    /** @param array{decision: string, revision: int, evidence?: ?string, reason?: ?string, effective_date?: ?string} $data */
    public function decide(User $user, TermVariant $variant, array $data): TermVariant
    {
        $this->authority->authorizeAuthority($user, "language.term.review.{$variant->language}");

        return DB::transaction(function () use ($user, $variant, $data): TermVariant {
            LanguageRegisterLock::acquire((int) $variant->tenant_id);
            $variant = TermVariant::whereKey($variant->id)->lockForUpdate()->firstOrFail();

            if ((int) $variant->created_by === (int) $user->id) {
                throw new LanguageRuleViolation('author_cannot_review', 'You cannot review a value you authored.', 403);
            }
            if ($variant->revision !== (int) $data['revision'] || ! in_array($variant->status, TermVariant::PENDING_STATUSES, true)) {
                throw new LanguageRuleViolation('stale_revision', 'This value changed since you opened it. Reload and review again.', 409);
            }

            $previous = $variant->status;

            if ($data['decision'] === 'approve') {
                // Only the preferred value is exclusive; alternatives, abbreviations and
                // deprecated/forbidden forms coexist.
                if ($variant->variant_type === 'preferred') {
                    TermVariant::where('concept_id', $variant->concept_id)
                        ->where('language', $variant->language)->where('variant_type', 'preferred')
                        ->where('status', TermVariant::STATUS_APPROVED)->whereKeyNot($variant->id)
                        ->get()
                        ->each(function (TermVariant $old) use ($user): void {
                            $old->update(['status' => TermVariant::STATUS_SUPERSEDED]);
                            $this->audit('language.variant.superseded', $old, TermVariant::STATUS_APPROVED, $user);
                        });
                }

                $variant->update([
                    'status' => TermVariant::STATUS_APPROVED,
                    'evidence' => $data['evidence'],
                    'effective_date' => $data['effective_date'],
                    'review_reason' => $data['reason'] ?? null,
                    'reviewed_by' => $user->id,
                    'reviewed_at' => now(),
                ]);
                $this->audit('language.variant.approved', $variant, $previous, $user);
            } else {
                $variant->update([
                    'status' => TermVariant::STATUS_REJECTED,
                    'review_reason' => $data['reason'],
                    'reviewed_by' => $user->id,
                    'reviewed_at' => now(),
                ]);
                $this->audit('language.variant.rejected', $variant, $previous, $user);
            }

            return $variant;
        });
    }

    private function audit(string $event, TermVariant $variant, string $previousStatus, User $user): void
    {
        AuditLog::record($event, [
            'auditable_type' => TermVariant::class, 'auditable_id' => $variant->id,
            'old_values' => ['status' => $previousStatus],
            'new_values' => ['status' => $variant->status, 'language' => $variant->language,
                'revision' => $variant->revision, 'actor_id' => $user->id],
            'tags' => ['language', 'terminology'],
        ]);
    }
}
