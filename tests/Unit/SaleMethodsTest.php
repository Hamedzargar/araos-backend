<?php

namespace Tests\Unit;

use App\Support\SaleMethods;
use Tests\TestCase;

class SaleMethodsTest extends TestCase
{
    public function test_reads_list_shape_with_custom_labels(): void
    {
        config(['pricing.sale_method_rates' => [
            ['key' => 'online', 'label' => 'اینترنتی', 'rate' => 0.04],
            ['key' => 'partner', 'label' => 'همکار', 'rate' => 0.12],
        ]]);

        $this->assertSame([
            ['key' => 'online', 'label' => 'اینترنتی', 'rate' => 0.04],
            ['key' => 'partner', 'label' => 'همکار', 'rate' => 0.12],
        ], SaleMethods::all());
        $this->assertSame('همکار', SaleMethods::label('partner'));
        $this->assertSame(0.12, SaleMethods::rate('partner'));
        $this->assertTrue(SaleMethods::exists('partner'));
        $this->assertSame(['online', 'partner'], SaleMethods::keys());
    }

    public function test_normalizes_legacy_map_shape(): void
    {
        config(['pricing.sale_method_rates' => ['online' => 0.04, 'broker' => 0.08]]);

        $this->assertSame([
            ['key' => 'online', 'label' => 'اینترنتی', 'rate' => 0.04],
            ['key' => 'broker', 'label' => 'واسطه', 'rate' => 0.08],
        ], SaleMethods::all());
    }

    public function test_unknown_key_falls_back_to_key_and_zero_rate(): void
    {
        config(['pricing.sale_method_rates' => [
            ['key' => 'online', 'label' => 'اینترنتی', 'rate' => 0.04],
        ]]);

        $this->assertSame('removed', SaleMethods::label('removed'));
        $this->assertSame(0.0, SaleMethods::rate('removed'));
        $this->assertFalse(SaleMethods::exists('removed'));
    }
}
