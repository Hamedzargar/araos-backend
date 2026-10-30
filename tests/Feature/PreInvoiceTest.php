<?php

namespace Tests\Feature;

use App\Actions\Bundle\CreateBundleAction;
use App\Models\Admin;
use App\Models\Bundle;
use App\Models\Customer;
use App\Models\CustomerUser;
use App\Models\CustomerWallet;
use App\Models\Inquiry;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Product;
use App\Models\ProductionSlot;
use App\Models\RejectionReason;
use App\Models\Supplier;
use App\Models\SupplierQuote;
use App\Models\User;
use App\Support\JalaliDate;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PreInvoiceTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'pricing.dollar_to_toman' => 100000,
            'pricing.pre_invoice_tax_rate' => 0.10,
            'pricing.vip_delivery_rate' => 0.05,
            'pricing.advance_payment_rate' => 0.40,
            'pricing.sale_method_rates' => ['online' => 0.04, 'broker' => 0.08, 'internal' => 0.10],
        ]);
    }

    protected function makeAdmin(): Admin
    {
        $role = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'admin-api']);

        $admin = Admin::create([
            'first_name' => 'Seller',
            'last_name' => 'Admin',
            'email' => 'seller'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);

        $admin->assignRole($role);

        return $admin;
    }

    protected function makeVariation(string $name, float $saleDollar, array $leadTimes): Product
    {
        $parent = Product::create(['name' => $name.' Parent', 'slug' => Str::slug($name).'-p-'.Str::random(4)]);
        $variation = Product::create(['name' => $name, 'slug' => Str::slug($name).'-'.Str::random(4), 'parent_id' => $parent->id]);

        $supplier = Supplier::create(['name' => 'Sup '.Str::random(4), 'status' => 'approved', 'is_active' => true]);

        $variation->suppliers()->syncWithoutDetaching([
            $supplier->id => ['is_primary' => true, 'inquiries_enabled' => true],
        ]);

        $quote = SupplierQuote::create([
            'product_id' => $variation->id,
            'supplier_id' => $supplier->id,
            'can_supply' => true,
            'offered_price' => $saleDollar * 100000,
            'offered_price_dollar' => $saleDollar,
            'submitted_at' => now(),
        ]);

        foreach ($leadTimes as $tier) {
            $quote->leadTimes()->create($tier);
        }

        Inquiry::create([
            'product_id' => $variation->id,
            'is_manual' => true,
            'request_code' => Inquiry::generateRequestCode(),
            'status' => 'approved',
            'sale_price_dollar' => $saleDollar,
        ]);

        return $variation;
    }

    /**
     * @return array{0: Bundle, 1: Product, 2: Product, 3: Product, 4: Product}
     */
    protected function makeBundle(): array
    {
        $a = $this->makeVariation('A', 1.0, [['max_quantity' => 1000, 'normal_days' => 5, 'vip_days' => 2]]);
        $b = $this->makeVariation('B', 2.0, [['max_quantity' => 1000, 'normal_days' => 5, 'vip_days' => 2]]);
        $c = $this->makeVariation('C', 5.0, [['max_quantity' => 1000, 'normal_days' => 7, 'vip_days' => 3]]);
        $d = $this->makeVariation('D', 3.0, [['max_quantity' => 1000, 'normal_days' => 2, 'vip_days' => 1]]);

        $bundle = (new CreateBundleAction)->execute([
            'name' => 'Yalda Pack',
            'bundle_type' => 'odm',
            'minimum_order_quantity' => 10,
            'moq' => ['level_one' => 10, 'level_two' => 50, 'level_three' => 100],
            'bom' => [
                [
                    'product_id' => $a->id,
                    'quantity' => 2,
                    'change_type' => 'alternative',
                    'alternatives' => [['product_id' => $b->id, 'quantity' => 3]],
                ],
                ['product_id' => $c->id, 'quantity' => 1, 'change_type' => 'custom_design'],
            ],
            'brandings' => [
                ['product_id' => $d->id, 'width' => 1, 'height' => 1],
            ],
        ]);

        $bundle->update(['assemble_time' => 30]);

        return [$bundle, $a, $b, $c, $d];
    }

    /**
     * Open production slots for the next N days (all three shifts).
     */
    protected function makeProductionSlots(int $days = 20, int $headcount = 10): void
    {
        for ($i = 0; $i < $days; $i++) {
            $date = now()->addDays($i)->toDateString();

            foreach ([1, 2, 3] as $shift) {
                ProductionSlot::create([
                    'date' => $date,
                    'shift' => $shift,
                    'headcount' => $headcount,
                    'status' => 'open',
                    'total_capacity' => 480 * $headcount,
                    'critical_capacity' => (int) round(480 * $headcount * 0.30),
                    'consumed_capacity' => 0,
                ]);
            }
        }
    }

    protected function makeMedia(): int
    {
        return DB::table('media')->insertGetId([
            'collection_name' => 'uploads',
            'name' => 'receipt.pdf',
            'file_name' => 'receipt.pdf',
            'mime_type' => 'application/pdf',
            'disk' => 'local',
            'size' => 1024,
            'manipulations' => json_encode([]),
            'custom_properties' => json_encode([]),
            'generated_conversions' => json_encode([]),
            'responsive_images' => json_encode([]),
        ]);
    }

    protected function makeLead(string $code = '12345', string $stage = 'pre_invoice'): Lead
    {
        $customer = Customer::create([
            'legal_name' => 'Darji Kala',
            'national_id' => '14008824060',
            'economic_code' => '15698',
        ]);

        $user = User::create([
            'first_name' => 'HR',
            'last_name' => 'Manager',
            'phone_number' => '0912'.random_int(1000000, 9999999),
            'email' => 'hr'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);

        $customerUser = CustomerUser::create([
            'customer_id' => $customer->id,
            'user_id' => $user->id,
            'organizational_unit' => 'hr',
            'organizational_position' => 'manager',
        ]);

        return Lead::create([
            'customer_id' => $customer->id,
            'customer_user_id' => $customerUser->id,
            'stage' => $stage,
            'pre_invoice_code' => $code,
        ]);
    }

    protected function payload(Bundle $bundle, array $itemOverrides = [], array $overrides = []): array
    {
        $item = array_merge([
            'bundle_id' => $bundle->id,
            'quantity' => 100,
            'delivery_timing' => 'normal',
        ], $itemOverrides);

        return array_merge([
            'pre_invoice_code' => '12345',
            'delivery_method' => 'customer_pickup',
            'delivery_mode' => 'consolidated',
            'sale_method' => 'online',
            'payment_mode' => 'full',
            'payments' => [
                ['role' => 'settlement', 'method' => 'cash', 'receipt_media_id' => $this->makeMedia()],
            ],
            'items' => [$item],
        ], $overrides);
    }

    public function test_creates_pre_invoice_and_computes_totals(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $lead = $this->makeLead();

        $response = $this->postJson('/admin/pre-invoices', $this->payload($bundle))
            ->assertOk()
            ->assertJsonPath('data.invoice.items_subtotal', 70000000)
            ->assertJsonPath('data.invoice.sale_method_amount', 2800000)
            ->assertJsonPath('data.invoice.tax_amount', 7280000)
            ->assertJsonPath('data.invoice.total', 80080000)
            ->assertJsonPath('data.invoice.advance_amount', 0)
            ->assertJsonPath('data.invoice.remaining_amount', 0)
            ->assertJsonPath('data.invoice.items.0.unit_price', 700000)
            ->assertJsonPath('data.invoice.items.0.line_total', 70000000)
            ->assertJsonPath('data.invoice.payments.0.status', 'pending')
            ->assertJsonPath('data.invoice.payments.0.amount', 80080000);

        $invoiceId = $response->json('data.invoice.id');

        $this->assertDatabaseHas('invoices', [
            'id' => $invoiceId,
            'lead_id' => $lead->id,
            'pre_invoice_code' => '12345',
            'customer_id' => $lead->customer_id,
        ]);

        $this->assertNotNull($lead->fresh()->pre_invoice_created_at);
    }

    public function test_selections_change_the_unit_price(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle, , $b, $c, $d] = $this->makeBundle();
        $this->makeLead();

        $altItem = $bundle->bomItems()->where('change_type', 'alternative')->firstOrFail();
        $designItem = $bundle->bomItems()->where('change_type', 'custom_design')->firstOrFail();
        $branding = $bundle->brandings()->firstOrFail();

        $payload = $this->payload($bundle, [
            'selections' => [
                'alternatives' => [['bundle_bom_item_id' => $altItem->id, 'product_id' => $b->id]],
                'custom_design' => [['bundle_bom_item_id' => $designItem->id, 'needed' => true]],
                'branding' => [['bundle_branding_id' => $branding->id, 'needed' => true]],
            ],
        ]);

        $response = $this->postJson('/admin/pre-invoices', $payload)->assertOk();

        // b(2×3) + c(5×1) + d(3×1) = 14 dollars => 1,400,000 toman.
        $response->assertJsonPath('data.invoice.items.0.unit_price', 1400000);

        $itemId = $response->json('data.invoice.items.0.id');

        $this->assertDatabaseHas('invoice_item_components', ['invoice_item_id' => $itemId, 'product_id' => $b->id, 'is_bom' => true, 'design_control_status' => 'substituted']);
        $this->assertDatabaseHas('invoice_item_components', ['invoice_item_id' => $itemId, 'product_id' => $designItem->product_id, 'is_custom_print' => true, 'design_review_needed' => true]);
        $this->assertDatabaseHas('invoice_item_components', ['invoice_item_id' => $itemId, 'product_id' => $branding->product_id, 'is_branding' => true]);
    }

    public function test_alternative_and_custom_design_raise_the_moq(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle, , $b] = $this->makeBundle();
        $this->makeLead();

        $altItem = $bundle->bomItems()->where('change_type', 'alternative')->firstOrFail();

        // level_two = 50 applies when an alternative is used.
        $payload = $this->payload($bundle, [
            'quantity' => 30,
            'selections' => [
                'alternatives' => [['bundle_bom_item_id' => $altItem->id, 'product_id' => $b->id]],
            ],
        ]);

        $this->postJson('/admin/pre-invoices', $payload)->assertStatus(422);

        $payload['items'][0]['quantity'] = 50;

        $this->postJson('/admin/pre-invoices', $payload)->assertOk();
    }

    public function test_preview_returns_price_moq_and_lead_time(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle, , $b] = $this->makeBundle();
        $this->makeProductionSlots();

        $altItem = $bundle->bomItems()->where('change_type', 'alternative')->firstOrFail();

        // b: tier 1000 @ 5 days (order 100 × 3 = 300). c: tier 1000 @ 7 days.
        // price: b(2×3) + c(5×1) = 11 dollars => 1,100,000 toman.
        $this->postJson('/admin/pre-invoices/preview', ['items' => [[
            'bundle_id' => $bundle->id,
            'quantity' => 100,
            'delivery_timing' => 'normal',
            'selections' => [
                'alternatives' => [['bundle_bom_item_id' => $altItem->id, 'product_id' => $b->id]],
            ],
        ]]])
            ->assertOk()
            ->assertJsonPath('data.items.0.unit_price', 1100000)
            ->assertJsonPath('data.items.0.required_moq', 50)
            ->assertJsonPath('data.items.0.below_moq', false)
            ->assertJsonPath('data.items.0.exceeds_capacity', false)
            ->assertJsonPath('data.items.0.normal_days', 7)
            ->assertJsonPath('data.items.0.vip_days', 3)
            ->assertJsonPath('data.items.0.earliest_date', JalaliDate::toJalaliDate(now()->addDays(8)));
    }

    public function test_preview_vip_gives_an_earlier_earliest_date(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle, , $b] = $this->makeBundle();
        $this->makeProductionSlots();

        $altItem = $bundle->bomItems()->where('change_type', 'alternative')->firstOrFail();
        $selections = ['alternatives' => [['bundle_bom_item_id' => $altItem->id, 'product_id' => $b->id]]];

        $normal = $this->postJson('/admin/pre-invoices/preview', ['items' => [[
            'bundle_id' => $bundle->id, 'quantity' => 100, 'delivery_timing' => 'normal', 'selections' => $selections,
        ]]])->json('data.items.0.earliest_date');

        $vip = $this->postJson('/admin/pre-invoices/preview', ['items' => [[
            'bundle_id' => $bundle->id, 'quantity' => 100, 'delivery_timing' => 'vip', 'selections' => $selections,
        ]]])->json('data.items.0.earliest_date');

        // normal: material today+7, production starts today+8 -> today+8.
        // vip:    material today+3, production starts today+4 -> today+4.
        $this->assertSame(JalaliDate::toJalaliDate(now()->addDays(8)), $normal);
        $this->assertSame(JalaliDate::toJalaliDate(now()->addDays(4)), $vip);
    }

    public function test_preview_flags_when_no_tier_supports_the_quantity(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle, , $b] = $this->makeBundle();
        $this->makeProductionSlots();

        // Shrink b's tier so it cannot cover 100 × 3 = 300.
        $b->latestQuotes()->first()->leadTimes()->update(['max_quantity' => 200]);

        $altItem = $bundle->bomItems()->where('change_type', 'alternative')->firstOrFail();

        $this->postJson('/admin/pre-invoices/preview', ['items' => [[
            'bundle_id' => $bundle->id,
            'quantity' => 100,
            'delivery_timing' => 'normal',
            'selections' => [
                'alternatives' => [['bundle_bom_item_id' => $altItem->id, 'product_id' => $b->id]],
            ],
        ]]])
            ->assertOk()
            ->assertJsonPath('data.items.0.exceeds_capacity', true)
            ->assertJsonPath('data.items.0.missing_lead_time', true)
            ->assertJsonPath('data.items.0.material_ready_date', null)
            ->assertJsonPath('data.items.0.earliest_date', null);
    }

    public function test_preview_flags_supplier_capacity_shortfall_without_material_date(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle, , $b] = $this->makeBundle();
        $this->makeProductionSlots();

        // Cap b's supplier below the required 100 × 3 = 300.
        $b->suppliers()->updateExistingPivot($b->suppliers()->first()->id, ['max_capacity' => 100]);

        $altItem = $bundle->bomItems()->where('change_type', 'alternative')->firstOrFail();

        $this->postJson('/admin/pre-invoices/preview', ['items' => [[
            'bundle_id' => $bundle->id,
            'quantity' => 100,
            'delivery_timing' => 'normal',
            'selections' => [
                'alternatives' => [['bundle_bom_item_id' => $altItem->id, 'product_id' => $b->id]],
            ],
        ]]])
            ->assertOk()
            ->assertJsonPath('data.items.0.exceeds_capacity', true)
            ->assertJsonPath('data.items.0.missing_lead_time', false)
            ->assertJsonPath('data.items.0.material_ready_date', null)
            ->assertJsonPath('data.items.0.earliest_date', null);
    }

    public function test_preview_returns_cart_totals_when_sale_method_provided(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();

        // Without sale_method: subtotal + VIP only, incomplete.
        $this->postJson('/admin/pre-invoices/preview', ['items' => [[
            'bundle_id' => $bundle->id,
            'quantity' => 100,
            'delivery_timing' => 'normal',
        ]]])
            ->assertOk()
            ->assertJsonPath('data.items.0.line_total', 70000000)
            ->assertJsonPath('data.totals.items_subtotal', 70000000)
            ->assertJsonPath('data.totals.vip_amount', 0)
            ->assertJsonPath('data.totals.total', null)
            ->assertJsonPath('data.totals.complete', false);

        // With sale_method + payment_mode: full breakdown.
        $this->postJson('/admin/pre-invoices/preview', [
            'sale_method' => 'online',
            'payment_mode' => 'advance',
            'items' => [[
                'bundle_id' => $bundle->id,
                'quantity' => 100,
                'delivery_timing' => 'normal',
            ]],
        ])
            ->assertOk()
            ->assertJsonPath('data.totals.items_subtotal', 70000000)
            ->assertJsonPath('data.totals.sale_method_amount', 2800000)
            ->assertJsonPath('data.totals.tax_amount', 7280000)
            ->assertJsonPath('data.totals.total', 80080000)
            ->assertJsonPath('data.totals.advance_amount', 32032000)
            ->assertJsonPath('data.totals.remaining_amount', 48048000)
            ->assertJsonPath('data.totals.complete', true);
    }

    public function test_preview_reports_no_slots_when_none_are_open(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        // No production slots are opened.

        $this->postJson('/admin/pre-invoices/preview', ['items' => [[
            'bundle_id' => $bundle->id,
            'quantity' => 100,
            'delivery_timing' => 'normal',
        ]]])
            ->assertOk()
            ->assertJsonPath('data.items.0.over_horizon', true)
            ->assertJsonPath('data.items.0.unavailable_reason', 'no_slots')
            ->assertJsonPath('data.items.0.earliest_date', null);
    }

    public function test_preview_flags_below_moq(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle, , $b] = $this->makeBundle();

        $altItem = $bundle->bomItems()->where('change_type', 'alternative')->firstOrFail();

        $this->postJson('/admin/pre-invoices/preview', ['items' => [[
            'bundle_id' => $bundle->id,
            'quantity' => 30,
            'delivery_timing' => 'normal',
            'selections' => [
                'alternatives' => [['bundle_bom_item_id' => $altItem->id, 'product_id' => $b->id]],
            ],
        ]]])
            ->assertOk()
            ->assertJsonPath('data.items.0.required_moq', 50)
            ->assertJsonPath('data.items.0.below_moq', true);
    }

    public function test_advance_payment_creates_one_payment_with_the_given_amount(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $this->makeLead();

        $payload = $this->payload($bundle, ['delivery_timing' => 'vip'], [
            'sale_method' => 'broker',
            'payment_mode' => 'advance',
            'payments' => [
                ['method' => 'check', 'amount' => 50000000, 'receipt_media_id' => $this->makeMedia(), 'check_number' => 'CH-1', 'check_due_date' => now()->addDays(30)->toDateString()],
            ],
        ]);

        // items 70,000,000; vip 5% = 3,500,000; broker 8% = 5,600,000;
        // pre-tax 79,100,000; tax 10% = 7,910,000; total 87,010,000.
        // Pre-payment 50,000,000 => remaining 37,010,000.
        $response = $this->postJson('/admin/pre-invoices', $payload)
            ->assertOk()
            ->assertJsonPath('data.invoice.vip_amount', 3500000)
            ->assertJsonPath('data.invoice.sale_method_amount', 5600000)
            ->assertJsonPath('data.invoice.total', 87010000)
            ->assertJsonPath('data.invoice.advance_amount', 50000000)
            ->assertJsonPath('data.invoice.remaining_amount', 37010000)
            ->assertJsonCount(1, 'data.invoice.payments');

        $invoiceId = $response->json('data.invoice.id');

        $this->assertDatabaseHas('invoice_payments', ['invoice_id' => $invoiceId, 'role' => 'advance', 'method' => 'check', 'status' => 'pending', 'amount' => 50000000]);
    }

    public function test_list_returns_cards_with_stages_and_valid_until(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $this->makeLead();

        $invoiceId = $this->postJson('/admin/pre-invoices', $this->payload($bundle))->json('data.invoice.id');

        $this->getJson('/admin/pre-invoices')
            ->assertOk()
            ->assertJsonPath('data.0.id', $invoiceId)
            ->assertJsonPath('data.0.order_number', $invoiceId)
            ->assertJsonPath('data.0.customer.legal_name', 'Darji Kala')
            ->assertJsonPath('data.0.items.0.type', 'pre_invoice')
            ->assertJsonPath('data.0.items.0.bundle.name', 'Yalda Pack')
            // Default payload has a cash payment => receipt registered.
            ->assertJsonPath('data.0.stage', 'receipt_registered')
            ->assertJsonPath('data.0.stage_label', 'ثبت فیش')
            ->assertJsonPath('data.0.customer_approved', false)
            ->assertJsonPath('data.0.paid_amount', 0)
            ->assertJsonPath('data.0.total', 80080000)
            ->assertJsonPath('data.0.expired', false)
            ->assertJsonPath('meta.stages.all', 1)
            // Full payment (pending) covers the total, so not in receipt_registered.
            ->assertJsonPath('meta.stages.receipt_registered', 0)
            ->assertJsonPath('meta.stages.expired', 0);

        $this->assertNotNull($this->getJson('/admin/pre-invoices')->json('data.0.valid_until'));
    }

    public function test_card_stage_customer_approved_with_sla_and_no_payment(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $this->makeLead();

        $invoiceId = $this->postJson('/admin/pre-invoices', $this->payload($bundle))->json('data.invoice.id');

        // Drop the payment so only the SLA flag remains.
        Invoice::findOrFail($invoiceId)->payments()->delete();

        $this->postJson("/admin/pre-invoices/{$invoiceId}/sla", ['media_id' => $this->makeMedia()])->assertOk();

        $this->getJson('/admin/pre-invoices')
            ->assertOk()
            ->assertJsonPath('data.0.stage', 'customer_approved')
            ->assertJsonPath('data.0.stage_label', 'تایید مشتری')
            ->assertJsonPath('data.0.customer_approved', true);
    }

    public function test_list_stage_filter_receipt_registered(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $this->makeLead();

        // Advance payment below the 70% threshold.
        $this->postJson('/admin/pre-invoices', $this->payload($bundle, [], [
            'payment_mode' => 'advance',
            'payments' => [['method' => 'cash', 'amount' => 1000000, 'receipt_media_id' => $this->makeMedia()]],
        ]))->assertOk();

        $this->getJson('/admin/pre-invoices?stage=receipt_registered')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->getJson('/admin/pre-invoices?stage=finance_approved')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_list_type_filter_separates_pre_invoices_and_invoices(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();

        $this->makeLead('12345');
        $preInvoiceId = $this->postJson('/admin/pre-invoices', $this->payload($bundle))->json('data.invoice.id');

        $this->makeLead('54321');
        $invoiceId = $this->postJson('/admin/pre-invoices', $this->payload($bundle, [], ['pre_invoice_code' => '54321']))->json('data.invoice.id');
        Invoice::findOrFail($invoiceId)->update(['status' => 'finance_approved']);

        // type=pre_invoice → only the pre-invoice, with sales-side stages.
        $this->getJson('/admin/pre-invoices?type=pre_invoice')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $preInvoiceId)
            ->assertJsonPath('meta.type', 'pre_invoice')
            ->assertJsonMissingPath('meta.stages.finance_approved');

        // type=invoice → only the invoice, with operations-side stages.
        $this->getJson('/admin/pre-invoices?type=invoice')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $invoiceId)
            ->assertJsonPath('data.0.is_invoice', true)
            ->assertJsonMissingPath('meta.stages.customer_approved');

        // no type → both.
        $this->getJson('/admin/pre-invoices')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_commitment_form_returns_a_pdf(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $this->makeLead();

        $invoiceId = $this->postJson('/admin/pre-invoices', $this->payload($bundle))->json('data.invoice.id');

        $response = $this->get("/admin/pre-invoices/{$invoiceId}/commitment-form")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_upload_sla_sets_customer_approved(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $this->makeLead();

        $invoiceId = $this->postJson('/admin/pre-invoices', $this->payload($bundle))->json('data.invoice.id');
        $mediaId = $this->makeMedia();

        $this->postJson("/admin/pre-invoices/{$invoiceId}/sla", ['media_id' => $mediaId])
            ->assertOk()
            ->assertJsonPath('data.invoice.customer_approved', true)
            ->assertJsonPath('data.invoice.sla_media_id', $mediaId);

        $this->assertDatabaseHas('invoices', [
            'id' => $invoiceId,
            'customer_approved' => true,
            'sla_media_id' => $mediaId,
        ]);
    }

    public function test_cancel_refunds_paid_amount_to_wallet(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $this->makeLead();

        // Default payload = full payment; approve it so there is a paid amount.
        $invoiceId = $this->postJson('/admin/pre-invoices', $this->payload($bundle))->json('data.invoice.id');
        $invoice = Invoice::findOrFail($invoiceId);
        $invoice->payments()->update(['status' => 'paid', 'paid_at' => now()]);
        $invoice = $invoice->fresh();
        $paid = $invoice->totalPaid();

        $reason = RejectionReason::create(['context' => 'pre_invoice', 'title' => 'انصراف مشتری', 'is_active' => true]);

        $this->postJson("/admin/pre-invoices/{$invoiceId}/cancel", ['rejection_reason_id' => $reason->id])
            ->assertOk()
            ->assertJsonPath('data.invoice.status', 'cancelled');

        $this->assertDatabaseHas('invoices', [
            'id' => $invoiceId,
            'status' => 'cancelled',
            'rejection_reason_id' => $reason->id,
        ]);

        $wallet = CustomerWallet::where('customer_id', $invoice->customer_id)->firstOrFail();
        $this->assertEquals($paid, (float) $wallet->balance);

        $this->assertDatabaseHas('wallet_transactions', [
            'customer_wallet_id' => $wallet->id,
            'type' => 'credit',
            'reference_type' => Invoice::class,
            'reference_id' => $invoiceId,
        ]);
    }

    public function test_bank_accounts_endpoint_lists_config(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->getJson('/admin/pre-invoices/bank-accounts')
            ->assertOk()
            ->assertJsonPath('data.bank_accounts.0.id', 'mellat-ara')
            ->assertJsonPath('data.bank_accounts.0.label', 'بانک ملت - حساب شرکت آراهنر');
    }

    public function test_add_payment_stores_payment_date_and_bank_account(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $this->makeLead();

        $invoiceId = $this->postJson('/admin/pre-invoices', $this->payload($bundle))->json('data.invoice.id');

        $this->postJson("/admin/pre-invoices/{$invoiceId}/payments", [
            'amount' => 30000000,
            'method' => 'bank_transfer',
            'receipt_media_id' => $this->makeMedia(),
            'payment_date' => '1405/08/01',
            'bank_account_id' => 'mellat-ara',
        ])
            ->assertOk()
            ->assertJsonPath('data.invoice.payments.1.payment_date', '1405/08/01')
            ->assertJsonPath('data.invoice.payments.1.bank_account_id', 'mellat-ara')
            ->assertJsonPath('data.invoice.payments.1.bank_name', 'بانک ملت - حساب شرکت آراهنر');

        $this->assertDatabaseHas('invoice_payments', [
            'invoice_id' => $invoiceId,
            'bank_account_id' => 'mellat-ara',
            'bank_name' => 'بانک ملت - حساب شرکت آراهنر',
        ]);
    }

    public function test_payment_exposes_receipt_url(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $this->makeLead();

        $mediaId = $this->makeMedia();

        $response = $this->postJson('/admin/pre-invoices', $this->payload($bundle, [], [
            'payments' => [['method' => 'cash', 'receipt_media_id' => $mediaId]],
        ]))->assertOk();

        $this->assertSame($mediaId, $response->json('data.invoice.payments.0.receipt_media_id'));
        $this->assertNotNull($response->json('data.invoice.payments.0.receipt_url'));
    }

    public function test_add_payment_creates_a_pending_payment(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $this->makeLead();

        $invoiceId = $this->postJson('/admin/pre-invoices', $this->payload($bundle))->json('data.invoice.id');

        $this->postJson("/admin/pre-invoices/{$invoiceId}/payments", [
            'amount' => 30000000,
            'method' => 'bank_transfer',
            'receipt_media_id' => $this->makeMedia(),
            'transfer_reference' => 'TR-1',
        ])
            ->assertOk()
            ->assertJsonCount(2, 'data.invoice.payments');

        $this->assertDatabaseHas('invoice_payments', [
            'invoice_id' => $invoiceId,
            'method' => 'bank_transfer',
            'amount' => 30000000,
            'status' => 'pending',
        ]);
    }

    public function test_delivery_date_cannot_be_before_the_earliest_date(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $this->makeLead();

        $payload = $this->payload($bundle, ['delivery_date' => now()->addDay()->toDateString()]);

        $this->postJson('/admin/pre-invoices', $payload)->assertStatus(422);

        $payload['items'][0]['delivery_date'] = now()->addDays(30)->toDateString();

        $this->postJson('/admin/pre-invoices', $payload)->assertOk();
    }

    public function test_lead_must_be_at_invoice_stage(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $this->makeLead('99999', 'sale_assigned');

        $this->postJson('/admin/pre-invoices', $this->payload($bundle, [], ['pre_invoice_code' => '99999']))
            ->assertStatus(422);
    }

    public function test_only_one_pre_invoice_per_code(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $this->makeLead();

        $this->postJson('/admin/pre-invoices', $this->payload($bundle))->assertOk();
        $this->postJson('/admin/pre-invoices', $this->payload($bundle))->assertStatus(422);
    }

    public function test_shows_the_created_pre_invoice(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $this->makeLead();

        $id = $this->postJson('/admin/pre-invoices', $this->payload($bundle))->json('data.invoice.id');

        $this->getJson("/admin/pre-invoices/{$id}")
            ->assertOk()
            ->assertJsonPath('data.invoice.id', $id)
            ->assertJsonPath('data.invoice.pre_invoice_code', '12345')
            ->assertJsonPath('data.invoice.customer.legal_name', 'Darji Kala');
    }

    public function test_resolves_lead_from_code_with_customer_and_bundles(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $lead = $this->makeLead();
        $lead->bundles()->create(['bundle_id' => $bundle->id, 'quantity' => 20]);

        $this->getJson('/admin/pre-invoices/lead?pre_invoice_code=12345')
            ->assertOk()
            ->assertJsonPath('data.lead.pre_invoice_code', '12345')
            ->assertJsonPath('data.customer.legal_name', 'Darji Kala')
            ->assertJsonPath('data.customer_user.organizational_unit', 'hr')
            ->assertJsonPath('data.bundles.0.bundle_id', $bundle->id)
            ->assertJsonPath('data.bundles.0.quantity', 20)
            ->assertJsonPath('data.already_invoiced', false);
    }

    public function test_accepts_jalali_dates_and_returns_them_jalali(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $this->makeLead();

        $gregorian = now()->addDays(60)->toDateString();
        $jalali = JalaliDate::toJalaliDate(now()->addDays(60));

        $payload = $this->payload($bundle, ['delivery_date' => $jalali], [
            'payment_mode' => 'advance',
            'payments' => [
                ['method' => 'check', 'amount' => 10000000, 'receipt_media_id' => $this->makeMedia(), 'check_number' => 'CH-1', 'check_due_date' => $jalali],
            ],
        ]);

        $response = $this->postJson('/admin/pre-invoices', $payload)
            ->assertOk()
            ->assertJsonPath('data.invoice.items.0.delivery_date', $jalali)
            ->assertJsonPath('data.invoice.payments.0.check_due_date', $jalali);

        // The DB stores Gregorian dates, not Jalali.
        $this->assertDatabaseHas('invoice_items', [
            'id' => $response->json('data.invoice.items.0.id'),
            'delivery_date' => $gregorian,
        ]);
    }

    public function test_resolve_lead_returns_jalali_bundle_needed_date(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $lead = $this->makeLead();
        $lead->bundles()->create([
            'bundle_id' => $bundle->id,
            'quantity' => 20,
            'bundle_needed_date' => '1405/09/01',
        ]);

        $this->getJson('/admin/pre-invoices/lead?pre_invoice_code=12345')
            ->assertOk()
            ->assertJsonPath('data.bundles.0.bundle_needed_date', '1405/09/01');
    }

    public function test_resolve_lead_returns_404_for_unknown_code(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->getJson('/admin/pre-invoices/lead?pre_invoice_code=00000')->assertStatus(404);
    }
}
