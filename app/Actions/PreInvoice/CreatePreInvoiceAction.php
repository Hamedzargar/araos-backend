<?php

namespace App\Actions\PreInvoice;

use App\Actions\Coupon\ResolveCouponCodesAction;
use App\Enums\CouponStatus;
use App\Enums\DeliveryTiming;
use App\Enums\DesignControlStatus;
use App\Enums\InvoiceStatus;
use App\Enums\LeadStage;
use App\Enums\PaymentMethod;
use App\Enums\PaymentRole;
use App\Enums\PaymentSource;
use App\Enums\PaymentStatus;
use App\Models\Admin;
use App\Models\Bundle;
use App\Models\BundleBranding;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Product;
use App\Support\BundleSelectionResolver;
use App\Support\JalaliDate;
use App\Support\LeadTimeCalculator;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use App\Support\PreInvoicePricingCalculator;
use App\Support\PreInvoiceTotalsCalculator;
use App\Support\SaleMethods;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreatePreInvoiceAction
{
    /**
     * Build a pre-invoice from the checkout payload.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function execute(array $data, ?int $createdBy = null): Invoice
    {
        $lead = $this->resolveLead($data['pre_invoice_code']);

        $saleMethod = (string) $data['sale_method'];

        if (! SaleMethods::exists($saleMethod)) {
            throw ValidationException::withMessages([
                'sale_method' => 'روش فروش انتخاب‌شده معتبر نیست.',
            ]);
        }

        $resolvedCoupons = (new ResolveCouponCodesAction)->execute($data['coupon_codes'] ?? []);

        return DB::transaction(function () use ($data, $lead, $createdBy, $saleMethod, $resolvedCoupons) {
            $this->persistShopData($lead, $data);

            $items = $this->buildItems($data['items']);

            $totals = (new PreInvoiceTotalsCalculator)->calculate($items, $saleMethod, $resolvedCoupons['discount_amount']);
            $itemsSubtotal = $totals['items_subtotal'];
            $vipAmount = $totals['vip_amount'];
            $saleMethodAmount = $totals['sale_method_amount'];
            $taxAmount = $totals['tax_amount'];
            $discountAmount = $totals['discount_amount'];
            $total = $totals['total'];

            $invoice = Invoice::create([
                'lead_id' => $lead->id,
                'pre_invoice_code' => $lead->lead_code,
                'customer_id' => $lead->customer_id,
                'customer_user_id' => $lead->customer_user_id,
                'status' => InvoiceStatus::PreInvoice->value,
                'delivery_method' => $data['delivery_method'],
                'delivery_address_id' => $data['delivery_address_id'] ?? null,
                'delivery_mode' => $data['delivery_mode'],
                'sale_method' => $saleMethod,
                'payment_mode' => 'full',
                'items_subtotal' => $itemsSubtotal,
                'vip_amount' => $vipAmount,
                'sale_method_amount' => $saleMethodAmount,
                'tax_amount' => $taxAmount,
                'discount_amount' => $discountAmount,
                'total' => $total,
                'advance_amount' => 0,
                'remaining_amount' => 0,
                'notes' => $data['notes'] ?? null,
                'created_by' => $createdBy,
                'issued_at' => now(),
                'valid_until' => now()->addHours((int) config('pricing.pre_invoice_validity_hours', 72)),
            ]);

            foreach ($items as $item) {
                $created = $invoice->items()->create([
                    'bundle_id' => $item['bundle_id'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                    'line_total' => $item['line_total'],
                    'delivery_timing' => $item['delivery_timing'],
                    'delivery_date' => $item['delivery_date'],
                ]);

                foreach ($item['components'] as $component) {
                    $created->components()->create($component);
                }
            }

            foreach ($resolvedCoupons['coupons'] as $coupon) {
                $coupon->update([
                    'status' => CouponStatus::Used->value,
                    'invoice_id' => $invoice->id,
                    'customer_id' => $invoice->customer_id,
                    'used_at' => now(),
                ]);

                (new RecordInvoicePaymentAction)->execute(
                    $invoice,
                    PaymentRole::Settlement,
                    PaymentMethod::Coupon,
                    (float) $coupon->amount,
                    [
                        'source' => PaymentSource::Coupon->value,
                        'notes' => "کد تخفیف: {$coupon->code}",
                    ],
                    $createdBy,
                    PaymentStatus::Paid,
                    now(),
                );
            }

            $walletAmount = round((float) ($data['wallet_amount'] ?? 0), 2);

            if ($walletAmount > 0) {
                (new AddInvoicePaymentAction)->execute(
                    $invoice,
                    ['amount' => $walletAmount, 'method' => 'wallet'],
                    $createdBy,
                );
            }

            $lead->update([
                'pre_invoice_created_at' => now(),
            ]);

            // sady: مرحلهٔ لید بر اساس مبلغ پرداختی تعیین می‌شود (پیش‌فرض Funnel 4)
            (new SyncLeadStageWithPaymentAction)->execute($invoice->fresh());

            $actor = $createdBy ? Admin::find($createdBy) : Notifier::actor();
            $recipients = Notifier::withPermission('sales.pre-invoices.manage', 'sales.pre-invoices.view');

            if ($invoice->created_by) {
                $recipients->push(Admin::find($invoice->created_by));
            }

            Notifier::toAdmins(
                $recipients,
                NotificationCatalog::preInvoiceCreated($invoice, $actor),
                $actor,
            );

            return $invoice->load([
                'lead', 'customer', 'customerUser.user', 'deliveryAddress',
                'creator', 'items.bundle', 'items.components.product', 'payments.receipt', 'sla', 'coupons',
            ]);
        });
    }

    /**
     * Resolve the lead from its one-time pre-invoice code.
     */
    protected function resolveLead(string $code): Lead
    {
        $lead = Lead::where('lead_code', $code)->first();

        if (! $lead) {
            throw ValidationException::withMessages([
                'pre_invoice_code' => 'کد پیش‌فاکتور معتبر نیست.',
            ]);
        }

        if (Invoice::where('lead_id', $lead->id)->blocksLeadCodeReuse()->exists()) {
            throw ValidationException::withMessages([
                'pre_invoice_code' => 'برای این لید قبلاً پیش‌فاکتور ثبت شده است.',
            ]);
        }

        if ($lead->hasUnresolvedDiscrepancy()) {
            throw ValidationException::withMessages([
                'pre_invoice_code' => 'این لید مغایرت اطلاعات دارد؛ ابتدا باید توسط تیم لید مارکتینگ بررسی و تعیین تکلیف شود.',
            ]);
        }

        if ($lead->stage !== LeadStage::Funnel3) {
            throw ValidationException::withMessages([
                'pre_invoice_code' => 'این لید در مرحلهٔ صدور پیش‌فاکتور نیست.',
            ]);
        }

        if ($lead->customer_id === null) {
            throw ValidationException::withMessages([
                'pre_invoice_code' => 'این لید به مشتری متصل نیست.',
            ]);
        }

        return $lead;
    }

    /**
     * Persist the Funnel 3 shop data captured at checkout.
     *
     * @param  array<string, mixed>  $data
     */
    protected function persistShopData(Lead $lead, array $data): void
    {
        $customer = $lead->customer;

        if (! $customer) {
            return;
        }

        $attributes = [];

        foreach (['legal_name', 'national_id', 'economic_code'] as $field) {
            if (array_key_exists($field, $data) && filled($data[$field])) {
                $attributes[$field] = $data[$field];
            }
        }

        if ($attributes !== []) {
            $customer->update($attributes);
        }

        if (array_key_exists('postal_code', $data) && filled($data['postal_code'])) {
            $address = $customer->addresses()->where('is_default', true)->first();

            if ($address) {
                $address->update(['postal_code' => $data['postal_code']]);
            } else {
                $customer->addresses()->create([
                    'postal_code' => $data['postal_code'],
                    'is_default' => true,
                ]);
            }
        }
    }

    /**
     * Validate the cart selections and compute the priced line items.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    protected function buildItems(array $rows): array
    {
        $pricing = new PreInvoicePricingCalculator;
        $leadTime = new LeadTimeCalculator;
        $items = [];

        foreach ($rows as $row) {
            $bundle = Bundle::find($row['bundle_id']);

            if (! $bundle) {
                throw ValidationException::withMessages([
                    'items' => 'محصول انتخاب‌شده یافت نشد.',
                ]);
            }

            if ($bundle->is_archived) {
                throw ValidationException::withMessages([
                    'items' => "محصول «{$bundle->name}» بایگانی شده است.",
                ]);
            }

            $resolver = BundleSelectionResolver::fromArray($row['selections'] ?? []);
            $timing = DeliveryTiming::from($row['delivery_timing']);
            $quantity = (float) $row['quantity'];

            $calculated = $pricing->calculate($bundle, $resolver);

            if (! empty($calculated['missing_product_ids'])) {
                throw ValidationException::withMessages([
                    'items' => "قیمت فروش برای برخی کالاهای محصول «{$bundle->name}» ثبت نشده است.",
                ]);
            }

            $requiredMoq = $calculated['required_moq'];

            if ($requiredMoq !== null && $quantity < $requiredMoq) {
                throw ValidationException::withMessages([
                    'items' => "حداقل سفارش محصول «{$bundle->name}» برابر {$requiredMoq} است.",
                ]);
            }

            $deliveryDate = JalaliDate::parseDateInput($row['delivery_date'] ?? null);
            $earliest = $leadTime->earliestDate($bundle, $quantity, $timing, $resolver);

            if ($deliveryDate && $earliest && $deliveryDate->lt($earliest)) {
                throw ValidationException::withMessages([
                    'items' => "تاریخ تحویل محصول «{$bundle->name}» نمی‌تواند قبل از ".JalaliDate::toJalaliDate($earliest).' باشد.',
                ]);
            }

            $unitPrice = $calculated['unit_price'];

            $items[] = [
                'bundle_id' => $bundle->id,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'line_total' => round($unitPrice * $quantity, 2),
                'delivery_timing' => $timing->value,
                'delivery_date' => $deliveryDate,
                'components' => $this->buildComponents($bundle, $row['selections'] ?? [], $quantity),
            ];
        }

        return $items;
    }

    /**
     * Materialize the bundle's effective components (one row per product) from
     * the cart selections. The main product is recorded when no alternative is
     * chosen, so the component list is always dense.
     *
     * @param  array<string, mixed>  $selections
     * @return array<int, array<string, mixed>>
     */
    protected function buildComponents(Bundle $bundle, array $selections, float $invoiceQuantity): array
    {
        $alternatives = [];
        foreach ($selections['alternatives'] ?? [] as $row) {
            $alternatives[(int) $row['bundle_bom_item_id']] = (int) $row['product_id'];
        }

        $customDesign = [];
        foreach ($selections['custom_design'] ?? [] as $row) {
            $customDesign[(int) $row['bundle_bom_item_id']] = (bool) $row['needed'];
        }

        $branding = [];
        foreach ($selections['branding'] ?? [] as $row) {
            $branding[(int) $row['bundle_branding_id']] = (bool) $row['needed'];
        }

        $components = [];

        foreach ($bundle->bomItems()->with('product')->get() as $item) {
            $product = $item->product;

            if (! $product) {
                continue;
            }

            $effective = $product;
            $controlStatus = DesignControlStatus::Unchanged->value;
            $substitutedProductId = null;

            if ($item->change_type === 'alternative') {
                $selectedId = $alternatives[$item->id] ?? null;

                if ($selectedId && $selectedId !== $product->id) {
                    $alternative = collect($item->alternatives ?? [])->firstWhere('product_id', $selectedId);
                    $alternativeProduct = $alternative ? Product::find($selectedId) : null;

                    if ($alternativeProduct) {
                        $effective = $alternativeProduct;
                        $controlStatus = DesignControlStatus::Substituted->value;
                        $substitutedProductId = $alternativeProduct->id;
                    }
                }
            }

            $isCustomPrint = $item->change_type === 'custom_design' && ($customDesign[$item->id] ?? false);
            $key = $effective->id;
            $existing = $components[$key] ?? [];

            $components[$key] = [
                'bundle_bom_item_id' => $item->id,
                'product_id' => $effective->id,
                'quantity' => (float) $item->quantity * $invoiceQuantity,
                'is_bom' => true,
                'check_mode' => $item->check_mode,
                'is_custom_print' => $isCustomPrint || ($existing['is_custom_print'] ?? false),
                'is_cloud' => $effective->hasFiles() || ($existing['is_cloud'] ?? false),
                'design_control_status' => $controlStatus,
                'substituted_product_id' => $substitutedProductId,
                'box_dimensions' => $isCustomPrint ? $this->boxDimensions($effective) : ($existing['box_dimensions'] ?? null),
                'box_material' => $isCustomPrint ? $effective->resolveMaterial() : ($existing['box_material'] ?? null),
                'item_type' => $isCustomPrint ? $effective->product_type?->value : ($existing['item_type'] ?? null),
                'snapshots' => array_merge($existing['snapshots'] ?? [], [
                    'files' => $this->productFileSnapshot($effective),
                    'custom_print' => $isCustomPrint
                        ? $this->customPrintSnapshot($effective)
                        : ($existing['snapshots']['custom_print'] ?? null),
                ]),
            ];
        }

        foreach ($bundle->brandings()->with('product', 'mockup')->get() as $brandingRow) {
            if (! $brandingRow->product || ! ($branding[$brandingRow->id] ?? false)) {
                continue;
            }

            $product = $brandingRow->product;
            $key = $product->id;
            $existing = $components[$key] ?? [];

            $components[$key] = array_merge($existing, [
                'bundle_branding_id' => $brandingRow->id,
                'product_id' => $product->id,
                'quantity' => $existing['quantity'] ?? $invoiceQuantity,
                'is_branding' => true,
                'width' => $brandingRow->width,
                'height' => $brandingRow->height,
                'snapshots' => array_merge($existing['snapshots'] ?? [], [
                    'branding' => $this->brandingSnapshot($brandingRow),
                ]),
            ]);
        }

        return array_values(array_map(function (array $component) {
            return array_merge($component, [
                'supplier_approved' => false,
            ]);
        }, $components));
    }

    /**
     * Frozen snapshot of the product's files (die-cut, templates, ...).
     *
     * @return array<int, array<string, mixed>>
     */
    protected function productFileSnapshot(Product $product): array
    {
        return $product->resolvedProductFiles()->map(fn ($media) => [
            'id' => $media->getKey(),
            'file_name' => $media->file_name,
            'url' => $media->getUrl(),
            'title' => $media->getCustomProperty('title'),
            'reupload_on_replacement' => (bool) $media->getCustomProperty('reupload_on_replacement', false),
        ])->values()->all();
    }

    /**
     * Frozen custom-print specs for the custom_print checklist part.
     *
     * @return array<string, mixed>
     */
    protected function customPrintSnapshot(Product $product): array
    {
        return [
            'box_dimensions' => $this->boxDimensions($product),
            'box_material' => $product->resolveMaterial(),
            'item_type' => $product->product_type?->value,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function brandingSnapshot(BundleBranding $branding): array
    {
        return [
            'mockup_url' => $branding->mockup?->getUrl(),
            'width' => $branding->width !== null ? (float) $branding->width : null,
            'height' => $branding->height !== null ? (float) $branding->height : null,
            'description' => $branding->description,
        ];
    }

    protected function boxDimensions(Product $product): ?string
    {
        $dimensions = collect([
            $product->resolveBoxLength(),
            $product->resolveBoxWidth(),
            $product->resolveBoxHeight(),
        ])->filter(fn ($value) => $value !== null);

        return $dimensions->isEmpty() ? null : $dimensions->implode('x');
    }
}
