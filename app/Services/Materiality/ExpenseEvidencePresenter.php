<?php

namespace App\Services\Materiality;

use App\Enums\EvidenceKind;
use App\Models\ExpenseReport;
use App\Models\ExpenseReportEvidence;
use App\Models\User;

/**
 * Evidencia de una comprobación para la pantalla: qué se pide, qué ya está y qué falta.
 */
final class ExpenseEvidencePresenter
{
    /**
     * @return array{enabled: bool, can_edit: bool, missing: list<string>, slots: list<array<string, mixed>>}
     */
    public static function present(ExpenseReport $report, ?User $user): array
    {
        if (! ExpenseEvidenceRequirements::enabled()) {
            return ['enabled' => false, 'can_edit' => false, 'missing' => [], 'slots' => []];
        }

        $report->loadMissing('evidence.attachment');
        $required = ExpenseEvidenceRequirements::requiredKinds($report);
        $recommended = ExpenseEvidenceRequirements::recommendedKinds($report);

        // Lo que pide el perfil, más cualquier otra evidencia que ya se haya cargado.
        $kinds = array_values(array_unique(array_merge(
            $required,
            $recommended,
            $report->evidence->map(fn (ExpenseReportEvidence $e): EvidenceKind => $e->kind)->all(),
            [EvidenceKind::Otro],
        ), SORT_REGULAR));

        $slots = array_map(function (EvidenceKind $kind) use ($report, $required): array {
            $items = $report->evidence->filter(fn (ExpenseReportEvidence $e): bool => $e->kind === $kind)->values();

            return [
                'kind' => $kind->value,
                'label' => $kind->label(),
                'required' => in_array($kind, $required, true),
                'accepts_note_only' => $kind->acceptsNoteOnly(),
                'satisfied' => $items->contains(fn (ExpenseReportEvidence $e): bool => ExpenseEvidenceRequirements::satisfies($e)),
                'items' => $items->map(fn (ExpenseReportEvidence $e): array => [
                    'id' => $e->id,
                    'note' => $e->note,
                    'original_filename' => $e->attachment?->original_filename,
                    'has_file' => $e->attachment !== null,
                    'created_at' => $e->created_at?->toIso8601String(),
                ])->all(),
            ];
        }, $kinds);

        return [
            'enabled' => true,
            'can_edit' => $user !== null && ExpenseEvidenceRequirements::canEdit($user, $report),
            'missing' => array_map(fn (EvidenceKind $k): string => $k->label(), ExpenseEvidenceRequirements::missingKinds($report)),
            'slots' => $slots,
        ];
    }
}
