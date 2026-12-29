<?php

namespace Tests\Feature;

use App\Actions\Inquiry\SaveSupplierQuoteAction;
use App\Models\Admin;
use App\Models\Brand;
use App\Models\Bundle;
use App\Models\Color;
use App\Models\Customer;
use App\Models\CustomerUser;
use App\Models\Inquiry;
use App\Models\Lead;
use App\Models\PriceInquiryRequest;
use App\Models\Product;
use App\Models\ProductPriceHistory;
use App\Models\Supplier;
use App\Models\SupplierQuote;
use App\Models\UnitOfMeasure;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Support\JalaliDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PriceInquiryTest extends TestCase
{
    use RefreshDatabase;

    protected function makeAdmin(): Admin
    {
        $role = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'admin-api']);

        $admin = Admin::create([
            'first_name' => 'Sale',
            'last_name' => 'Admin',
            'email' => 'sale'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);

        $admin->assignRole($role);

        return $admin;
    }

    protected function makeVariation(string $name = 'Product'): Product
    {
        $parent = Product::create([
            'name' => $name.' Parent',
            'slug' => Str::slug($name).'-p-'.Str::random(4),
        ]);

        return Product::create([
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::random(4),
            'parent_id' => $parent->id,
        ]);
    }

    protected function makeSupplier(): Supplier
    {
        return Supplier::create([
            'name' => 'Supplier '.Str::random(4),
            'status' => 'approved',
            'is_active' => true,
            'is_profile_completed' => true,
        ]);
    }

    protected function attachSystematicPrice(Product $variation, Supplier $supplier, float $price, ?string $ttl = null): void
    {
        $variation->suppliers()->syncWithoutDetaching([
            $supplier->id => [
                'is_primary' => true,
                'inquiries_enabled' => true,
                'last_quoted_price' => $price,
                'last_quoted_at' => now(),
            ],
        ]);

        $quote = SupplierQuote::create([
            'product_id' => $variation->id,
            'supplier_id' => $supplier->id,
            'can_supply' => true,
            'offered_price' => $price,
            'price_ttl' => $ttl,
            'submitted_at' => now(),
        ]);

        $quote->leadTimes()->create(['max_quantity' => 1000, 'normal_days' => 5, 'vip_days' => 2]);

        Inquiry::create([
            'product_id' => $variation->id,
            'request_code' => Inquiry::generateRequestCode(),
            'status' => 'approved',
        ]);
    }

    protected function makeLead(): Lead
    {
        $customer = Customer::create(['legal_name' => 'Test Customer']);

        $user = User::create([
            'first_name' => 'Test',
            'last_name' => 'User',
            'phone_number' => '09'.random_int(100000000, 999999999),
            'email' => 'test'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);

        $customerUser = CustomerUser::create([
            'customer_id' => $customer->id,
            'user_id' => $user->id,
            'organizational_unit' => 'marketing',
            'organizational_position' => 'manager',
        ]);

        return Lead::create([
            'customer_id' => $customer->id,
            'customer_user_id' => $customerUser->id,
            'stage' => 'funnel_3',
            'lead_code' => '12345',
        ]);
    }

    public function test_sale_card_includes_sku_type_stock_and_last_inquiry(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $warehouse = Warehouse::create(['name' => 'Main', 'is_main' => true]);
        $color = Color::create(['name' => 'مشکی', 'hex' => '#000000', 'is_active' => true]);

        $variation = $this->makeVariation('Card');
        $variation->update([
            'sku' => 'BOM-DIG-001',
            'product_type' => 'printed',
            'color_id' => $color->id,
        ]);

        WarehouseStock::create([
            'warehouse_id' => $warehouse->id,
            'product_id' => $variation->id,
            'on_hand' => 50,
            'reserved' => 10,
        ]);

        $this->getJson('/admin/sales/products')
            ->assertOk()
            ->assertJsonPath('data.0.sku', 'BOM-DIG-001')
            ->assertJsonPath('data.0.product_type', 'printed')
            ->assertJsonPath('data.0.product_type_label', 'چاپی')
            ->assertJsonPath('data.0.stock_quantity', 40)
            ->assertJsonPath('data.0.color.id', $color->id);
    }

    public function test_sale_products_can_be_filtered_and_sorted_by_price(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $cheap = $this->makeVariation('Cheap');
        $expensive = $this->makeVariation('Expensive');
        $supplier = $this->makeSupplier();

        $this->attachSystematicPrice($cheap, $supplier, 100000, JalaliDate::toJalali(now()->addDays(5), 'Y/m/d'));
        $this->attachSystematicPrice($expensive, $supplier, 200000, JalaliDate::toJalali(now()->addDays(5), 'Y/m/d'));

        $this->getJson('/admin/sales/products?sort=price_asc')
            ->assertOk()
            ->assertJsonPath('data.0.id', $cheap->id)
            ->assertJsonPath('data.1.id', $expensive->id);

        $this->getJson('/admin/sales/products?sort=price_desc')
            ->assertOk()
            ->assertJsonPath('data.0.id', $expensive->id)
            ->assertJsonPath('data.1.id', $cheap->id);

        $this->getJson('/admin/sales/products?price_status=priced')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->getJson('/admin/sales/products?price_status=unpriced')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson('/admin/sales/products?price_min=150000')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $expensive->id);
    }

    public function test_sale_single_view_includes_gallery_brand_dimensions_and_specs(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $brand = Brand::create(['name' => 'Brand X', 'slug' => 'brand-x']);
        $unit = UnitOfMeasure::create(['name' => 'عدد', 'symbol' => 'عدد']);

        $parent = Product::create([
            'name' => 'Root',
            'slug' => 'root-'.Str::random(4),
            'brand_id' => $brand->id,
            'unit_of_measure_id' => $unit->id,
            'short_description' => 'Short',
            'long_description' => 'Long',
            'weight' => 1.5,
            'length' => 10,
            'width' => 5,
            'height' => 3,
            'material' => 'Paper',
            'storage_info' => 'Dry',
            'has_expiration' => false,
            'needs_serial' => false,
            'metadata' => ['color' => 'black'],
        ]);

        Product::create([
            'name' => 'Variation',
            'slug' => 'variation-'.Str::random(4),
            'parent_id' => $parent->id,
        ]);

        $this->getJson("/admin/sales/products/{$parent->id}")
            ->assertOk()
            ->assertJsonPath('data.product.id', $parent->id)
            ->assertJsonPath('data.product.brand.id', $brand->id)
            ->assertJsonPath('data.product.short_description', 'Short')
            ->assertJsonPath('data.product.dimensions.weight', 1.5)
            ->assertJsonPath('data.product.specs.material', 'Paper')
            ->assertJsonPath('data.product.specs.metadata.color', 'black')
            ->assertJsonCount(1, 'data.product.variations');
    }

    public function test_sale_card_shows_systematic_price_and_hides_request(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $variation = $this->makeVariation('Priced');
        $supplier = $this->makeSupplier();
        $this->attachSystematicPrice(
            $variation,
            $supplier,
            100000,
            JalaliDate::toJalali(now()->addDays(5), 'Y/m/d'),
        );

        $this->getJson('/admin/sales/products')
            ->assertOk()
            ->assertJsonPath('data.0.id', $variation->id)
            ->assertJsonPath('data.0.display_price', 100000)
            ->assertJsonPath('data.0.display_price_source', 'systematic')
            ->assertJsonPath('data.0.can_request_price', false)
            ->assertJsonPath('data.0.request_label', null);
    }

    public function test_sale_can_request_price_when_no_systematic_price(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $variation = $this->makeVariation('Unpriced');

        $this->getJson('/admin/sales/products')
            ->assertOk()
            ->assertJsonPath('data.0.id', $variation->id)
            ->assertJsonPath('data.0.display_price', null)
            ->assertJsonPath('data.0.can_request_price', true)
            ->assertJsonPath('data.0.has_history', false)
            ->assertJsonPath('data.0.request_label', 'request');

        $this->postJson('/admin/sales/price-inquiries', [
            'product_id' => $variation->id,
            'quantity' => 100,
            'description' => 'نیاز به استعلام',
        ])->assertCreated()
            ->assertJsonPath('data.price_inquiry.product_id', $variation->id)
            ->assertJsonPath('data.price_inquiry.status', 'pending');

        $this->assertDatabaseHas('price_inquiry_requests', [
            'product_id' => $variation->id,
            'quantity' => 100,
            'status' => 'pending',
        ]);
    }

    public function test_supply_attaches_supplier_and_saves_quote(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $variation = $this->makeVariation('Manual');
        $supplier = $this->makeSupplier();

        $requestId = $this->postJson('/admin/sales/price-inquiries', [
            'product_id' => $variation->id,
            'quantity' => 100,
            'description' => 'نیاز به استعلام',
        ])->assertCreated()->json('data.price_inquiry.id');

        $this->postJson("/admin/supply/price-inquiries/{$requestId}/suppliers", [
            'supplier_id' => $supplier->id,
        ])->assertOk()
            ->assertJsonCount(1, 'data.price_inquiry.quotes')
            ->assertJsonPath('data.price_inquiry.quotes.0.supplier_id', $supplier->id)
            ->assertJsonPath('data.price_inquiry.quotes.0.price', null);

        $this->assertDatabaseHas('price_inquiry_quotes', [
            'price_inquiry_request_id' => $requestId,
            'supplier_id' => $supplier->id,
            'price' => null,
        ]);

        $this->assertDatabaseHas('product_supplier', [
            'product_id' => $variation->id,
            'supplier_id' => $supplier->id,
            'is_primary' => false,
            'inquiries_enabled' => false,
        ]);

        $this->putJson("/admin/supply/price-inquiries/{$requestId}/suppliers/{$supplier->id}", [
            'price' => 90000,
            'lead_time_days' => 7,
            'description' => 'قیمت تامین',
        ])->assertOk()
            ->assertJsonPath('data.quote.price', 90000)
            ->assertJsonPath('data.price_inquiry.status', 'quoted');

        $this->assertDatabaseHas('price_inquiry_quotes', [
            'price_inquiry_request_id' => $requestId,
            'supplier_id' => $supplier->id,
            'price' => 90000,
            'lead_time_days' => 7,
        ]);
        $this->assertDatabaseHas('product_price_history', [
            'product_id' => $variation->id,
            'supplier_id' => $supplier->id,
            'price' => 90000,
            'source' => 'manual',
        ]);

        $this->getJson('/admin/sales/products')
            ->assertOk()
            ->assertJsonPath('data.0.display_price', 90000)
            ->assertJsonPath('data.0.display_price_source', 'manual')
            ->assertJsonPath('data.0.can_request_price', false);
    }

    public function test_sale_can_request_again_after_expiry(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $variation = $this->makeVariation('Expired');
        $supplier = $this->makeSupplier();

        $requestId = $this->postJson('/admin/sales/price-inquiries', [
            'product_id' => $variation->id,
            'quantity' => 100,
            'description' => 'نیاز به استعلام',
        ])->assertCreated()->json('data.price_inquiry.id');

        $this->postJson("/admin/supply/price-inquiries/{$requestId}/suppliers", [
            'supplier_id' => $supplier->id,
        ])->assertOk();

        $this->putJson("/admin/supply/price-inquiries/{$requestId}/suppliers/{$supplier->id}", [
            'price' => 90000,
            'lead_time_days' => 7,
        ])->assertOk();

        PriceInquiryRequest::findOrFail($requestId)->update([
            'expires_at' => now()->subHour(),
        ]);

        $this->getJson('/admin/sales/products')
            ->assertOk()
            ->assertJsonPath('data.0.display_price', 90000)
            ->assertJsonPath('data.0.display_price_expired', true)
            ->assertJsonPath('data.0.can_request_price', true)
            ->assertJsonPath('data.0.has_history', true)
            ->assertJsonPath('data.0.request_label', 'request_again');

        $this->postJson('/admin/sales/price-inquiries', [
            'product_id' => $variation->id,
            'quantity' => 50,
            'description' => 'استعلام مجدد',
        ])->assertCreated();
    }

    public function test_attach_creates_quote_even_when_supplier_already_on_product(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $variation = $this->makeVariation('Existing');
        $supplier = $this->makeSupplier();

        $variation->suppliers()->attach($supplier->id, [
            'is_primary' => true,
            'inquiries_enabled' => true,
        ]);

        $requestId = $this->postJson('/admin/sales/price-inquiries', [
            'product_id' => $variation->id,
            'quantity' => 100,
            'description' => 'نیاز به استعلام',
        ])->assertCreated()->json('data.price_inquiry.id');

        $this->postJson("/admin/supply/price-inquiries/{$requestId}/suppliers", [
            'supplier_id' => $supplier->id,
        ])->assertOk()
            ->assertJsonCount(1, 'data.price_inquiry.quotes')
            ->assertJsonPath('data.price_inquiry.quotes.0.supplier_id', $supplier->id);

        $this->assertDatabaseHas('product_supplier', [
            'product_id' => $variation->id,
            'supplier_id' => $supplier->id,
            'is_primary' => true,
            'inquiries_enabled' => true,
        ]);
    }

    public function test_card_marks_history_when_systematic_quote_exists_without_primary_supplier(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $variation = $this->makeVariation('Quoted');
        $supplier = $this->makeSupplier();

        $variation->suppliers()->attach($supplier->id, [
            'is_primary' => false,
            'inquiries_enabled' => true,
            'last_quoted_price' => 100000,
            'last_quoted_at' => now(),
        ]);

        ProductPriceHistory::create([
            'product_id' => $variation->id,
            'supplier_id' => $supplier->id,
            'price' => 100000,
            'source' => 'systematic',
            'recorded_at' => now(),
        ]);

        $this->getJson('/admin/sales/products')
            ->assertOk()
            ->assertJsonPath('data.0.id', $variation->id)
            ->assertJsonPath('data.0.display_price', null)
            ->assertJsonPath('data.0.has_history', true)
            ->assertJsonPath('data.0.request_label', 'request_again');
    }

    public function test_supply_rejects_non_numeric_request_id(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $supplier = $this->makeSupplier();

        $this->postJson('/admin/supply/price-inquiries/undefined/suppliers', [
            'supplier_id' => $supplier->id,
        ])->assertNotFound();

        $this->putJson("/admin/supply/price-inquiries/undefined/suppliers/{$supplier->id}", [
            'price' => 90000,
            'lead_time_days' => 7,
        ])->assertNotFound();
    }

    public function test_price_history_returns_systematic_and_manual(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $variation = $this->makeVariation('History');
        $supplier = $this->makeSupplier();

        $inquiry = Inquiry::create([
            'product_id' => $variation->id,
            'request_code' => Inquiry::generateRequestCode(),
            'status' => 'supplier_assignment',
        ]);

        $variation->suppliers()->syncWithoutDetaching([
            $supplier->id => ['is_primary' => true, 'inquiries_enabled' => true],
        ]);

        (new SaveSupplierQuoteAction)->execute($inquiry, $supplier, [
            'can_supply' => true,
            'offered_price' => 100000,
            'lead_time_ranges' => [
                ['max_quantity' => 1000, 'normal_days' => 5, 'vip_days' => 2],
            ],
            'price_ttl' => JalaliDate::toJalali(now()->subDay(), 'Y/m/d'),
        ]);

        $requestId = $this->postJson('/admin/sales/price-inquiries', [
            'product_id' => $variation->id,
            'quantity' => 100,
            'description' => 'نیاز به استعلام',
        ])->assertCreated()->json('data.price_inquiry.id');

        $this->putJson("/admin/supply/price-inquiries/{$requestId}/suppliers/{$supplier->id}", [
            'price' => 90000,
            'lead_time_days' => 7,
        ])->assertOk();

        $this->getJson("/admin/sales/products/{$variation->id}/price-history")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.source', 'manual')
            ->assertJsonPath('data.1.source', 'systematic');
    }

    public function test_proceed_creates_inquiry_when_no_valid_price(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $lead = $this->makeLead();
        $variation = $this->makeVariation('NoPrice');

        $item = $lead->items()->create([
            'type' => 'product',
            'product_id' => $variation->id,
            'quantity' => 100,
            'status' => 'draft',
        ]);

        $this->postJson("/admin/leads/{$lead->id}/items/proceed")
            ->assertOk()
            ->assertJsonPath('data.price_inquiries', 1)
            ->assertJsonPath('data.data_entry_requests', 0);

        $this->assertDatabaseHas('price_inquiry_requests', [
            'product_id' => $variation->id,
            'lead_item_id' => $item->id,
            'quantity' => 100,
        ]);
    }

    public function test_proceed_creates_inquiry_when_quantity_exceeds_chosen_supplier_max_cap(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $lead = $this->makeLead();
        $variation = $this->makeVariation('OverCap');
        $supplier = $this->makeSupplier();

        $this->attachSystematicPrice($variation, $supplier, 100000, JalaliDate::toJalali(now()->addDays(5), 'Y/m/d'));
        $variation->suppliers()->updateExistingPivot($supplier->id, ['max_capacity' => 50]);

        $lead->items()->create([
            'type' => 'product',
            'product_id' => $variation->id,
            'quantity' => 100,
            'status' => 'draft',
        ]);

        $this->postJson("/admin/leads/{$lead->id}/items/proceed")
            ->assertOk()
            ->assertJsonPath('data.price_inquiries', 1);

        $this->assertDatabaseHas('price_inquiry_requests', [
            'product_id' => $variation->id,
            'quantity' => 100,
        ]);
    }

    public function test_proceed_skips_inquiry_when_valid_price_within_max_cap(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $lead = $this->makeLead();
        $variation = $this->makeVariation('WithinCap');
        $supplier = $this->makeSupplier();

        $this->attachSystematicPrice($variation, $supplier, 100000, JalaliDate::toJalali(now()->addDays(5), 'Y/m/d'));
        $variation->suppliers()->updateExistingPivot($supplier->id, ['max_capacity' => 500]);

        $lead->items()->create([
            'type' => 'product',
            'product_id' => $variation->id,
            'quantity' => 100,
            'status' => 'draft',
        ]);

        $this->postJson("/admin/leads/{$lead->id}/items/proceed")
            ->assertOk()
            ->assertJsonPath('data.price_inquiries', 0);

        $this->assertDatabaseMissing('price_inquiry_requests', [
            'product_id' => $variation->id,
        ]);
    }

    public function test_proceed_counts_bundle_components_over_the_cap(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $lead = $this->makeLead();
        $bundle = Bundle::create([
            'name' => 'Bundle',
            'slug' => 'bundle-'.Str::random(4),
            'bundle_type' => 'odm',
        ]);

        $overCap = $this->makeVariation('OverCapPart');
        $withinCap = $this->makeVariation('WithinCapPart');
        $supplier = $this->makeSupplier();

        $this->attachSystematicPrice($overCap, $supplier, 100000, JalaliDate::toJalali(now()->addDays(5), 'Y/m/d'));
        $this->attachSystematicPrice($withinCap, $supplier, 100000, JalaliDate::toJalali(now()->addDays(5), 'Y/m/d'));

        $overCap->suppliers()->updateExistingPivot($supplier->id, ['max_capacity' => 50]);
        $withinCap->suppliers()->updateExistingPivot($supplier->id, ['max_capacity' => 500]);

        $item = $lead->items()->create([
            'type' => 'bundle',
            'bundle_id' => $bundle->id,
            'quantity' => 10,
            'status' => 'draft',
        ]);

        $item->components()->create([
            'product_id' => $overCap->id,
            'quantity' => 100,
            'status' => 'pending_price',
        ]);
        $item->components()->create([
            'product_id' => $withinCap->id,
            'quantity' => 100,
            'status' => 'pending_price',
        ]);

        $this->postJson("/admin/leads/{$lead->id}/items/proceed")
            ->assertOk()
            ->assertJsonPath('data.price_inquiries', 1);

        $this->assertDatabaseHas('price_inquiry_requests', ['product_id' => $overCap->id]);
        $this->assertDatabaseMissing('price_inquiry_requests', ['product_id' => $withinCap->id]);
    }

    public function test_sales_bundles_include_picker_fields(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $bundle = Bundle::create([
            'name' => 'Picker Bundle',
            'slug' => 'picker-bundle-'.Str::random(4),
            'bundle_type' => 'odm',
            'minimum_order_quantity' => 10,
            'moq' => ['level_one' => 10, 'level_two' => 20, 'level_three' => 30],
            'is_sellable' => true,
        ]);

        $this->getJson('/admin/sales/bundles')
            ->assertOk()
            ->assertJsonPath('data.0.id', $bundle->id)
            ->assertJsonPath('data.0.bundle_type_label', 'ODM')
            ->assertJsonPath('data.0.minimum_order_quantity', 10)
            ->assertJsonPath('data.0.moq.level_one', 10)
            ->assertJsonPath('data.0.featured_image', '');
    }

    public function test_saving_supply_quote_syncs_linked_lead_item_and_component_status(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $lead = $this->makeLead();
        $variation = $this->makeVariation('QuoteStatus');
        $supplier = $this->makeSupplier();

        $variation->suppliers()->attach($supplier->id, [
            'is_primary' => false,
            'inquiries_enabled' => true,
        ]);

        $bundleItem = $lead->items()->create([
            'type' => 'bundle',
            'quantity' => 5,
            'status' => 'pending_price',
        ]);
        $component = $bundleItem->components()->create([
            'product_id' => $variation->id,
            'quantity' => 10,
            'status' => 'pending_price',
        ]);
        $customItem = $lead->items()->create([
            'type' => 'custom_product',
            'custom_name' => 'Custom',
            'quantity' => 10,
            'status' => 'awaiting_supply_price',
        ]);

        $componentRequest = PriceInquiryRequest::create([
            'product_id' => $variation->id,
            'quantity' => 10,
            'description' => 'Bundle part inquiry',
            'status' => 'pending',
            'expires_at' => now()->addHours(24),
            'lead_item_id' => $bundleItem->id,
            'lead_item_component_id' => $component->id,
        ]);
        $customRequest = PriceInquiryRequest::create([
            'product_id' => $variation->id,
            'quantity' => 10,
            'description' => 'Custom product inquiry',
            'status' => 'pending',
            'expires_at' => now()->addHours(24),
            'lead_item_id' => $customItem->id,
        ]);

        foreach ([$componentRequest, $customRequest] as $inquiry) {
            $this->putJson("/admin/supply/price-inquiries/{$inquiry->id}/suppliers/{$supplier->id}", [
                'price' => 90000,
                'lead_time_days' => 7,
            ])->assertOk();
        }

        $this->assertDatabaseHas('lead_item_components', [
            'id' => $component->id,
            'status' => 'priced',
        ]);
        $this->assertDatabaseHas('lead_items', [
            'id' => $customItem->id,
            'status' => 'pending_price',
        ]);
        $this->assertDatabaseHas('lead_items', [
            'id' => $bundleItem->id,
            'status' => 'pending_price',
        ]);
    }

    public function test_lead_item_resource_includes_product_bundle_and_custom_images(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $lead = $this->makeLead();
        $variation = $this->makeVariation('ImageProduct');
        $bundle = Bundle::create([
            'name' => 'Image Bundle',
            'slug' => 'image-bundle-'.Str::random(4),
            'bundle_type' => 'odm',
        ]);

        $lead->items()->create([
            'type' => 'product',
            'product_id' => $variation->id,
            'quantity' => 10,
            'status' => 'draft',
        ]);
        $lead->items()->create([
            'type' => 'bundle',
            'bundle_id' => $bundle->id,
            'quantity' => 10,
            'status' => 'draft',
        ]);
        $lead->items()->create([
            'type' => 'custom_product',
            'custom_name' => 'Custom',
            'quantity' => 10,
            'status' => 'draft',
        ]);

        $this->getJson("/admin/leads/{$lead->id}/items")
            ->assertOk()
            ->assertJsonPath('data.items.0.product.featured_image', null)
            ->assertJsonPath('data.items.1.bundle.featured_image', '')
            ->assertJsonPath('data.items.2.custom_photo_url', null);
    }
}
