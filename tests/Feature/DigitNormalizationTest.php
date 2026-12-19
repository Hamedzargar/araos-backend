<?php

namespace Tests\Feature;

use App\Http\Middleware\NormalizeDigits;
use App\Support\DigitNormalizer;
use Illuminate\Http\Request;
use Tests\TestCase;

class DigitNormalizationTest extends TestCase
{
    public function test_normalizer_converts_persian_arabic_and_fullwidth_digits(): void
    {
        $this->assertSame('0123456789', DigitNormalizer::normalize('۰۱۲۳۴۵۶۷۸۹'));
        $this->assertSame('0123456789', DigitNormalizer::normalize('٠١٢٣٤٥٦٧٨٩'));
        $this->assertSame('0123456789', DigitNormalizer::normalize('０１２３４５６７８９'));
        $this->assertSame('phone 09120000000', DigitNormalizer::normalize('phone ۰۹۱۲۰۰۰۰۰۰۰'));
    }

    public function test_middleware_normalizes_nested_input_and_skips_secrets(): void
    {
        $request = Request::create('/test', 'POST', [
            'phone' => '۰۹۱۲۰۰۰۰۰۰۰',
            'items' => [
                ['quantity' => '۱۲', 'note' => 'سایز ۲'],
            ],
            'password' => '۱۲۳۴',
            'email' => 'user۱۲@example.com',
        ]);

        (new NormalizeDigits)->handle($request, fn () => response('ok'));

        $this->assertSame('09120000000', $request->input('phone'));
        $this->assertSame('12', $request->input('items.0.quantity'));
        $this->assertSame('سایز ۲', $request->input('items.0.note'));
        $this->assertSame('۱۲۳۴', $request->input('password'));
        $this->assertSame('user۱۲@example.com', $request->input('email'));
    }
}
