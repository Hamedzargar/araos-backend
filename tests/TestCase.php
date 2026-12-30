<?php

namespace Tests;

use App\Support\LeadOptions;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        // sady: PHPUnit فقط $_ENV/putenv را ست می‌کند و $_SERVER با env کانتینر باقی می‌ماند؛
        // Laravel مقدار $_SERVER را مقدم می‌داند، پس قبل از boot همگام‌سازی می‌کنیم
        // تا متغیرهای phpunit.xml (مثل DB_DATABASE=araos_api_test) واقعاً اعمال شوند.
        foreach ($_ENV as $key => $value) {
            if (is_string($key) && is_scalar($value)) {
                $_SERVER[$key] = (string) $value;
                putenv("{$key}={$value}");
            }
        }

        // sady: گارد ایمنی؛ تست‌ها فقط روی دیتابیس *_test اجرا شوند تا دیتابیس اصلی پاک نشود
        $database = $_SERVER['DB_DATABASE'] ?? null;

        if (! is_string($database) || ! str_ends_with($database, '_test')) {
            throw new RuntimeException(
                'Tests must run against a *_test database (got: '.($database ?: 'none').').'
            );
        }

        parent::setUp();

        LeadOptions::flush();
    }
}
