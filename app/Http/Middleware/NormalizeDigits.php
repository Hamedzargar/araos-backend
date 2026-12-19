<?php

namespace App\Http\Middleware;

use App\Support\DigitNormalizer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Normalizes Persian/Arabic/fullwidth digits to ASCII before validation and
 * storage. Numeric and numeric-string inputs are covered; free-text, enum,
 * secret and email fields are left untouched.
 */
class NormalizeDigits
{
    /**
     * Free-text / enum / secret keys whose values must not be normalized.
     */
    private const EXCEPT = [
        'password', 'password_confirmation', 'current_password', 'token', 'secret', 'api_key',
        'name', 'title', 'label', 'description', 'short_description', 'long_description',
        'site_description', 'sale_description', 'brief_description', 'notes', 'note', 'body',
        'message', 'reason', 'rejection_notes', 'rejection_reason_title', 'not_suppliable_reason',
        'substitution_reason', 'completion_notes', 'delivery_description', 'check_description',
        'request_title', 'other_channel_name', 'referrer_name', 'contact_name', 'legal_name',
        'supplier_name', 'trade_name', 'organization_name', 'full_name', 'first_name', 'last_name',
        'bank_name', 'account_holder', 'check_beneficiary', 'deliverer_name', 'receiver_name',
        'customer_name', 'financial_manager_name', 'head_office_address', 'warehouse_address',
        'address_detail', 'address_name', 'customer_site_address', 'storage_info', 'material',
        'website', 'email', 'slug', 'url', 'path', 'file_name', 'mime_type', 'color', 'hex', 'icon',
        'status', 'method', 'role', 'type', 'key', 'stage', 'pool', 'source', 'delay_cause',
        'design_control_status', 'item_type', 'check_mode', 'change_type', 'delivery_method',
        'delivery_mode', 'delivery_timing', 'sale_method', 'payment_mode', 'settlement_method',
        'invoice_type', 'payment_execution', 'nature', 'industry', 'other_industry',
        'organization_type', 'organization_size', 'purchase_intent', 'order_size', 'lead_type',
        'interaction_type', 'connection_type', 'phone_type', 'organizational_unit',
        'organizational_position', 'size_type', 'product_type', 'context', 'side', 'format',
        'currency', 'locale', 'timezone', 'direction',
    ];

    /**
     * Free-text suffixes whose values must not be normalized.
     */
    private const EXCEPT_SUFFIXES = [
        '_email', '_url', '_name', '_address', '_description', '_notes', '_title', '_label',
        '_reason', '_message', '_body', '_slug', '_path', '_file_name', '_mime_type',
        '_color', '_hex', '_icon',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $source = $request->isJson()
            ? $request->json()->all()
            : (in_array($request->getRealMethod(), ['GET', 'HEAD'], true)
                ? $request->query->all()
                : $request->request->all());

        $request->replace($this->normalize($source));

        return $next($request);
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    private function normalize(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->normalize($value);

                continue;
            }

            if (! is_string($value) || $this->isExcluded((string) $key)) {
                continue;
            }

            $data[$key] = DigitNormalizer::normalize($value);
        }

        return $data;
    }

    private function isExcluded(string $key): bool
    {
        if (in_array($key, self::EXCEPT, true)) {
            return true;
        }

        foreach (self::EXCEPT_SUFFIXES as $suffix) {
            if (str_ends_with($key, $suffix)) {
                return true;
            }
        }

        return false;
    }
}
