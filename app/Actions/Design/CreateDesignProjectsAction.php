<?php

namespace App\Actions\Design;

use App\Enums\DesignControlStatus;
use App\Models\Bundle;
use App\Models\DesignProject;
use App\Models\Invoice;
use App\Support\NotificationCatalog;
use App\Support\Notifier;

/**
 * Creates one design project per invoice item. The project's component rows are
 * the invoice item's `invoice_item_components` (materialized when the
 * pre-invoice was created); here we create the header and freeze the bundle
 * brief fields onto the final brief.
 *
 * Runs when the invoice reaches `finance_approved`.
 */
class CreateDesignProjectsAction
{
    public function execute(Invoice $invoice): void
    {
        $invoice->load('items.bundle');

        foreach ($invoice->items as $item) {
            $project = DesignProject::firstOrCreate(['invoice_item_id' => $item->id]);

            if ($project->wasRecentlyCreated) {
                $actor = Notifier::actor();

                Notifier::toAdmins(
                    Notifier::withPermission(
                        'design-projects.view',
                        'design-projects.manage',
                        'design-projects.manage.own',
                    ),
                    NotificationCatalog::designProjectCreated($project, $actor),
                    $actor,
                );
            }

            $brief = $project->finalBrief()->firstOrCreate([]);

            if ($brief->snapshots === null && $item->bundle) {
                $brief->update(['snapshots' => $this->briefSnapshot($item->bundle)]);
            }

            $needsDesign = $item->components()
                ->where(function ($query) {
                    $query->where('design_control_status', DesignControlStatus::Substituted->value)
                        ->orWhere('is_custom_print', true);
                })
                ->exists();

            if (! $needsDesign && $brief->approved_at === null) {
                $brief->update(['approved_at' => now()]);
            }

            (new CreateDesignSnapshotAction)->execute($item);
        }
    }

    /**
     * Frozen bundle brief fields for the final brief checklist row.
     *
     * @return array<string, mixed>
     */
    protected function briefSnapshot(Bundle $bundle): array
    {
        return [
            'brief_description' => $bundle->brief_description,
            'brief_gallery' => $bundle->getMedia('brief_gallery')->map(fn ($media) => [
                'id' => $media->getKey(),
                'url' => $media->getUrl(),
            ])->values()->all(),
        ];
    }
}
