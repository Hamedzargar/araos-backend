<?php

namespace Tests\Feature;

use App\Actions\Bundle\CreateBundleAction;
use App\Models\Admin;
use App\Models\Bundle;
use App\Models\Coupon;
use App\Models\CouponBudget;
use App\Models\Credit;
use App\Models\Customer;
use App\Models\CustomerUser;
use App\Models\CustomerWallet;
use App\Models\DesignProject;
use App\Models\Inquiry;
use App\Models\Invoice;
use App\Models\InvoiceItemComponent;
use App\Models\InvoicePayment;
use App\Models\Lead;
use App\Models\Product;
use App\Models\ProductionSlot;
use App\Models\RejectionReason;
use App\Models\Supplier;
use App\Models\SupplierQuote;
use App\Models\User;
use App\Support\JalaliDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PreInvoiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'pricing.dollar_to_rial' => 1000000,
            'pricing.pre_invoice_tax_rate' => 0.10,
            'pricing.vip_delivery_rate' => 0.05,
            'pricing.sale_method_rates' => [
                ['key' => 'online', 'label' => 'اینترنتی', 'rate' => 0.04],
                ['key' => 'broker', 'label' => 'واسطه', 'rate' => 0.08],
                ['key' => 'internal', 'label' => 'داخلی', 'rate' => 0.10],
            ],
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

        $supplier = Supplier::create(['name' => 'Sup '.Str::random(4), 'status' => 'approved', 'is_active' => true, 'is_profile_completed' => true]);

        $variation->suppliers()->syncWithoutDetaching([
            $supplier->id => ['is_primary' => true, 'inquiries_enabled' => true],
        ]);

        $quote = SupplierQuote::create([
            'product_id' => $variation->id,
            'supplier_id' => $supplier->id,
            'can_supply' => true,
            'offered_price' => $saleDollar * 1000000,
            'offered_price_dollar' => $saleDollar,
            'submitted_at' => now(),
        ]);

        foreach ($leadTimes as $tier) {
            $quote->leadTimes()->create($tier);
        }

        Inquiry::create([
            'product_id' => $variation->id,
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

    protected function makeLead(string $code = '12345', string $stage = 'funnel_3'): Lead
    {
        $customer = Customer::create([
            'legal_name' => 'Darji Kala',
            'national_id' => '14008824060',
            'economic_code' => '15698',
        ]);

        $customer->addresses()->create([
            'address_name' => 'Default',
            'postal_code' => '1234567890',
            'is_default' => true,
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
            'lead_code' => $code,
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
            'items' => [$item],
        ], $overrides);
    }

    /**
     * Create a pre-invoice, upload the SLA and approve a payment above the 70%
     * threshold so the invoice converts to `finance_approved` (Funnel 5).
     */
    protected function makeConvertedInvoice(Bundle $bundle, Lead $lead, float $paymentAmount = 600000000, string $code = '12345'): int
    {
        if (! ProductionSlot::query()->exists()) {
            $this->makeProductionSlots();
        }

        $invoiceId = $this->postJson('/admin/pre-invoices', $this->payload($bundle, [], ['pre_invoice_code' => $code]))
            ->assertOk()
            ->json('data.invoice.id');

        $this->postJson("/admin/pre-invoices/{$invoiceId}/sla", ['media_id' => $this->makeMedia()])
            ->assertOk();

        $paymentId = $this->postJson("/admin/pre-invoices/{$invoiceId}/payments", [
            'amount' => $paymentAmount,
            'method' => 'bank_transfer',
            'receipt_media_id' => $this->makeMedia(),
        ])->assertOk()->json('data.invoice.payments.0.id');

        $this->postJson("/admin/finance/pre-invoices/{$invoiceId}/payments/{$paymentId}/approve")
            ->assertOk();

        return $invoiceId;
    }

    public function test_creates_pre_invoice_and_computes_totals(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $lead = $this->makeLead();

        $response = $this->postJson('/admin/pre-invoices', $this->payload($bundle))
            ->assertOk()
            ->assertJsonPath('data.invoice.items_subtotal', 700000000)
            ->assertJsonPath('data.invoice.sale_method_amount', 28000000)
            ->assertJsonPath('data.invoice.tax_amount', 72800000)
            ->assertJsonPath('data.invoice.total', 800800000)
            ->assertJsonPath('data.invoice.advance_amount', 0)
            ->assertJsonPath('data.invoice.remaining_amount', 0)
            ->assertJsonPath('data.invoice.items.0.unit_price', 7000000)
            ->assertJsonPath('data.invoice.items.0.line_total', 700000000)
            ->assertJsonCount(0, 'data.invoice.payments');

        $invoiceId = $response->json('data.invoice.id');

        $this->assertDatabaseHas('invoices', [
            'id' => $invoiceId,
            'lead_id' => $lead->id,
            'pre_invoice_code' => '12345',
            'customer_id' => $lead->customer_id,
        ]);

        $this->assertNotNull($lead->fresh()->pre_invoice_created_at);
        $this->assertSame('funnel_4', $lead->fresh()->stage->value);
    }

    public function test_checkout_persists_funnel_3_shop_data(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();

        $customer = Customer::create([
            'legal_name' => 'placeholder',
            'national_id' => null,
            'economic_code' => null,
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

        $lead = Lead::create([
            'customer_id' => $customer->id,
            'customer_user_id' => $customerUser->id,
            'stage' => 'funnel_3',
            'lead_code' => '12345',
        ]);

        $this->postJson('/admin/pre-invoices', $this->payload($bundle, [], [
            'legal_name' => 'شرکت جدید',
            'national_id' => '14008824060',
            'economic_code' => '15698',
            'postal_code' => '1234567890',
        ]))->assertOk();

        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'legal_name' => 'شرکت جدید',
            'national_id' => '14008824060',
            'economic_code' => '15698',
        ]);

        $this->assertDatabaseHas('customer_addresses', [
            'customer_id' => $customer->id,
            'postal_code' => '1234567890',
            'is_default' => true,
        ]);

        $this->getJson("/admin/leads/{$lead->id}")
            ->assertOk()
            ->assertJsonPath('data.shop_data_complete', true);
    }

    public function test_checkout_requires_missing_shop_data(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();

        $customer = Customer::create([
            'legal_name' => 'placeholder',
            'national_id' => null,
            'economic_code' => null,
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

        Lead::create([
            'customer_id' => $customer->id,
            'customer_user_id' => $customerUser->id,
            'stage' => 'funnel_3',
            'lead_code' => '12345',
        ]);

        $this->postJson('/admin/pre-invoices', $this->payload($bundle))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['national_id', 'economic_code', 'postal_code']);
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

        // b(2×3) + c(5×1) + d(3×1) = 14 dollars => 14,000,000 rial.
        $response->assertJsonPath('data.invoice.items.0.unit_price', 14000000);

        $itemId = $response->json('data.invoice.items.0.id');

        $this->assertDatabaseHas('invoice_item_components', ['invoice_item_id' => $itemId, 'product_id' => $b->id, 'is_bom' => true, 'design_control_status' => 'substituted']);
        $this->assertDatabaseHas('invoice_item_components', ['invoice_item_id' => $itemId, 'product_id' => $designItem->product_id, 'is_custom_print' => true]);
        $this->assertDatabaseHas('invoice_item_components', ['invoice_item_id' => $itemId, 'product_id' => $branding->product_id, 'is_branding' => true]);
    }

    public function test_custom_print_box_specs_fall_back_to_the_root_parent(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle, , , $c] = $this->makeBundle();
        $this->makeLead();

        // Box specs live on the root parent, not the variation.
        $c->parent()->firstOrFail()->update([
            'material' => 'مقوای سخت',
            'box_length' => 23,
            'box_width' => 34,
            'box_height' => 23,
        ]);

        $designItem = $bundle->bomItems()->where('change_type', 'custom_design')->firstOrFail();

        $this->postJson('/admin/pre-invoices', $this->payload($bundle, [
            'selections' => [
                'custom_design' => [['bundle_bom_item_id' => $designItem->id, 'needed' => true]],
            ],
        ]))->assertOk();

        $component = InvoiceItemComponent::where('product_id', $c->id)->firstOrFail();

        $this->assertSame('مقوای سخت', $component->box_material);
        $this->assertNotNull($component->box_dimensions);
        $this->assertSame('مقوای سخت', $component->snapshots['custom_print']['box_material']);
        $this->assertNotNull($component->snapshots['custom_print']['box_dimensions']);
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
        // price: b(2×3) + c(5×1) = 11 dollars => 11,000,000 rial.
        $this->postJson('/admin/pre-invoices/preview', ['items' => [[
            'bundle_id' => $bundle->id,
            'quantity' => 100,
            'delivery_timing' => 'normal',
            'selections' => [
                'alternatives' => [['bundle_bom_item_id' => $altItem->id, 'product_id' => $b->id]],
            ],
        ]]])
            ->assertOk()
            ->assertJsonPath('data.items.0.unit_price', 11000000)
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
            ->assertJsonPath('data.items.0.earliest_date', null)
            ->assertJsonPath('data.items.0.unavailable_reason', fn ($reasons) => collect($reasons)->contains(
                fn ($reason) => str_contains($reason, $b->displayName())
                    && str_contains($reason, 'حداکثر تامین')
                    && str_contains($reason, '200')
            ));
    }

    public function test_preview_keeps_production_reason_when_supply_capacity_fails(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle, , $b] = $this->makeBundle();
        // No production slots are opened.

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
            ->assertJsonPath('data.items.0.over_horizon', true)
            ->assertJsonPath('data.items.0.unavailable_reason', fn ($reasons) => collect($reasons)->contains(
                fn ($reason) => str_contains($reason, 'حداکثر تامین')
            ) && collect($reasons)->contains(
                fn ($reason) => str_contains($reason, 'شیفت تولید')
            ));
    }

    public function test_preview_names_the_product_when_supply_quote_is_missing(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle, , $b] = $this->makeBundle();
        $this->makeProductionSlots();

        SupplierQuote::where('product_id', $b->id)->delete();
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
            ->assertJsonPath('data.items.0.unavailable_reason', fn ($reasons) => collect($reasons)->contains(
                fn ($reason) => str_contains($reason, $b->displayName()) && str_contains($reason, 'قیمت تامین')
            ));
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
            ->assertJsonPath('data.items.0.earliest_date', null)
            ->assertJsonPath('data.items.0.unavailable_reason', fn ($reasons) => collect($reasons)->contains(
                fn ($reason) => str_contains($reason, $b->displayName()) && str_contains($reason, '100')
            ));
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
            ->assertJsonPath('data.items.0.line_total', 700000000)
            ->assertJsonPath('data.totals.items_subtotal', 700000000)
            ->assertJsonPath('data.totals.vip_amount', 0)
            ->assertJsonPath('data.totals.total', null)
            ->assertJsonPath('data.totals.complete', false);

        // With sale_method: full breakdown. Payments are added after creation.
        $this->postJson('/admin/pre-invoices/preview', [
            'sale_method' => 'online',
            'items' => [[
                'bundle_id' => $bundle->id,
                'quantity' => 100,
                'delivery_timing' => 'normal',
            ]],
        ])
            ->assertOk()
            ->assertJsonPath('data.totals.items_subtotal', 700000000)
            ->assertJsonPath('data.totals.sale_method_amount', 28000000)
            ->assertJsonPath('data.totals.tax_amount', 72800000)
            ->assertJsonPath('data.totals.total', 800800000)
            ->assertJsonPath('data.totals.advance_amount', 0)
            ->assertJsonPath('data.totals.remaining_amount', 0)
            ->assertJsonPath('data.totals.complete', true);
    }

    public function test_custom_sale_method_label_and_rate_are_used(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        config(['pricing.sale_method_rates' => [
            ['key' => 'online', 'label' => 'اینترنتی', 'rate' => 0.04],
            ['key' => 'partner', 'label' => 'همکار', 'rate' => 0.12],
        ]]);

        [$bundle] = $this->makeBundle();
        $this->makeLead();

        $this->postJson('/admin/pre-invoices', $this->payload($bundle, [], ['sale_method' => 'partner']))
            ->assertOk()
            ->assertJsonPath('data.invoice.sale_method', 'partner')
            ->assertJsonPath('data.invoice.sale_method_label', 'همکار')
            ->assertJsonPath('data.invoice.sale_method_rate', 0.12)
            ->assertJsonPath('data.invoice.sale_method_amount', 84000000);
    }

    public function test_sale_methods_endpoint_returns_configured_methods(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        config(['pricing.sale_method_rates' => [
            ['key' => 'online', 'label' => 'اینترنتی', 'rate' => 0.04],
            ['key' => 'partner', 'label' => 'همکار', 'rate' => 0.12],
        ]]);

        $this->getJson('/admin/pre-invoices/sale-methods')
            ->assertOk()
            ->assertJsonCount(2, 'data.sale_methods')
            ->assertJsonPath('data.sale_methods.1.key', 'partner')
            ->assertJsonPath('data.sale_methods.1.label', 'همکار')
            ->assertJsonPath('data.sale_methods.1.rate', 0.12);
    }

    public function test_unknown_sale_method_is_rejected(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $this->makeLead();

        $this->postJson('/admin/pre-invoices', $this->payload($bundle, [], ['sale_method' => 'unknown']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('sale_method');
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
            ->assertJsonPath('data.items.0.unavailable_reason.0', fn ($reason) => is_string($reason) && str_contains($reason, 'شیفت تولید'))
            ->assertJsonPath('data.items.0.earliest_date', null);
    }

    public function test_preview_reports_insufficient_production_capacity(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();

        ProductionSlot::create([
            'date' => now()->toDateString(),
            'shift' => 1,
            'headcount' => 1,
            'status' => 'open',
            'total_capacity' => 100,
            'critical_capacity' => 30,
            'consumed_capacity' => 0,
        ]);

        $this->postJson('/admin/pre-invoices/preview', ['items' => [[
            'bundle_id' => $bundle->id,
            'quantity' => 100,
            'delivery_timing' => 'normal',
        ]]])
            ->assertOk()
            ->assertJsonPath('data.items.0.over_horizon', true)
            ->assertJsonPath('data.items.0.unavailable_reason', fn ($reasons) => collect($reasons)->contains(
                fn ($reason) => str_contains($reason, 'برای این سفارش کافی نیست')
            ));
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

    public function test_create_does_not_create_a_payment(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $this->makeLead();

        $payload = $this->payload($bundle, ['delivery_timing' => 'vip'], [
            'sale_method' => 'broker',
        ]);

        // items 700,000,000; vip 5% = 35,000,000; broker 8% = 56,000,000;
        // pre-tax 791,000,000; tax 10% = 79,100,000; total 870,100,000.
        $response = $this->postJson('/admin/pre-invoices', $payload)
            ->assertOk()
            ->assertJsonPath('data.invoice.vip_amount', 35000000)
            ->assertJsonPath('data.invoice.sale_method_amount', 56000000)
            ->assertJsonPath('data.invoice.total', 870100000)
            ->assertJsonPath('data.invoice.advance_amount', 0)
            ->assertJsonPath('data.invoice.remaining_amount', 0)
            ->assertJsonCount(0, 'data.invoice.payments');

        $invoiceId = $response->json('data.invoice.id');

        $this->assertDatabaseCount('invoice_payments', 0);

        // Payments are added after creation.
        $this->postJson("/admin/pre-invoices/{$invoiceId}/payments", [
            'amount' => 500000000,
            'method' => 'check',
            'receipt_media_id' => $this->makeMedia(),
            'check_number' => 'CH-1',
            'check_due_date' => now()->addDays(30)->toDateString(),
        ])
            ->assertOk()
            ->assertJsonCount(1, 'data.invoice.payments');

        $this->assertDatabaseHas('invoice_payments', ['invoice_id' => $invoiceId, 'role' => 'settlement', 'method' => 'check', 'status' => 'pending', 'amount' => 500000000]);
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
            // No payment is created at checkout.
            ->assertJsonPath('data.0.stage', 'pre_invoice')
            ->assertJsonPath('data.0.stage_label', 'پیش‌فاکتور')
            ->assertJsonPath('data.0.customer_approved', false)
            ->assertJsonPath('data.0.paid_amount', 0)
            ->assertJsonPath('data.0.total', 800800000)
            ->assertJsonPath('data.0.remaining_amount', 800800000)
            ->assertJsonPath('data.0.expired', false)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 1)
            ->assertJsonPath('meta.per_page', 15)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.from', 1)
            ->assertJsonPath('meta.to', 1)
            ->assertJsonPath('meta.stages.all', 1)
            ->assertJsonPath('meta.stages.receipt_registered', 1)
            ->assertJsonPath('meta.stages.expired', 0);

        $this->assertNotNull($this->getJson('/admin/pre-invoices')->json('data.0.valid_until'));
    }

    public function test_list_card_remaining_amount_excludes_coupons_and_paid_payments(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $this->makeLead();

        $id = $this->postJson('/admin/pre-invoices', $this->payload($bundle))->json('data.invoice.id');
        $invoice = Invoice::findOrFail($id);

        InvoicePayment::create([
            'invoice_id' => $invoice->id,
            'role' => 'settlement',
            'method' => 'coupon',
            'amount' => 1000000,
            'status' => 'paid',
            'source' => 'coupon',
        ]);

        InvoicePayment::create([
            'invoice_id' => $invoice->id,
            'role' => 'settlement',
            'method' => 'bank_transfer',
            'amount' => 50000000,
            'status' => 'paid',
            'source' => 'manual',
        ]);

        $this->getJson('/admin/pre-invoices')
            ->assertOk()
            ->assertJsonPath('data.0.remaining_amount', 800800000 - 1000000 - 50000000);
    }

    public function test_card_stage_customer_approved_with_sla_and_no_payment(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $this->makeLead();

        $invoiceId = $this->postJson('/admin/pre-invoices', $this->payload($bundle))->json('data.invoice.id');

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

        // A payment below the 70% threshold, added after creation.
        $invoiceId = $this->postJson('/admin/pre-invoices', $this->payload($bundle))->json('data.invoice.id');

        $this->postJson("/admin/pre-invoices/{$invoiceId}/payments", [
            'amount' => 10000000,
            'method' => 'cash',
            'receipt_media_id' => $this->makeMedia(),
        ])->assertOk();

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

    public function test_list_settlement_status_filter_and_stage_counts(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();

        $this->makeLead('12345');
        $pendingId = $this->postJson('/admin/pre-invoices', $this->payload($bundle))->json('data.invoice.id');

        $this->makeLead('54321');
        $settledId = $this->postJson('/admin/pre-invoices', $this->payload($bundle, [], ['pre_invoice_code' => '54321']))->json('data.invoice.id');
        $settled = Invoice::findOrFail($settledId);
        InvoicePayment::create([
            'invoice_id' => $settled->id,
            'role' => 'settlement',
            'method' => 'bank_transfer',
            'amount' => $settled->total,
            'status' => 'paid',
            'source' => 'manual',
        ]);

        $this->makeLead('99999');
        $invoiceId = $this->postJson('/admin/pre-invoices', $this->payload($bundle, [], ['pre_invoice_code' => '99999']))->json('data.invoice.id');
        $invoice = Invoice::findOrFail($invoiceId);
        $invoice->update(['status' => 'finance_approved']);
        InvoicePayment::create([
            'invoice_id' => $invoice->id,
            'role' => 'settlement',
            'method' => 'bank_transfer',
            'amount' => $invoice->total,
            'status' => 'paid',
            'source' => 'manual',
        ]);

        // A cancelled order is neither awaiting settlement nor settled, even when
        // its remaining amount is zero.
        $this->makeLead('77777');
        $cancelledId = $this->postJson('/admin/pre-invoices', $this->payload($bundle, [], ['pre_invoice_code' => '77777']))->json('data.invoice.id');
        $cancelled = Invoice::findOrFail($cancelledId);
        $cancelled->update(['status' => 'cancelled']);
        InvoicePayment::create([
            'invoice_id' => $cancelled->id,
            'role' => 'settlement',
            'method' => 'bank_transfer',
            'amount' => $cancelled->total,
            'status' => 'paid',
            'source' => 'manual',
        ]);

        $this->getJson('/admin/pre-invoices?settlement_status=pending')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $pendingId)
            ->assertJsonPath('meta.stages.all', 1);

        $this->getJson('/admin/pre-invoices?settlement_status=settled')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.stages.all', 2);

        $this->getJson('/admin/pre-invoices?type=pre_invoice&settlement_status=settled')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $settledId);

        $this->getJson('/admin/pre-invoices?type=pre_invoice&settlement_status=pending')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $pendingId);

        $this->getJson('/admin/pre-invoices?type=invoice&settlement_status=settled')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $invoiceId);

        $this->getJson('/admin/pre-invoices?type=invoice&settlement_status=pending')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson('/admin/pre-invoices?settlement_status=all')
            ->assertOk()
            ->assertJsonCount(4, 'data');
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

    public function test_invoice_pdf_returns_a_pdf(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $this->makeLead();

        $invoiceId = $this->postJson('/admin/pre-invoices', $this->payload($bundle))->json('data.invoice.id');

        $response = $this->get("/admin/pre-invoices/{$invoiceId}/pdf")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));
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

        // Add a payment after creation, then approve it so there is a paid amount.
        $invoiceId = $this->postJson('/admin/pre-invoices', $this->payload($bundle))->json('data.invoice.id');

        $this->postJson("/admin/pre-invoices/{$invoiceId}/payments", [
            'amount' => 800800000,
            'method' => 'cash',
            'receipt_media_id' => $this->makeMedia(),
        ])->assertOk();

        $invoice = Invoice::findOrFail($invoiceId);
        $invoice->payments()->update(['status' => 'paid', 'paid_at' => now()]);
        $invoice = $invoice->fresh();
        $paid = $invoice->refundablePaidAmount();

        $reason = RejectionReason::create(['context' => 'pre_invoice', 'title' => '?????? ?????', 'is_active' => true]);

        $this->postJson("/admin/pre-invoices/{$invoiceId}/cancel", ['rejection_reason_id' => $reason->id])
            ->assertOk()
            ->assertJsonPath('data.cancellation_request.status', 'approved')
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

    public function test_auto_cancel_cancels_coupon_and_credit_and_recharges_budget(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $this->makeLead();

        $invoiceId = $this->postJson('/admin/pre-invoices', $this->payload($bundle))->json('data.invoice.id');
        $invoice = Invoice::findOrFail($invoiceId);

        $budget = CouponBudget::create([
            'year' => 1405,
            'quarter' => 1,
            'amount' => 1000000,
            'status' => 'active',
        ]);

        $coupon = Coupon::create([
            'code' => 'CP-AUTO-CANCEL',
            'amount' => 100000,
            'status' => 'used',
            'coupon_budget_id' => $budget->id,
            'invoice_id' => $invoice->id,
            'customer_id' => $invoice->customer_id,
            'used_at' => now(),
        ]);

        $credit = Credit::create([
            'invoice_id' => $invoice->id,
            'requested_amount' => 500000,
            'due_date' => now()->addDays(30)->toDateString(),
            'status' => 'approved',
        ]);

        $creditPayment = InvoicePayment::create([
            'invoice_id' => $invoice->id,
            'role' => 'settlement',
            'method' => 'credit',
            'amount' => 500000,
            'status' => 'paid',
            'source' => 'credit',
            'credit_id' => $credit->id,
            'paid_at' => now(),
        ]);

        $reason = RejectionReason::create(['context' => 'pre_invoice', 'title' => '?????? ?????', 'is_active' => true]);

        $this->postJson("/admin/pre-invoices/{$invoiceId}/cancel", ['rejection_reason_id' => $reason->id])
            ->assertOk()
            ->assertJsonPath('data.cancellation_request.status', 'approved')
            ->assertJsonPath('data.invoice.status', 'cancelled');

        $this->assertDatabaseHas('coupons', [
            'id' => $coupon->id,
            'status' => 'cancelled',
            'invoice_id' => $invoice->id,
            'customer_id' => $invoice->customer_id,
        ]);
        $this->assertNotNull($coupon->fresh()->returned_at);

        // The cancelled coupon no longer reserves budget: it is recharged and
        // reported under returned_amount.
        $this->assertEquals(1000000, $budget->fresh()->availableAmount());
        $this->assertEquals(100000, (float) $budget->fresh()->returnedCoupons()->sum('amount'));

        $this->assertDatabaseHas('credits', [
            'id' => $credit->id,
            'status' => 'cancelled',
        ]);

        $this->assertDatabaseHas('invoice_payments', [
            'id' => $creditPayment->id,
            'status' => 'cancelled',
        ]);
    }

    public function test_pre_invoice_cancelled_before_conversion_frees_the_lead_code(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $lead = $this->makeLead();

        $invoiceId = $this->postJson('/admin/pre-invoices', $this->payload($bundle))->json('data.invoice.id');

        $reason = RejectionReason::create(['context' => 'pre_invoice', 'title' => 'Cancel', 'is_active' => true]);

        $this->postJson("/admin/pre-invoices/{$invoiceId}/cancel", ['rejection_reason_id' => $reason->id])
            ->assertOk()
            ->assertJsonPath('data.invoice.status', 'cancelled');

        $lead->refresh();
        $this->assertSame('funnel_3', $lead->stage->value);
        $this->assertNull($lead->pre_invoice_created_at);

        // The code resolves again and is not flagged as already invoiced.
        $this->getJson('/admin/pre-invoices/lead?pre_invoice_code=12345')
            ->assertOk()
            ->assertJsonPath('data.already_invoiced', false);

        // A new pre-invoice can be created with the same code.
        $this->postJson('/admin/pre-invoices', $this->payload($bundle))
            ->assertOk()
            ->assertJsonPath('data.invoice.pre_invoice_code', '12345');
    }

    public function test_converted_invoice_cancelled_keeps_the_lead_code_blocked(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $lead = $this->makeLead();

        $invoiceId = $this->postJson('/admin/pre-invoices', $this->payload($bundle))->json('data.invoice.id');
        $invoice = Invoice::findOrFail($invoiceId);
        $invoice->update(['status' => 'finance_approved']);

        // Simulate the conversion side effects (design project) so the invoice
        // is treated as converted, not as a pre-invoice cancelled before finance.
        DesignProject::create([
            'invoice_item_id' => $invoice->items()->firstOrFail()->id,
            'status' => 'pending',
        ]);

        $reason = RejectionReason::create(['context' => 'pre_invoice', 'title' => 'Cancel', 'is_active' => true]);

        $request = $this->postJson("/admin/pre-invoices/{$invoiceId}/cancel", ['rejection_reason_id' => $reason->id])
            ->assertOk()
            ->json('data.cancellation_request');

        $this->postJson("/admin/finance/pre-invoices/cancellation-requests/{$request['id']}/approve", [
            'cancellation_penalty' => 0,
        ])->assertOk();

        $lead->refresh();
        $this->assertSame('cancelled', $lead->stage->value);

        $this->getJson('/admin/pre-invoices/lead?pre_invoice_code=12345')
            ->assertOk()
            ->assertJsonPath('data.already_invoiced', true);

        $this->postJson('/admin/pre-invoices', $this->payload($bundle))
            ->assertStatus(422)
            ->assertJsonValidationErrors('pre_invoice_code');
    }

    public function test_paid_threshold_without_conversion_keeps_lead_in_funnel_4_and_cancel_refunds_wallet(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $lead = $this->makeLead();

        $invoiceId = $this->postJson('/admin/pre-invoices', $this->payload($bundle))
            ->assertOk()
            ->json('data.invoice.id');

        $paymentId = $this->postJson("/admin/pre-invoices/{$invoiceId}/payments", [
            'amount' => 600000000,
            'method' => 'bank_transfer',
            'receipt_media_id' => $this->makeMedia(),
        ])->assertOk()->json('data.invoice.payments.0.id');

        // Customer approval (SLA) is missing, so finance approval does not convert.
        $this->postJson("/admin/finance/pre-invoices/{$invoiceId}/payments/{$paymentId}/approve")
            ->assertOk();

        $this->assertDatabaseHas('invoices', ['id' => $invoiceId, 'status' => 'pre_invoice']);
        $this->assertSame('funnel_4', $lead->fresh()->stage->value);

        $reason = RejectionReason::create(['context' => 'pre_invoice', 'title' => 'انصراف مشتری', 'is_active' => true]);

        $this->postJson("/admin/pre-invoices/{$invoiceId}/cancel", ['rejection_reason_id' => $reason->id])
            ->assertOk()
            ->assertJsonPath('data.cancellation_request.status', 'approved')
            ->assertJsonPath('data.invoice.status', 'cancelled');

        $lead->refresh();
        $this->assertSame('funnel_3', $lead->stage->value);
        $this->assertNull($lead->pre_invoice_created_at);

        // The full paid amount is refunded to the customer wallet.
        $wallet = CustomerWallet::where('customer_id', $lead->customer_id)->firstOrFail();
        $this->assertEquals(600000000, (float) $wallet->balance);
        $this->assertDatabaseHas('wallet_transactions', [
            'customer_wallet_id' => $wallet->id,
            'type' => 'credit',
            'reference_type' => Invoice::class,
            'reference_id' => $invoiceId,
        ]);
    }

    public function test_converted_invoice_moves_lead_to_funnel_5_and_cancel_requires_finance_penalty(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $lead = $this->makeLead();

        $invoiceId = $this->makeConvertedInvoice($bundle, $lead);

        $this->assertDatabaseHas('invoices', ['id' => $invoiceId, 'status' => 'finance_approved']);
        $this->assertSame('funnel_5', $lead->fresh()->stage->value);

        $this->getJson("/admin/pre-invoices/{$invoiceId}")
            ->assertOk()
            ->assertJsonPath('data.invoice.can_request_cancellation', true);

        $reason = RejectionReason::create(['context' => 'pre_invoice', 'title' => 'انصراف مشتری', 'is_active' => true]);

        $requestId = $this->postJson("/admin/pre-invoices/{$invoiceId}/cancel", ['rejection_reason_id' => $reason->id])
            ->assertOk()
            ->assertJsonPath('data.cancellation_request.status', 'pending')
            ->assertJsonPath('data.invoice.status', 'finance_approved')
            ->json('data.cancellation_request.id');

        // The lead stays in Funnel 5 until finance decides.
        $this->assertSame('funnel_5', $lead->fresh()->stage->value);

        $this->getJson("/admin/pre-invoices/{$invoiceId}")
            ->assertOk()
            ->assertJsonPath('data.invoice.cancellation_pending', true)
            ->assertJsonPath('data.invoice.can_request_cancellation', false);

        // Finance declares the penalty (deduction) and approves the cancellation.
        $this->postJson("/admin/finance/pre-invoices/cancellation-requests/{$requestId}/approve", [
            'cancellation_penalty' => 100000000,
        ])->assertOk();

        $this->assertDatabaseHas('invoices', ['id' => $invoiceId, 'status' => 'cancelled']);
        $this->assertSame('cancelled', $lead->fresh()->stage->value);

        $wallet = CustomerWallet::where('customer_id', $lead->customer_id)->firstOrFail();
        $this->assertEquals(500000000, (float) $wallet->balance);

        // A converted (Funnel 5) cancellation keeps the pre-invoice code blocked.
        $this->assertSame('12345', $lead->fresh()->lead_code);
        $this->getJson('/admin/pre-invoices/lead?pre_invoice_code=12345')
            ->assertOk()
            ->assertJsonPath('data.already_invoiced', true);
    }

    public function test_funnel_5_cancel_with_zero_penalty_refunds_full_paid_amount(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $lead = $this->makeLead();

        $invoiceId = $this->makeConvertedInvoice($bundle, $lead);
        $this->assertSame('funnel_5', $lead->fresh()->stage->value);

        $reason = RejectionReason::create(['context' => 'pre_invoice', 'title' => 'انصراف مشتری', 'is_active' => true]);
        $requestId = $this->postJson("/admin/pre-invoices/{$invoiceId}/cancel", ['rejection_reason_id' => $reason->id])
            ->assertOk()
            ->json('data.cancellation_request.id');

        $this->postJson("/admin/finance/pre-invoices/cancellation-requests/{$requestId}/approve", [
            'cancellation_penalty' => 0,
        ])->assertOk();

        $wallet = CustomerWallet::where('customer_id', $lead->customer_id)->firstOrFail();
        $this->assertEquals(600000000, (float) $wallet->balance);
        $this->assertSame('cancelled', $lead->fresh()->stage->value);
    }

    public function test_cancellation_allowed_in_production_but_disabled_from_ready_for_delivery(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();

        // Production: cancellation is allowed via finance approval.
        $lead = $this->makeLead('12345');
        $invoiceId = $this->makeConvertedInvoice($bundle, $lead);
        $invoice = Invoice::findOrFail($invoiceId);
        $invoice->update(['status' => 'production']);

        $this->getJson("/admin/pre-invoices/{$invoiceId}")
            ->assertOk()
            ->assertJsonPath('data.invoice.can_request_cancellation', true);

        $reason = RejectionReason::create(['context' => 'pre_invoice', 'title' => 'انصراف مشتری', 'is_active' => true]);
        $requestId = $this->postJson("/admin/pre-invoices/{$invoiceId}/cancel", ['rejection_reason_id' => $reason->id])
            ->assertOk()
            ->assertJsonPath('data.cancellation_request.status', 'pending')
            ->json('data.cancellation_request.id');

        $this->postJson("/admin/finance/pre-invoices/cancellation-requests/{$requestId}/approve", [
            'cancellation_penalty' => 0,
        ])->assertOk();

        $this->assertDatabaseHas('invoices', ['id' => $invoiceId, 'status' => 'cancelled']);
        $this->assertSame('cancelled', $lead->fresh()->stage->value);

        // All unfinished batches were cancelled by the capacity release.
        $this->assertDatabaseMissing('production_batches', [
            'invoice_item_id' => $invoice->items()->firstOrFail()->id,
            'status' => 'waiting_for_warehouse_receipt',
        ]);

        // Ready for delivery: cancellation is disabled.
        $lead2 = $this->makeLead('54321');
        $invoiceId2 = $this->makeConvertedInvoice($bundle, $lead2, 600000000, '54321');
        Invoice::findOrFail($invoiceId2)->update(['status' => 'ready_for_delivery']);

        $this->getJson("/admin/pre-invoices/{$invoiceId2}")
            ->assertOk()
            ->assertJsonPath('data.invoice.can_request_cancellation', false);

        $this->postJson("/admin/pre-invoices/{$invoiceId2}/cancel", ['rejection_reason_id' => $reason->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors('invoice');

        $this->assertDatabaseHas('invoices', ['id' => $invoiceId2, 'status' => 'ready_for_delivery']);
    }

    public function test_full_payment_before_conversion_does_not_move_lead_to_invoiced(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $lead = $this->makeLead();
        $this->makeProductionSlots();

        CustomerWallet::create([
            'customer_id' => $lead->customer_id,
            'balance' => 800800000,
        ]);

        $invoiceId = $this->postJson('/admin/pre-invoices', $this->payload($bundle, [], [
            'wallet_amount' => 800800000,
        ]))->assertOk()->json('data.invoice.id');

        // Fully paid at checkout by wallet, but still a pre-invoice.
        $this->assertDatabaseHas('invoices', ['id' => $invoiceId, 'status' => 'pre_invoice']);
        $this->assertSame('funnel_4', $lead->fresh()->stage->value);

        $mediaId = $this->makeMedia();
        $this->postJson("/admin/pre-invoices/{$invoiceId}/sla", ['media_id' => $mediaId])->assertOk();

        // Finance approval of the invoice converts it and settles the lead.
        $this->postJson("/admin/finance/pre-invoices/{$invoiceId}/approve")->assertOk();

        $this->assertDatabaseHas('invoices', ['id' => $invoiceId, 'status' => 'finance_approved']);
        $this->assertSame('invoiced', $lead->fresh()->stage->value);
    }

    public function test_advance_is_blocked_in_funnel_4_and_funnel_5(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin, 'admin-api');

        foreach (['funnel_4', 'funnel_5'] as $stage) {
            $lead = $this->makeLead((string) random_int(10000, 99999), $stage);
            $lead->update(['admin_id' => $admin->id]);

            $this->postJson("/admin/leads/{$lead->id}/advance")
                ->assertStatus(422)
                ->assertJsonValidationErrors('stage');

            $this->assertSame($stage, $lead->fresh()->stage->value);
        }
    }

    public function test_cancellation_is_blocked_while_a_payment_is_pending(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $this->makeLead();

        $invoiceId = $this->postJson('/admin/pre-invoices', $this->payload($bundle))->json('data.invoice.id');

        $this->postJson("/admin/pre-invoices/{$invoiceId}/payments", [
            'amount' => 1000000,
            'method' => 'cash',
            'receipt_media_id' => $this->makeMedia(),
        ])->assertOk();

        $reason = RejectionReason::create(['context' => 'pre_invoice', 'title' => '?????? ?????', 'is_active' => true]);

        $this->postJson("/admin/pre-invoices/{$invoiceId}/cancel", ['rejection_reason_id' => $reason->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors('invoice');
    }

    public function test_finance_can_reject_cancellation_and_sale_can_request_again(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $this->makeLead();

        $invoiceId = $this->postJson('/admin/pre-invoices', $this->payload($bundle))->json('data.invoice.id');

        // Converted invoices still require finance approval for cancellation.
        Invoice::findOrFail($invoiceId)->update(['status' => 'finance_approved']);

        $reason = RejectionReason::create(['context' => 'pre_invoice', 'title' => '?????? ?????', 'is_active' => true]);
        $financeReason = RejectionReason::create(['context' => 'pre_invoice', 'title' => '??? ??????', 'is_active' => true]);

        $first = $this->postJson("/admin/pre-invoices/{$invoiceId}/cancel", ['rejection_reason_id' => $reason->id])
            ->assertOk()
            ->assertJsonPath('data.cancellation_request.status', 'pending')
            ->json('data.cancellation_request');

        $this->postJson("/admin/finance/pre-invoices/cancellation-requests/{$first['id']}/reject", [
            'rejection_reason_id' => $financeReason->id,
            'rejection_notes' => 'Not allowed',
        ])->assertOk()
            ->assertJsonPath('data.cancellation_request.status', 'rejected')
            ->assertJsonPath('data.invoice.status', 'finance_approved');

        $this->assertDatabaseHas('invoices', ['id' => $invoiceId, 'status' => 'finance_approved']);

        $second = $this->postJson("/admin/pre-invoices/{$invoiceId}/cancel", ['rejection_reason_id' => $reason->id])
            ->assertOk()
            ->assertJsonPath('data.cancellation_request.status', 'pending')
            ->json('data.cancellation_request');

        $this->assertNotSame($first['id'], $second['id']);
    }

    public function test_customer_show_exposes_wallet_balance(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $lead = $this->makeLead();
        $customer = $lead->customer;
        $customer->wallet()->create(['balance' => 123456]);

        $this->getJson("/admin/customers/{$customer->id}")
            ->assertOk()
            ->assertJsonPath('data.wallet.balance', 123456);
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
            'amount' => 300000000,
            'method' => 'bank_transfer',
            'receipt_media_id' => $this->makeMedia(),
            'payment_date' => '1405/08/01',
            'bank_account_id' => 'mellat-ara',
        ])
            ->assertOk()
            ->assertJsonPath('data.invoice.payments.0.payment_date', '1405/08/01')
            ->assertJsonPath('data.invoice.payments.0.bank_account_id', 'mellat-ara')
            ->assertJsonPath('data.invoice.payments.0.bank_name', 'بانک ملت - حساب شرکت آراهنر');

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

        $invoiceId = $this->postJson('/admin/pre-invoices', $this->payload($bundle))->json('data.invoice.id');
        $mediaId = $this->makeMedia();

        $response = $this->postJson("/admin/pre-invoices/{$invoiceId}/payments", [
            'amount' => 10000000,
            'method' => 'cash',
            'receipt_media_id' => $mediaId,
        ])->assertOk();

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
            'amount' => 300000000,
            'method' => 'bank_transfer',
            'receipt_media_id' => $this->makeMedia(),
            'transfer_reference' => 'TR-1',
        ])
            ->assertOk()
            ->assertJsonCount(1, 'data.invoice.payments');

        $this->assertDatabaseHas('invoice_payments', [
            'invoice_id' => $invoiceId,
            'method' => 'bank_transfer',
            'amount' => 300000000,
            'status' => 'pending',
        ]);
    }

    public function test_add_payment_is_rejected_on_cancelled_invoice(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $lead = $this->makeLead();

        $invoiceId = $this->postJson('/admin/pre-invoices', $this->payload($bundle))->json('data.invoice.id');

        CustomerWallet::create([
            'customer_id' => $lead->customer_id,
            'balance' => 1000000000,
        ]);

        $reason = RejectionReason::create(['context' => 'pre_invoice', 'title' => 'لغو سفارش', 'is_active' => true]);

        $this->postJson("/admin/pre-invoices/{$invoiceId}/cancel", ['rejection_reason_id' => $reason->id])
            ->assertOk()
            ->assertJsonPath('data.invoice.status', 'cancelled');

        $this->postJson("/admin/pre-invoices/{$invoiceId}/payments", [
            'amount' => 10000000,
            'method' => 'cash',
            'receipt_media_id' => $this->makeMedia(),
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('invoice');

        $this->postJson("/admin/pre-invoices/{$invoiceId}/payments", [
            'amount' => 10000000,
            'method' => 'wallet',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('invoice');

        $this->assertDatabaseCount('invoice_payments', 0);
        $this->assertDatabaseHas('customer_wallets', [
            'customer_id' => $lead->customer_id,
            'balance' => 1000000000,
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
        // The pre-invoice code is consumed in Funnel 3; a lead already past it
        // cannot create another pre-invoice.
        $this->makeLead('99999', 'funnel_4');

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

    public function test_stages_are_detailed_and_payment_is_percentage_driven(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $this->makeLead();

        $id = $this->postJson('/admin/pre-invoices', $this->payload($bundle))->json('data.invoice.id');

        $this->getJson("/admin/pre-invoices/{$id}")
            ->assertOk()
            ->assertJsonCount(5, 'data.invoice.stages')
            ->assertJsonPath('data.invoice.stages.0.key', 'created')
            ->assertJsonPath('data.invoice.stages.0.state', 'done')
            ->assertJsonPath('data.invoice.stages.1.key', 'sla')
            ->assertJsonPath('data.invoice.stages.2.key', 'payment')
            ->assertJsonPath('data.invoice.stages.2.state', 'pending')
            ->assertJsonPath('data.invoice.stages.2.state_label', 'در انتظار پرداخت')
            ->assertJsonPath('data.invoice.stages.2.can_act', true)
            ->assertJsonPath('data.invoice.stages.3.key', 'finance')
            ->assertJsonPath('data.invoice.stages.4.key', 'settlement')
            ->assertJsonPath('data.invoice.stages.4.state', 'pending')
            ->assertJsonPath('data.invoice.stages.4.state_label', 'در انتظار تسویه')
            ->assertJsonPath('data.invoice.stages.4.can_act', false)
            ->assertJsonPath('data.invoice.stages.4.next_action', null)
            ->assertJsonPath('data.invoice.stages.4.blocked_reason', 'پس از تایید مالی')
            ->assertJsonPath('data.invoice.stages.4.remaining_amount', 800800000)
            ->assertJsonPath('data.invoice.stages_progress.total', 5);

        // A pending payment below 70% asks for more uploads.
        $paymentId = $this->postJson("/admin/pre-invoices/{$id}/payments", [
            'amount' => 300000000,
            'method' => 'bank_transfer',
            'receipt_media_id' => $this->makeMedia(),
        ])->assertOk()->json('data.invoice.payments.0.id');

        $this->getJson("/admin/pre-invoices/{$id}")
            ->assertOk()
            ->assertJsonPath('data.invoice.stages.2.state', 'awaiting_upload_completion')
            ->assertJsonPath('data.invoice.stages.2.state_label', 'در انتظار تکمیل بارگذاری')
            ->assertJsonPath('data.invoice.stages.2.can_act', true);

        // Approving below 70% keeps the payment step waiting for more uploads.
        $this->postJson("/admin/finance/pre-invoices/{$id}/payments/{$paymentId}/approve")->assertOk();

        $this->getJson("/admin/pre-invoices/{$id}")
            ->assertOk()
            ->assertJsonPath('data.invoice.stages.2.state', 'awaiting_upload_completion')
            ->assertJsonPath('data.invoice.stages.2.state_label', 'در انتظار تکمیل بارگذاری')
            ->assertJsonPath('data.invoice.stages.2.can_act', true);
    }

    public function test_payment_stage_counts_only_active_non_coupon_non_credit_payments(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $this->makeLead();

        $id = $this->postJson('/admin/pre-invoices', $this->payload($bundle))->json('data.invoice.id');

        $invoice = Invoice::findOrFail($id);

        $base = [
            'invoice_id' => $invoice->id,
            'role' => 'settlement',
            'amount' => 1000000,
            'source' => 'manual',
        ];

        InvoicePayment::create(array_merge($base, ['method' => 'bank_transfer', 'status' => 'pending']));
        InvoicePayment::create(array_merge($base, ['method' => 'cash', 'status' => 'paid']));
        InvoicePayment::create(array_merge($base, ['method' => 'coupon', 'status' => 'paid', 'source' => 'coupon']));
        InvoicePayment::create(array_merge($base, ['method' => 'credit', 'status' => 'paid', 'source' => 'credit']));
        InvoicePayment::create(array_merge($base, ['method' => 'bank_transfer', 'status' => 'rejected']));

        $this->getJson("/admin/pre-invoices/{$id}")
            ->assertOk()
            ->assertJsonPath('data.invoice.stages.2.payments_count', 2);
    }

    public function test_finance_stage_waits_for_finance_after_threshold(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $this->makeLead();

        $id = $this->postJson('/admin/pre-invoices', $this->payload($bundle))->json('data.invoice.id');

        $paymentId = $this->postJson("/admin/pre-invoices/{$id}/payments", [
            'amount' => 600000000,
            'method' => 'bank_transfer',
            'receipt_media_id' => $this->makeMedia(),
        ])->assertOk()->json('data.invoice.payments.0.id');

        $this->postJson("/admin/finance/pre-invoices/{$id}/payments/{$paymentId}/approve")->assertOk();

        // Customer not approved yet, so the invoice does not convert; the paid
        // share is >= 70% so the payment step is done and finance waits.
        $this->getJson("/admin/pre-invoices/{$id}")
            ->assertOk()
            ->assertJsonPath('data.invoice.stages.2.state', 'done')
            ->assertJsonPath('data.invoice.stages.3.state', 'awaiting_finance_approval')
            ->assertJsonPath('data.invoice.stages.3.state_label', 'در انتظار تایید مالی')
            ->assertJsonPath('data.invoice.stages.3.can_act', false);
    }

    public function test_pending_payment_at_threshold_waits_for_finance(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $this->makeLead();

        $id = $this->postJson('/admin/pre-invoices', $this->payload($bundle))->json('data.invoice.id');

        // 70% uploaded but still pending finance approval.
        $this->postJson("/admin/pre-invoices/{$id}/payments", [
            'amount' => 600000000,
            'method' => 'bank_transfer',
            'receipt_media_id' => $this->makeMedia(),
        ])->assertOk();

        $this->getJson("/admin/pre-invoices/{$id}")
            ->assertOk()
            ->assertJsonPath('data.invoice.stages.2.state', 'awaiting_finance_approval')
            ->assertJsonPath('data.invoice.stages.2.state_label', 'در انتظار تایید مالی')
            ->assertJsonPath('data.invoice.stages.2.can_act', false)
            ->assertJsonPath('data.invoice.stages.3.state', 'awaiting_finance_approval')
            ->assertJsonPath('data.invoice.stages.3.state_label', 'در انتظار تایید مالی');
    }

    public function test_finance_stage_is_done_after_conversion(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $this->makeLead();

        $id = $this->postJson('/admin/pre-invoices', $this->payload($bundle))->json('data.invoice.id');

        Invoice::findOrFail($id)->update(['status' => 'finance_approved']);

        $this->getJson("/admin/pre-invoices/{$id}")
            ->assertOk()
            ->assertJsonPath('data.invoice.stages.3.state', 'done')
            ->assertJsonPath('data.invoice.stages.3.state_label', 'انجام شده')
            ->assertJsonPath('data.invoice.stages.4.key', 'settlement')
            ->assertJsonPath('data.invoice.stages.4.state', 'pending')
            ->assertJsonPath('data.invoice.stages.4.can_act', true)
            ->assertJsonPath('data.invoice.stages.4.next_action', 'add_payment')
            ->assertJsonPath('data.invoice.stages.4.next_action_label', 'ثبت پرداخت')
            ->assertJsonPath('data.invoice.stages.4.remaining_amount', 800800000)
            ->assertJsonPath('data.invoice.stages_progress.done', 2);
    }

    public function test_settlement_stage_is_done_when_fully_paid(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $this->makeLead();

        $id = $this->postJson('/admin/pre-invoices', $this->payload($bundle))->json('data.invoice.id');

        Invoice::findOrFail($id)->update(['status' => 'finance_approved']);

        InvoicePayment::create([
            'invoice_id' => $id,
            'role' => 'settlement',
            'method' => 'cash',
            'amount' => 800800000,
            'status' => 'paid',
            'source' => 'manual',
            'paid_at' => now(),
        ]);

        $this->getJson("/admin/pre-invoices/{$id}")
            ->assertOk()
            ->assertJsonPath('data.invoice.stages.4.state', 'done')
            ->assertJsonPath('data.invoice.stages.4.state_label', 'تسویه شده')
            ->assertJsonPath('data.invoice.stages.4.can_act', false)
            ->assertJsonPath('data.invoice.stages.4.next_action', null)
            ->assertJsonPath('data.invoice.stages.4.remaining_amount', 0)
            ->assertJsonPath('data.invoice.stages_progress.done', 4)
            ->assertJsonPath('data.invoice.stages_progress.total', 5);
    }

    public function test_settlement_stage_is_cancelled_for_cancelled_orders(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $this->makeLead();

        $id = $this->postJson('/admin/pre-invoices', $this->payload($bundle))->json('data.invoice.id');

        Invoice::findOrFail($id)->update(['status' => 'cancelled']);

        $this->getJson("/admin/pre-invoices/{$id}")
            ->assertOk()
            ->assertJsonCount(5, 'data.invoice.stages')
            ->assertJsonPath('data.invoice.stages.4.key', 'settlement')
            ->assertJsonPath('data.invoice.stages.4.state', 'cancelled')
            ->assertJsonPath('data.invoice.stages.4.state_label', 'لغو شده')
            ->assertJsonPath('data.invoice.stages.4.can_act', false)
            ->assertJsonPath('data.invoice.stages.4.next_action', null)
            ->assertJsonPath('data.invoice.stages.4.next_action_label', null)
            ->assertJsonPath('data.invoice.stages.4.blocked_reason', 'سفارش لغو شده است.')
            ->assertJsonPath('data.invoice.stages.4.remaining_amount', 800800000)
            ->assertJsonPath('data.invoice.stages_progress.total', 5);
    }

    public function test_payment_can_be_added_after_conversion(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $this->makeLead();

        $id = $this->postJson('/admin/pre-invoices', $this->payload($bundle))->json('data.invoice.id');

        Invoice::findOrFail($id)->update(['status' => 'supply']);

        $this->postJson("/admin/pre-invoices/{$id}/payments", [
            'amount' => 100000000,
            'method' => 'bank_transfer',
            'receipt_media_id' => $this->makeMedia(),
        ])->assertOk()
            ->assertJsonPath('data.invoice.stages.4.key', 'settlement')
            ->assertJsonPath('data.invoice.stages.4.can_act', true);
    }

    public function test_resolves_lead_from_code_with_customer_and_bundles(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $lead = $this->makeLead();
        $lead->items()->create(['type' => 'bundle', 'bundle_id' => $bundle->id, 'quantity' => 20]);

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

        $payload = $this->payload($bundle, ['delivery_date' => $jalali]);

        $response = $this->postJson('/admin/pre-invoices', $payload)
            ->assertOk()
            ->assertJsonPath('data.invoice.items.0.delivery_date', $jalali);

        $invoiceId = $response->json('data.invoice.id');

        $this->postJson("/admin/pre-invoices/{$invoiceId}/payments", [
            'amount' => 100000000,
            'method' => 'check',
            'receipt_media_id' => $this->makeMedia(),
            'check_number' => 'CH-1',
            'check_due_date' => $jalali,
        ])
            ->assertOk()
            ->assertJsonPath('data.invoice.payments.0.check_due_date', $jalali);

        // The DB stores Gregorian dates, not Jalali.
        $this->assertDatabaseHas('invoice_items', [
            'id' => $response->json('data.invoice.items.0.id'),
            'delivery_date' => $gregorian,
        ]);
    }

    public function test_resolve_lead_returns_bundles(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $lead = $this->makeLead();
        $lead->items()->create([
            'type' => 'bundle',
            'bundle_id' => $bundle->id,
            'quantity' => 20,
        ]);

        $this->getJson('/admin/pre-invoices/lead?pre_invoice_code=12345')
            ->assertOk()
            ->assertJsonPath('data.bundles.0.bundle_id', $bundle->id);
    }

    public function test_resolve_lead_returns_404_for_unknown_code(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $this->getJson('/admin/pre-invoices/lead?pre_invoice_code=00000')->assertStatus(404);
    }

    public function test_coupon_codes_create_a_payment_and_keep_the_total(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $lead = $this->makeLead();

        $budget = CouponBudget::create([
            'year' => 1405,
            'quarter' => 1,
            'amount' => 100000000,
            'status' => 'active',
        ]);
        $coupon = Coupon::create([
            'code' => 'CP-1',
            'amount' => 50000000,
            'status' => 'unused',
            'coupon_budget_id' => $budget->id,
        ]);

        $response = $this->postJson('/admin/pre-invoices', $this->payload($bundle, [], [
            'coupon_codes' => ['CP-1'],
        ]))
            ->assertOk()
            ->assertJsonPath('data.invoice.discount_amount', 50000000)
            ->assertJsonPath('data.invoice.total', 800800000)
            ->assertJsonPath('data.invoice.coupons.0.code', 'CP-1')
            ->assertJsonPath('data.invoice.payments.0.method', 'coupon')
            ->assertJsonPath('data.invoice.payments.0.amount', 50000000)
            ->assertJsonPath('data.invoice.payments.0.status', 'paid')
            ->assertJsonPath('data.invoice.payments.0.source', 'coupon')
            ->assertJsonPath('data.invoice.tracking.paid_amount', 50000000);

        $invoiceId = $response->json('data.invoice.id');

        $this->getJson("/admin/pre-invoices/{$invoiceId}")
            ->assertOk()
            ->assertJsonPath('data.invoice.payments.0.method', 'coupon')
            ->assertJsonPath('data.invoice.payments.0.source', 'coupon')
            ->assertJsonPath('data.invoice.payments.0.amount', 50000000);

        $this->assertDatabaseHas('coupons', [
            'id' => $coupon->id,
            'status' => 'used',
            'invoice_id' => $invoiceId,
            'customer_id' => $lead->customer_id,
        ]);
    }

    public function test_using_a_coupon_after_creation_adds_a_payment(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $this->makeLead();

        $invoiceId = $this->postJson('/admin/pre-invoices', $this->payload($bundle))->json('data.invoice.id');

        $budget = CouponBudget::create([
            'year' => 1405,
            'quarter' => 1,
            'amount' => 100000000,
            'status' => 'active',
        ]);
        $coupon = Coupon::create([
            'code' => 'CP-1',
            'amount' => 50000000,
            'status' => 'unused',
            'coupon_budget_id' => $budget->id,
        ]);

        $this->postJson("/admin/coupons/{$coupon->id}/use", [
            'invoice_id' => $invoiceId,
        ])->assertOk();

        $this->getJson("/admin/pre-invoices/{$invoiceId}")
            ->assertOk()
            ->assertJsonPath('data.invoice.payments.0.method', 'coupon')
            ->assertJsonPath('data.invoice.payments.0.source', 'coupon')
            ->assertJsonPath('data.invoice.payments.0.amount', 50000000)
            ->assertJsonPath('data.invoice.payments.0.status', 'paid');
    }

    public function test_preview_applies_coupon_codes(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();

        $budget = CouponBudget::create([
            'year' => 1405,
            'quarter' => 1,
            'amount' => 100000000,
            'status' => 'active',
        ]);
        Coupon::create([
            'code' => 'CP-1',
            'amount' => 50000000,
            'status' => 'unused',
            'coupon_budget_id' => $budget->id,
        ]);

        $this->postJson('/admin/pre-invoices/preview', [
            'sale_method' => 'online',
            'coupon_codes' => ['CP-1'],
            'items' => [[
                'bundle_id' => $bundle->id,
                'quantity' => 100,
                'delivery_timing' => 'normal',
            ]],
        ])
            ->assertOk()
            ->assertJsonPath('data.coupons.0.code', 'CP-1')
            ->assertJsonPath('data.totals.discount_amount', 50000000)
            ->assertJsonPath('data.totals.total', 800800000)
            ->assertJsonPath('data.totals.remaining_after_coupons', 750800000);
    }

    public function test_coupon_and_wallet_are_applied_after_the_total(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $lead = $this->makeLead();

        $budget = CouponBudget::create([
            'year' => 1405,
            'quarter' => 1,
            'amount' => 100000000,
            'status' => 'active',
        ]);
        Coupon::create([
            'code' => 'CP-1',
            'amount' => 50000000,
            'status' => 'unused',
            'coupon_budget_id' => $budget->id,
        ]);

        CustomerWallet::create([
            'customer_id' => $lead->customer_id,
            'balance' => 1000000000,
        ]);

        $this->postJson('/admin/pre-invoices', $this->payload($bundle, [], [
            'coupon_codes' => ['CP-1'],
            'wallet_amount' => 300000000,
        ]))
            ->assertOk()
            ->assertJsonPath('data.invoice.total', 800800000)
            ->assertJsonPath('data.invoice.discount_amount', 50000000)
            ->assertJsonCount(2, 'data.invoice.payments')
            ->assertJsonPath('data.invoice.tracking.paid_amount', 350000000);

        $this->assertDatabaseHas('customer_wallets', [
            'customer_id' => $lead->customer_id,
            'balance' => 700000000,
        ]);
    }

    public function test_invalid_coupon_code_is_rejected(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $this->makeLead();

        $this->postJson('/admin/pre-invoices', $this->payload($bundle, [], [
            'coupon_codes' => ['NOPE'],
        ]))->assertStatus(422);
    }

    public function test_wallet_payment_debits_the_customer_wallet(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $lead = $this->makeLead();

        $invoiceId = $this->postJson('/admin/pre-invoices', $this->payload($bundle))->json('data.invoice.id');

        CustomerWallet::create([
            'customer_id' => $lead->customer_id,
            'balance' => 1000000000,
        ]);

        $this->postJson("/admin/pre-invoices/{$invoiceId}/payments", [
            'amount' => 300000000,
            'method' => 'wallet',
        ])
            ->assertOk()
            ->assertJsonPath('data.invoice.payments.0.method', 'wallet')
            ->assertJsonPath('data.invoice.payments.0.status', 'paid')
            ->assertJsonPath('data.invoice.payments.0.source', 'wallet');

        $this->assertDatabaseHas('customer_wallets', [
            'customer_id' => $lead->customer_id,
            'balance' => 700000000,
        ]);
        $this->assertDatabaseHas('wallet_transactions', [
            'type' => 'debit',
            'amount' => 300000000,
            'reference_type' => Invoice::class,
            'reference_id' => $invoiceId,
        ]);
    }

    public function test_wallet_payment_rejects_insufficient_balance(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $lead = $this->makeLead();

        $invoiceId = $this->postJson('/admin/pre-invoices', $this->payload($bundle))->json('data.invoice.id');

        CustomerWallet::create([
            'customer_id' => $lead->customer_id,
            'balance' => 1000,
        ]);

        $this->postJson("/admin/pre-invoices/{$invoiceId}/payments", [
            'amount' => 300000000,
            'method' => 'wallet',
        ])->assertStatus(422);
    }

    public function test_wallet_payment_rejects_more_than_remaining(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $lead = $this->makeLead();

        $invoiceId = $this->postJson('/admin/pre-invoices', $this->payload($bundle))->json('data.invoice.id');

        CustomerWallet::create([
            'customer_id' => $lead->customer_id,
            'balance' => 1000000000,
        ]);

        $this->postJson("/admin/pre-invoices/{$invoiceId}/payments", [
            'amount' => 900000000,
            'method' => 'wallet',
        ])->assertStatus(422);
    }

    public function test_resolve_lead_returns_wallet_balance(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $lead = $this->makeLead();

        CustomerWallet::create([
            'customer_id' => $lead->customer_id,
            'balance' => 1234560,
        ]);

        $this->getJson('/admin/pre-invoices/lead?pre_invoice_code=12345')
            ->assertOk()
            ->assertJsonPath('data.wallet.balance', 1234560);
    }

    public function test_wallet_amount_on_create_debits_wallet_and_creates_paid_payment(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $lead = $this->makeLead();

        CustomerWallet::create([
            'customer_id' => $lead->customer_id,
            'balance' => 1000000000,
        ]);

        $response = $this->postJson('/admin/pre-invoices', $this->payload($bundle, [], [
            'wallet_amount' => 300000000,
        ]))
            ->assertOk()
            ->assertJsonPath('data.invoice.payments.0.method', 'wallet')
            ->assertJsonPath('data.invoice.payments.0.status', 'paid')
            ->assertJsonPath('data.invoice.payments.0.source', 'wallet')
            ->assertJsonPath('data.invoice.tracking.paid_amount', 300000000);

        $invoiceId = $response->json('data.invoice.id');

        $this->assertDatabaseHas('customer_wallets', [
            'customer_id' => $lead->customer_id,
            'balance' => 700000000,
        ]);
        $this->assertDatabaseHas('wallet_transactions', [
            'type' => 'debit',
            'amount' => 300000000,
            'reference_type' => Invoice::class,
            'reference_id' => $invoiceId,
        ]);
    }

    public function test_wallet_amount_on_create_rejects_insufficient_balance(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $lead = $this->makeLead();

        CustomerWallet::create([
            'customer_id' => $lead->customer_id,
            'balance' => 1000,
        ]);

        $this->postJson('/admin/pre-invoices', $this->payload($bundle, [], [
            'wallet_amount' => 300000000,
        ]))->assertStatus(422);
    }

    public function test_preview_returns_remaining_after_wallet(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();

        $this->postJson('/admin/pre-invoices/preview', [
            'sale_method' => 'online',
            'wallet_amount' => 300000000,
            'items' => [[
                'bundle_id' => $bundle->id,
                'quantity' => 100,
                'delivery_timing' => 'normal',
            ]],
        ])
            ->assertOk()
            ->assertJsonPath('data.totals.wallet_amount', 300000000)
            ->assertJsonPath('data.totals.remaining_after_wallet', 500800000);
    }

    public function test_preview_exposes_extra_fees_breakdown(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle] = $this->makeBundle();
        $bundle->update(['extra_fees' => 10]);

        $this->postJson('/admin/pre-invoices/preview', [
            'sale_method' => 'online',
            'items' => [[
                'bundle_id' => $bundle->id,
                'quantity' => 100,
                'delivery_timing' => 'normal',
            ]],
        ])
            ->assertOk()
            ->assertJsonPath('data.items.0.extra_fees_percent', 10)
            ->assertJsonPath('data.items.0.extra_fees_amount', 700000)
            ->assertJsonPath('data.totals.extra_fees_amount', 70000000);
    }

    public function test_product_files_on_parent_mark_the_component_as_cloud(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        [$bundle, $a] = $this->makeBundle();
        $this->makeLead();

        DB::table('media')->insert([
            'model_type' => Product::class,
            'model_id' => $a->parent_id,
            'collection_name' => 'product-files',
            'name' => 'die-cut',
            'file_name' => 'die-cut.pdf',
            'mime_type' => 'application/pdf',
            'disk' => 'local',
            'size' => 1024,
            'manipulations' => json_encode([]),
            'custom_properties' => json_encode([]),
            'generated_conversions' => json_encode([]),
            'responsive_images' => json_encode([]),
        ]);

        $response = $this->postJson('/admin/pre-invoices', $this->payload($bundle))->assertOk();

        $itemId = $response->json('data.invoice.items.0.id');

        $component = InvoiceItemComponent::query()
            ->where('invoice_item_id', $itemId)
            ->where('product_id', $a->id)
            ->firstOrFail();

        $this->assertTrue((bool) $component->is_cloud);
        $this->assertTrue($component->requiresDesignSync());
        $this->assertNotEmpty($component->snapshots['files'] ?? []);
    }
}
