<?php

namespace App\Actions\Crm;

use App\Enums\InvoiceStatus;
use App\Enums\SalesMeetingStatus;
use App\Models\Admin;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\SalesMeeting;
use App\Support\JalaliDate;
use App\Support\LeadAccess;
use App\Support\SaleAccess;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

class BuildSecondLeadBriefAction
{
    /**
     * Prospectors (marketing.leads.prospector / prospector-head) and
     * negotiators (sales.leads.negotiate) with their global totals and
     * customer-scoped history.
     *
     * @return array{prospectors: array<int, array<string, mixed>>, negotiators: array<int, array<string, mixed>>}
     */
    public function execute(Lead $lead): array
    {
        $customerId = $lead->customer_id;

        $prospectors = LeadAccess::assignableProspectorsQuery()->get()
            ->map(fn (Admin $admin) => $this->prospectorRow($admin, $customerId))
            ->values()
            ->all();

        $negotiators = SaleAccess::assignableNegotiatorsQuery()->get()
            ->map(fn (Admin $admin) => $this->negotiatorRow($admin, $customerId))
            ->values()
            ->all();

        return [
            'prospectors' => $prospectors,
            'negotiators' => $negotiators,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function prospectorRow(Admin $admin, ?int $customerId): array
    {
        return [
            'id' => $admin->id,
            'full_name' => trim($admin->first_name.' '.$admin->last_name),
            'completed_leads' => $this->prospectorLeads($admin->id)
                ->whereHas('assignments', fn ($q) => $this->handoffAssignment($q, $admin->id))
                ->count(),
            'customer_history' => [
                'leads' => $this->prospectorLeads($admin->id, $customerId)->count(),
                'completed_leads' => $this->prospectorLeads($admin->id, $customerId)
                    ->whereHas('assignments', fn ($q) => $this->handoffAssignment($q, $admin->id))
                    ->count(),
                'last_activity_at' => JalaliDate::toJalaliDateTime(
                    $this->prospectorLastActivity($admin->id, $customerId)
                ),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function negotiatorRow(Admin $admin, ?int $customerId): array
    {
        return [
            'id' => $admin->id,
            'full_name' => trim($admin->first_name.' '.$admin->last_name),
            'meetings' => $this->meetingsQuery($admin->id)->count(),
            'pre_invoices' => $this->preInvoicesQuery($admin->id)->count(),
            'sales' => $this->salesQuery($admin->id)->count(),
            'customer_history' => [
                'meetings' => $this->meetingsQuery($admin->id, $customerId)->count(),
                'pre_invoices' => $this->preInvoicesQuery($admin->id, $customerId)->count(),
                'sales' => $this->salesQuery($admin->id, $customerId)->count(),
                'last_activity_at' => JalaliDate::toJalaliDateTime(
                    $this->negotiatorLastActivity($admin->id, $customerId)
                ),
            ],
        ];
    }

    /**
     * Leads the admin handled as a prospector (optionally scoped to a customer).
     */
    protected function prospectorLeads(int $adminId, ?int $customerId = null): Builder
    {
        return Lead::query()
            ->whereHas('assignments', fn ($q) => $q
                ->where('admin_id', $adminId)
                ->where('role', 'prospector'))
            ->when($customerId !== null, fn ($q) => $q->where('customer_id', $customerId));
    }

    /**
     * A prospector assignment released on handoff = a completed lead.
     */
    protected function handoffAssignment(Builder $query, int $adminId): Builder
    {
        return $query
            ->where('admin_id', $adminId)
            ->where('role', 'prospector')
            ->where('released_reason', 'handoff');
    }

    protected function prospectorLastActivity(int $adminId, ?int $customerId): ?Carbon
    {
        $assignment = LeadAssignment::query()
            ->where('admin_id', $adminId)
            ->where('role', 'prospector')
            ->when($customerId !== null, fn ($q) => $q->where('customer_id', $customerId))
            ->orderByDesc('id')
            ->first();

        return $assignment?->released_at ?? $assignment?->assigned_at;
    }

    protected function meetingsQuery(int $adminId, ?int $customerId = null): Builder
    {
        return SalesMeeting::query()
            ->where('expert_id', $adminId)
            ->where('status', SalesMeetingStatus::Completed->value)
            ->when($customerId !== null, fn ($q) => $q
                ->whereHas('lead', fn ($l) => $l->where('customer_id', $customerId)));
    }

    protected function preInvoicesQuery(int $adminId, ?int $customerId = null): Builder
    {
        return Invoice::query()
            ->where('created_by', $adminId)
            ->where('status', InvoiceStatus::PreInvoice->value)
            ->when($customerId !== null, fn ($q) => $q
                ->whereHas('lead', fn ($l) => $l->where('customer_id', $customerId)));
    }

    protected function salesQuery(int $adminId, ?int $customerId = null): Builder
    {
        return Invoice::query()
            ->where('created_by', $adminId)
            ->whereNotIn('status', [InvoiceStatus::PreInvoice->value, InvoiceStatus::Cancelled->value])
            ->when($customerId !== null, fn ($q) => $q
                ->whereHas('lead', fn ($l) => $l->where('customer_id', $customerId)));
    }

    protected function negotiatorLastActivity(int $adminId, ?int $customerId): ?Carbon
    {
        $meeting = SalesMeeting::query()
            ->where('expert_id', $adminId)
            ->when($customerId !== null, fn ($q) => $q
                ->whereHas('lead', fn ($l) => $l->where('customer_id', $customerId)))
            ->max('updated_at');

        $invoice = Invoice::query()
            ->where('created_by', $adminId)
            ->when($customerId !== null, fn ($q) => $q
                ->whereHas('lead', fn ($l) => $l->where('customer_id', $customerId)))
            ->max('updated_at');

        return collect([$meeting, $invoice])
            ->filter()
            ->map(fn ($value) => Carbon::parse($value))
            ->max();
    }
}
