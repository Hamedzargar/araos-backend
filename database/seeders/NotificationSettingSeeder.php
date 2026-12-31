<?php

namespace Database\Seeders;

use App\Models\NotificationSetting;
use App\Support\NotificationSettings;
use Illuminate\Database\Seeder;

/**
 * Notification delivery overrides mirrored from the dev server's
 * `notification_settings` table. Keys not listed here fall back to the
 * `config/notifications.php` defaults (all disabled).
 */
class NotificationSettingSeeder extends Seeder
{
    /**
     * @var array<string, array{0: bool, 1: ?array<int, string>}>
     */
    protected const SETTINGS = [
        // Auth & account
        'user_logged_in' => [true, null],
        'user_login_failed' => [true, ['super-admin']],
        'login_new_device' => [true, null],
        'account_deactivated' => [false, null],
        'password_changed' => [false, ['super-admin']],

        // Products & bundles
        'product_updated' => [true, ['data-entry-specialist', 'product-specialist', 'product-manager']],
        'product_created' => [true, ['data-entry-specialist']],
        'product_price_changed' => [true, ['product-manager', 'supply-manager', 'sales-manager']],
        'product_deleted' => [true, ['data-entry-specialist']],
        'product_detached_from_supplier' => [true, ['supply-specialist', 'print-specialist']],
        'product_archived' => [true, ['product-manager', 'data-entry-specialist']],
        'bundle_changed' => [true, ['operations-manager', 'sales-manager', 'supply-manager', 'product-manager']],

        // Suppliers
        'supplier_created' => [true, ['supply-manager', 'product-manager']],
        'supplier_opt_in' => [true, ['print-specialist', 'supply-specialist']],
        'supplier_opt_out' => [true, ['supply-manager', 'supply-specialist', 'product-manager', 'print-specialist']],
        'supplier_approved' => [true, ['print-specialist', 'supply-specialist']],
        'supplier_rejected' => [true, ['print-specialist', 'supply-specialist']],
        'supplier_assigned' => [true, ['supply-specialist', 'print-specialist']],
        'supplier_import_finished' => [true, ['product-manager', 'supply-manager']],
        'supplier_capacity_reached' => [true, ['supply-manager', 'supply-specialist', 'product-manager', 'print-specialist']],
        'supplier_profile_completed' => [false, ['print-specialist', 'supply-manager', 'product-manager', 'supply-specialist']],

        // Inquiries
        'inquiry_created' => [true, ['supply-manager', 'product-manager', 'print-specialist', 'supply-specialist']],
        'inquiry_approved' => [true, ['supply-specialist', 'print-specialist']],
        'inquiry_moved_to_review' => [true, ['supply-manager', 'product-manager']],
        'inquiry_rejected' => [true, ['supply-specialist', 'print-specialist']],
        'inquiry_cancelled' => [true, ['print-specialist', 'supply-specialist']],
        'inquiry_suppliers_assigned' => [true, ['print-specialist', 'supply-specialist']],
        'supplier_quote_saved' => [true, ['product-manager', 'supply-manager']],
        'inquiry_pricing_finalized' => [true, ['print-specialist', 'supply-specialist']],

        // Data entry & design
        'data_entry_request_created' => [true, ['data-entry-specialist', 'product-manager']],
        'data_entry_request_assigned' => [true, ['data-entry-specialist']],
        'data_entry_request_finished' => [false, ['data-entry-specialist', 'sales-manager', 'sales-specialist']],
        'design_project_created' => [true, ['product-specialist', 'design-operations-specialist']],
        'design_reviewed' => [true, ['design-operations-specialist', 'product-manager', 'product-specialist']],
        'design_snapshot_created' => [true, ['design-operations-specialist', 'product-manager', 'product-specialist']],
        'design_project_assigned' => [true, ['product-manager']],

        // Warehouse, delivery & operations
        'incoming_supply_order_awaiting_approval' => [true, ['warehouse-specialist', 'warehouse-manager']],
        'order_ready_for_delivery' => [true, ['delivery-specialist', 'sales-specialist', 'sales-manager']],
        'order_delivered' => [true, ['delivery-specialist', 'sales-manager', 'sales-specialist']],
        'operation_decision_pending' => [true, ['operations-manager']],
        'operation_decision_recorded' => [true, ['operations-manager']],

        // Coupons, credits & invoices
        'coupon_used' => [true, ['sales-manager', 'sales-specialist']],
        'coupon_returned' => [true, ['sales-manager']],
        'coupon_changed' => [false, ['sales-manager']],
        'coupon_budget_closed' => [true, ['finance-manager', 'sales-manager']],
        'credit_document_uploaded' => [true, ['sales-manager', 'finance-manager']],
        'credit_consumed' => [true, ['sales-manager']],
        'credit_approved' => [true, ['sales-manager']],
        'credit_rejected' => [true, ['sales-manager']],
        'credit_requested' => [true, ['finance-manager']],
        'credit_customer_confirmed' => [true, ['sales-manager']],
        'credit_cancelled' => [true, ['finance-manager', 'sales-manager']],
        'pre_invoice_created' => [true, ['sales-manager', 'sales-specialist']],
        'pre_invoice_converted' => [true, ['sales-manager', 'sales-specialist']],
        'invoice_finance_approved' => [true, ['finance-specialist', 'supply-specialist', 'supply-manager', 'product-manager', 'print-specialist']],
        'invoice_finance_rejected' => [true, ['finance-specialist', 'product-manager', 'print-specialist', 'supply-manager', 'supply-specialist']],
        'invoice_status_changed' => [true, ['sales-manager', 'sales-specialist']],
        'invoice_cancelled' => [true, ['sales-manager', 'finance-manager']],
        'cancellation_requested' => [true, ['finance-manager']],
        'cancellation_approved' => [true, ['sales-specialist', 'sales-manager']],
        'cancellation_rejected' => [true, ['sales-specialist', 'sales-manager']],
        'signed_sla_uploaded' => [false, ['sales-manager']],

        // Payments & wallet
        'payment_added' => [true, ['finance-specialist']],
        'payment_approved' => [true, ['sales-specialist', 'sales-manager']],
        'payment_rejected' => [true, ['sales-specialist', 'sales-manager']],
        'payment_overdue' => [false, ['finance-manager', 'sales-manager']],
        'payment_bounced' => [true, ['finance-manager', 'sales-manager']],
        'payment_due_date_extended' => [true, ['finance-manager', 'sales-manager']],
        'wallet_refunded' => [true, ['sales-specialist', 'sales-manager']],

        // Sales meetings
        'sales_meeting_status_changed' => [true, ['sales-manager', 'sales-specialist']],
        'sales_meeting_assigned' => [true, ['sales-manager']],
        'sales_meeting_created' => [true, ['sales-manager', 'sales-specialist']],
        'sales_meeting_completed' => [true, ['sales-manager', 'sales-specialist']],
        'sales_meeting_reminder' => [true, ['sales-specialist', 'sales-manager']],

        // Leads & CRM
        'lead_sent_to_team_lead' => [true, ['marketing-team-lead']],
        'lead_sent_to_random_pool' => [false, null],
        'lead_referred_to_crm' => [true, ['crm-specialist']],
        'happy_call_assigned' => [true, ['crm-specialist']],
        'happy_call_unassigned' => [true, ['crm-manager']],
        'lead_taken_by_head' => [true, ['marketing-specialist', 'marketing-manager', 'marketing-team-lead']],
        'lead_sla_breached' => [true, ['marketing-specialist', 'sales-specialist', 'sales-manager', 'marketing-team-lead']],
        'lead_awaiting_evaluation' => [true, ['lead-evaluator']],
        'lead_evaluated' => [true, ['marketing-team-lead', 'marketing-specialist', 'crm-specialist']],
        'lead_reopened' => [false, ['marketing-specialist', 'marketing-team-lead']],
        'lead_assigned' => [true, ['marketing-specialist', 'marketing-team-lead']],
        'lead_reassigned' => [true, ['marketing-specialist', 'marketing-team-lead']],
        'lead_rejected' => [true, ['marketing-specialist', 'marketing-team-lead', 'crm-specialist']],
        'lead_handed_off_to_sales' => [true, ['sales-specialist', 'sales-manager']],
        'lead_claimed_by_negotiator' => [true, ['marketing-specialist', 'marketing-team-lead', 'crm-specialist']],
        'lead_discrepancy_registered' => [true, ['marketing-team-lead']],
        'lead_discrepancy_reviewed' => [true, ['sales-specialist', 'sales-manager']],

        // Price inquiries
        'price_inquiry_created' => [true, ['supply-manager', 'product-manager', 'print-specialist', 'supply-specialist']],
        'price_inquiry_supplier_changed' => [true, ['print-specialist', 'supply-specialist']],
        'price_inquiry_quote_saved' => [true, ['product-manager', 'supply-manager']],
        'price_inquiry_answered' => [true, ['sales-manager', 'sales-specialist']],

        // Supply orders
        'supply_order_created' => [true, ['supply-specialist', 'print-specialist']],
        'supply_order_accepted' => [true, ['product-manager', 'supply-manager']],
        'supply_order_delivery_date_changed' => [true, ['operations-manager', 'supply-manager', 'product-manager']],
        'supply_order_design_reviewed' => [true, ['product-manager', 'design-operations-specialist', 'product-specialist']],
        'supply_order_finance_requirement_set' => [true, ['finance-manager']],
        'supply_order_payment_request_receipt_uploaded' => [true, ['finance-manager']],
        'supply_order_payment_request_created' => [true, ['finance-manager']],
        'supply_order_payment_order_created' => [true, ['treasury-specialist']],
        'supply_order_payment_order_reviewed' => [true, ['print-specialist', 'supply-specialist']],
        'supply_order_final_settlement_completed' => [true, ['production-specialist', 'supply-specialist']],
        'warehouse_approval_recorded' => [true, ['supply-specialist', 'print-specialist']],
        'supply_order_warehouse_approved' => [true, ['supply-specialist', 'print-specialist']],
        'supply_order_delayed' => [true, null],
    ];

    public function run(): void
    {
        foreach (self::SETTINGS as $key => [$enabled, $roles]) {
            NotificationSetting::updateOrCreate(
                ['key' => $key],
                ['enabled' => $enabled, 'roles' => $roles],
            );
        }

        app(NotificationSettings::class)->flush();

        $this->command?->info('Notification settings seeded.');
    }
}
