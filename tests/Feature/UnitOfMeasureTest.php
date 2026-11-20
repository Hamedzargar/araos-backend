<?php

namespace Tests\Feature;

use App\Actions\Product\CreateProductAction;
use App\Actions\Product\UpdateProductAction;
use App\Http\Resources\ProductOptionResource;
use App\Models\Admin;
use App\Models\UnitOfMeasure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UnitOfMeasureTest extends TestCase
{
    use RefreshDatabase;

    protected function makeAdmin(): Admin
    {
        $role = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'admin-api']);

        $admin = Admin::create([
            'first_name' => 'Actor',
            'last_name' => 'Admin',
            'email' => 'actor@example.com',
            'password' => bcrypt('password'),
        ]);

        $admin->assignRole($role);

        return $admin;
    }

    public function test_destroy_deletes_unit_of_measure(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin-api');

        UnitOfMeasure::updateOrCreate(
            ['id' => UnitOfMeasure::COUNT_ID],
            ['name' => 'تعداد', 'symbol' => 'عدد'],
        );

        $uom = UnitOfMeasure::create(['name' => 'موقت', 'symbol' => 'موقت']);

        $this->deleteJson("/admin/unit-of-measures/{$uom->id}")->assertNoContent();

        $this->assertDatabaseMissing('unit_of_measures', ['id' => $uom->id]);
    }

    public function test_variation_inherits_parent_unit_of_measure_on_create_and_update(): void
    {
        UnitOfMeasure::updateOrCreate(
            ['id' => UnitOfMeasure::COUNT_ID],
            ['name' => 'Count', 'symbol' => 'pc'],
        );

        $kg = UnitOfMeasure::create(['name' => 'Kilogram', 'symbol' => 'kg']);
        $box = UnitOfMeasure::create(['name' => 'Box', 'symbol' => 'box']);

        $product = (new CreateProductAction)->execute([
            'name' => 'Parent Product',
            'unit_of_measure_id' => $kg->id,
            'variations' => [[
                'name' => 'Variation',
                'is_active' => true,
            ]],
        ]);

        $variation = $product->variations()->firstOrFail();

        $this->assertSame($kg->id, $variation->unit_of_measure_id);

        (new UpdateProductAction)->execute($product, [
            'unit_of_measure_id' => $box->id,
        ]);

        $this->assertSame($box->id, $variation->fresh()->unit_of_measure_id);

        // Legacy variation rows with no UoM fall back to the parent's UoM.
        $variation->update(['unit_of_measure_id' => null]);
        $variation->load(['parent.unitOfMeasure', 'unitOfMeasure']);

        $option = (new ProductOptionResource($variation))->resolve();

        $this->assertSame($box->id, $option['unit_of_measure']['id']);
    }
}
