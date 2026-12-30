<?php

namespace App\Domain\Crm;

use App\Enums\ProjectStage;
use App\Models\Lead;

/**
 * Explainable, adjustable prioritisation. Unknown is neutral; a missing budget never rejects.
 * Orders and explicit call requests go to a human regardless of score (needs_human).
 */
class LeadScorer
{
    /** @return array{score:int, priority:string, breakdown:array<string,array{points:int,why:string}>, needs_human:bool} */
    public function score(Lead $lead, ?int $comparablePackageMinor = null, ?string $comparableCurrency = null): array
    {
        $w = config('podreg.scoring.weights');
        $b = [];
        $stage = ProjectStage::tryFrom((string) $lead->project_stage);

        if ($lead->land_status === 'confirmed' || $stage?->hasLand()) {
            $b['land_confirmed'] = ['points' => $w['land_confirmed'], 'why' => 'Teren confirmat'];
        }
        if ($stage?->hasProjectOrSketch()) {
            $b['has_project_or_sketch'] = ['points' => $w['has_project_or_sketch'], 'why' => 'Are proiect sau schiță'];
        }
        if ($lead->timeline === 'under_90_days') {
            $b['timeline_under_90_days'] = ['points' => $w['timeline_under_90_days'], 'why' => 'Termen sub 90 de zile'];
        }
        if (! $lead->budget_unknown && $lead->budget_max_minor !== null && $comparablePackageMinor !== null
            && $lead->budget_currency === $comparableCurrency && $lead->budget_max_minor >= $comparablePackageMinor) {
            $b['budget_compatible'] = ['points' => $w['budget_compatible'], 'why' => 'Buget compatibil cu pachetul comparabil'];
        }
        if ($lead->wants_call) {
            $b['wants_call'] = ['points' => $w['wants_call'], 'why' => 'Solicită discuție'];
        }

        $score = array_sum(array_column($b, 'points'));
        $bands = config('podreg.scoring.bands');
        $priority = $score >= $bands['priority'] ? 'priority' : ($score >= $bands['normal'] ? 'normal' : 'explore');

        return [
            'score' => $score,
            'priority' => $priority,
            'breakdown' => $b,
            'needs_human' => $lead->wants_call || $lead->source === 'checkout',
        ];
    }

    public function apply(Lead $lead, ?int $comparablePackageMinor = null, ?string $comparableCurrency = null): Lead
    {
        $r = $this->score($lead, $comparablePackageMinor, $comparableCurrency);
        $lead->fill(['score' => $r['score'], 'priority' => $r['priority'], 'score_breakdown' => $r['breakdown'], 'needs_human' => $r['needs_human']]);

        return $lead;
    }
}
