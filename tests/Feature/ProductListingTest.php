<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Color;
use App\Models\Inquiry;
use App\Models\Product;
use App\Models\UnitOfMeasure;
use App\Support\ExchangeRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProductListingTest extends TestCase
{
    use RefreshDatabase;

    protected int $mediaId;

    protected Color $color;

    protected function setUp(): void
    {
        parent::setUp();

        config(['pricing.dollar_to_rial' => 1000000]);

        DB::table('unit_of_measures')->insert([
            'id' => UnitOfMeasure::COUNT_ID,
            'name' => 'Count',
            'symbol' => 'تعداد',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->color = Color::create(['name' => 'Red', 'hex' => '#FF0000', 'is_active' => true]);

        $this->mediaId = DB::table('media')->insertGetId([
            'collection_name' => 'uploads',
            'name' => 'featured.png',
            'file_name' => 'featured.png',
            'mime_type' => 'image/png',
            'disk' => 'public',
            'size' => 1024,
            'manipulations' => json_encode([]),
            'custom_properties' => json_encode([]),
            'generated_conversions' => json_encode([]),
            'responsive_images' => json_encode([]),
        ]);
    }

    protected function makeAdmin(): Admin
    {
        $role = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'admin-api']);

        $admin = Admin::create([
            'first_name' => 'Actor',
            'last_name' => 'Admin',
            'email' => 'actor'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);

        $admin->assignRole($role);

        return $admin;
    }

    protected function makeProduct(array $overrides = []): Product
    {
        return Product::create(array_merge([
            'name' => 'Product '.Str::random(4),
            'slug' => 'product-'.Str::random(6),
            'product_type' => 'general',
        ], $overrides));
    }

    protected function makeInquiry(Product $product, ?float $saleRial): Inquiry
    {
        return Inquiry::create([
            'product_id' => $product->getKey(),
            'request_code' => Inquiry::generateRequestCode(),
            'status' => 'approved',
            'sale_price_rial' => $saleRial,
            'sale_price_dollar' => $saleRial !== null ? ExchangeRate::rialToDollar($saleRial) : null,
        ]);
    }

    public function test_product_create_stores_sepidar_code_and_expiration(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $response = $this->postJson('/admin/products', [
            'name' => 'Expiring Product',
            'product_type' => 'general',
            'product_sepidar_code' => 'PRD-9001',
            'has_expiration' => true,
            'expiration_date' => '1405/12/29',
            'featured_media_id' => $this->mediaId,
            'variations' => [[
                'name' => 'Red',
                'color_id' => $this->color->id,
            ]],
        ])->assertCreated()
            ->assertJsonPath('data.product_sepidar_code', 'PRD-9001')
            ->assertJsonPath('data.has_expiration', true)
            ->assertJsonPath('data.expiration_date', '1405/12/29')
            ->assertJsonPath('data.product_type_label', 'کالای عمومی');

        $id = $response->json('data.id');

        $this->putJson("/admin/products/{$id}", [
            'has_expiration' => false,
        ])->assertOk()
            ->assertJsonPath('data.has_expiration', false)
            ->assertJsonPath('data.expiration_date', null);

        $this->putJson("/admin/products/{$id}", [
            'has_expiration' => true,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('expiration_date');
    }

    public function test_product_update_requires_expiration_date_when_has_expiration(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $product = $this->makeProduct(['has_expiration' => false]);

        $this->putJson("/admin/products/{$product->id}", [
            'has_expiration' => true,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('expiration_date');

        $this->putJson("/admin/products/{$product->id}", [
            'has_expiration' => true,
            'expiration_date' => '1405/12/29',
        ])->assertOk()
            ->assertJsonPath('data.has_expiration', true)
            ->assertJsonPath('data.expiration_date', '1405/12/29');
    }

    public function test_product_resource_exposes_sale_price(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $priced = $this->makeProduct();
        $this->makeInquiry($priced, 500000);

        $this->getJson("/admin/products/{$priced->id}")
            ->assertOk()
            ->assertJsonPath('data.sale_price', 500000)
            ->assertJsonPath('data.has_sale_price', true);

        $unpriced = $this->makeProduct();

        $this->getJson("/admin/products/{$unpriced->id}")
            ->assertOk()
            ->assertJsonPath('data.sale_price', null)
            ->assertJsonPath('data.has_sale_price', false);
    }

    public function test_root_product_sale_price_falls_back_to_variation_inquiry(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $parent = $this->makeProduct(['name' => 'Root With Variation']);
        $variation = Product::create([
            'name' => 'Red',
            'slug' => 'root-red-'.Str::random(4),
            'parent_id' => $parent->id,
        ]);
        $this->makeInquiry($variation, 750000);

        $this->getJson('/admin/products')
            ->assertOk()
            ->assertJsonPath('data.0.id', $parent->id)
            ->assertJsonPath('data.0.sale_price', 750000)
            ->assertJsonPath('data.0.sale_price_min', 750000)
            ->assertJsonPath('data.0.sale_price_max', 750000)
            ->assertJsonPath('data.0.has_sale_price', true);

        $this->getJson('/admin/products?has_sale_price=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $parent->id);

        $this->getJson('/admin/products?sale_price_min=700000&sale_price_max=800000')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $parent->id);
    }

    public function test_root_product_sale_price_range_across_variations(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $parent = $this->makeProduct(['name' => 'Root Range']);
        $v1 = Product::create([
            'name' => 'Red',
            'slug' => 'root-range-red-'.Str::random(4),
            'parent_id' => $parent->id,
        ]);
        $v2 = Product::create([
            'name' => 'Blue',
            'slug' => 'root-range-blue-'.Str::random(4),
            'parent_id' => $parent->id,
        ]);
        $this->makeInquiry($v1, 500000);
        $this->makeInquiry($v2, 900000);

        $this->getJson('/admin/products')
            ->assertOk()
            ->assertJsonPath('data.0.id', $parent->id)
            ->assertJsonPath('data.0.sale_price', 500000)
            ->assertJsonPath('data.0.sale_price_min', 500000)
            ->assertJsonPath('data.0.sale_price_max', 900000);

        $this->getJson('/admin/products?sale_price_min=600000')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson('/admin/products?sale_price_max=800000')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson('/admin/products?sale_price_min=400000&sale_price_max=1000000')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $parent->id);
    }

    public function test_product_resource_exposes_creator_and_super_admin_can_change_owner(): void
    {
        $superAdmin = $this->makeAdmin();
        $this->actingAs($superAdmin, 'admin-api');

        $product = $this->makeProduct(['created_by' => $superAdmin->id]);

        $this->getJson("/admin/products/{$product->id}")
            ->assertOk()
            ->assertJsonPath('data.created_by', $superAdmin->id)
            ->assertJsonPath('data.creator.id', $superAdmin->id);

        $newOwner = $this->makeAdmin();

        $this->putJson("/admin/products/{$product->id}/owner", [
            'created_by' => $newOwner->id,
        ])->assertOk()
            ->assertJsonPath('data.created_by', $newOwner->id)
            ->assertJsonPath('data.creator.id', $newOwner->id);

        $this->assertSame($newOwner->id, $product->fresh()->created_by);
    }

    public function test_non_super_admin_cannot_change_product_owner(): void
    {
        $owner = $this->makeAdmin();
        $product = $this->makeProduct(['created_by' => $owner->id]);

        $manager = Admin::create([
            'first_name' => 'Product',
            'last_name' => 'Manager',
            'email' => 'manager'.Str::random(4).'@example.com',
            'password' => bcrypt('password'),
        ]);
        $manager->givePermissionTo(Permission::firstOrCreate([
            'name' => 'products.manage',
            'guard_name' => 'admin-api',
        ]));

        $this->actingAs($manager, 'admin-api');

        $this->putJson("/admin/products/{$product->id}/owner", [
            'created_by' => $manager->id,
        ])->assertForbidden();

        $this->assertSame($owner->id, $product->fresh()->created_by);
    }

    public function test_product_listing_filters_and_search(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        $brandA = Brand::create(['name' => 'Brand Alpha', 'slug' => 'brand-alpha']);
        $brandB = Brand::create(['name' => 'Brand Beta', 'slug' => 'brand-beta']);
        $categoryA = Category::create(['name' => 'Category Alpha', 'slug' => 'category-alpha']);
        $categoryB = Category::create(['name' => 'Category Beta', 'slug' => 'category-beta']);

        $p1 = $this->makeProduct([
            'name' => 'Alpha Mug',
            'sku' => 'SKU-1',
            'product_type' => 'general',
            'brand_id' => $brandA->id,
            'category_id' => $categoryA->id,
            'product_sepidar_code' => 'PRD-1001',
        ]);
        $this->makeInquiry($p1, 100000);

        $p2 = $this->makeProduct([
            'name' => 'Beta Box',
            'sku' => 'SKU-2',
            'product_type' => 'printed',
            'brand_id' => $brandB->id,
            'category_id' => $categoryB->id,
            'product_sepidar_code' => 'PRD-2002',
        ]);

        $this->getJson("/admin/products?id={$p1->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $p1->id);

        $this->getJson('/admin/products?product_sepidar_code=PRD-1001')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $p1->id);

        $this->getJson('/admin/products?product_type=printed')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $p2->id);

        $this->getJson("/admin/products?brand_id={$brandA->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $p1->id);

        $this->getJson("/admin/products?category_id={$categoryB->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $p2->id);

        $this->getJson('/admin/products?has_sale_price=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $p1->id);

        $this->getJson('/admin/products?has_sale_price=0')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $p2->id);

        $this->getJson('/admin/products?sale_price_min=50000&sale_price_max=150000')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $p1->id);

        $this->getJson('/admin/products?search=Alpha')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $p1->id);

        $this->getJson('/admin/products?search=SKU-2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $p2->id);

        $this->getJson('/admin/products?search=PRD-1001')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $p1->id);

        $this->getJson('/admin/products?search=چاپی')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $p2->id);

        $this->getJson('/admin/products?search=غیرچاپی')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $p1->id);

        $this->getJson('/admin/products?search=کالای عمومی')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $p1->id);

        $this->getJson('/admin/products?search=Brand Beta')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $p2->id);

        $this->getJson('/admin/products?search=Category Alpha')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $p1->id);

        $this->getJson('/admin/products?search=100000')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $p1->id);
    }
}
