<?php

namespace App\Actions\PreInvoice;

use App\Enums\DeliveryTiming;
use App\Enums\DesignControlStatus;
use App\Enums\InvoiceStatus;
use App\Enums\LeadStage;
use App\Enums\PaymentMethod;
use App\Enums\PaymentMode;
use App\Enums\PaymentRole;
use App\Enums\SaleMethod;
use App\Models\Bundle;
use App\Models\BundleBranding;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Product;
use App\Support\BundleSelectionResolver;
use App\Support\JalaliDate;
use App\Support\LeadTimeCalculator;
use App\Support\PreInvoicePricingCalculator;
use App\Support\PreInvoiceTotalsCalculator;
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

        $saleMethod = SaleMethod::from($data['sale_method']);
        $paymentMode = PaymentMode::from($data['payment_mode']);

        return DB::transaction(function () use ($data, $lead, $createdBy, $saleMethod, $paymentMode) {
            $items = $this->buildItems($data['items']);

            $totals = (new PreInvoiceTotalsCalculator)->calculate($items, $saleMethod, $paymentMode);
            $itemsSubtotal = $totals['items_subtotal'];
            $vipAmount = $totals['vip_amount'];
            $saleMethodAmount = $totals['sale_method_amount'];
            $taxAmount = $totals['tax_amount'];
            $total = $totals['total'];
            [$advanceAmount, $remainingAmount] = $this->resolveAdvance($paymentMode, $data['payments'], $total);

            $invoice = Invoice::create([
                'lead_id' => $lead->id,
                'pre_invoice_code' => $lead->pre_invoice_code,
                'customer_id' => $lead->customer_id,
                'customer_user_id' => $lead->customer_user_id,
                'status' => InvoiceStatus::PreInvoice->value,
                'delivery_method' => $data['delivery_method'],
                'delivery_address_id' => $data['delivery_address_id'] ?? null,
                'delivery_mode' => $data['delivery_mode'],
                'sale_method' => $saleMethod->value,
                'payment_mode' => $paymentMode->value,
                'items_subtotal' => $itemsSubtotal,
                'vip_amount' => $vipAmount,
                'sale_method_amount' => $saleMethodAmount,
                'tax_amount' => $taxAmount,
                'total' => $total,
                'advance_amount' => $advanceAmount,
                'remaining_amount' => $remainingAmount,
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

            $this->createPayments($invoice, $data['payments'], $paymentMode, $total, $advanceAmount, $createdBy);

            $lead->update(['pre_invoice_created_at' => now()]);

            return $invoice->load([
                'lead', 'customer', 'customerUser.user', 'deliveryAddress',
                'creator', 'items.bundle', 'items.components.product', 'payments.receipt', 'sla',
            ]);
        });
    }

    /**
     * Resolve the lead from its one-time pre-invoice code.
     */
    protected function resolveLead(string $code): Lead
    {
        $lead = Lead::where('pre_invoice_code', $code)->first();

        if (! $lead) {
            throw ValidationException::withMessages([
                'pre_invoice_code' => 'کد پیش‌فاکتور معتبر نیست.',
            ]);
        }

        if ($lead->stage !== LeadStage::PreInvoice) {
            throw ValidationException::withMessages([
                'pre_invoice_code' => 'این لید هنوز به مرحله پیش‌فاکتور نرسیده است.',
            ]);
        }

        if (Invoice::where('lead_id', $lead->id)->exists()) {
            throw ValidationException::withMessages([
                'pre_invoice_code' => 'برای این لید قبلاً پیش‌فاکتور ثبت شده است.',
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
                    'items' => 'باندل انتخاب‌شده یافت نشد.',
                ]);
            }

            $resolver = BundleSelectionResolver::fromArray($row['selections'] ?? []);
            $timing = DeliveryTiming::from($row['delivery_timing']);
            $quantity = (float) $row['quantity'];

            $calculated = $pricing->calculate($bundle, $resolver);

            if (! empty($calculated['missing_product_ids'])) {
                throw ValidationException::withMessages([
                    'items' => "قیمت فروش برای برخی محصولات باندل «{$bundle->name}» ثبت نشده است.",
                ]);
            }

            $requiredMoq = $calculated['required_moq'];

            if ($requiredMoq !== null && $quantity < $requiredMoq) {
                throw ValidationException::withMessages([
                    'items' => "حداقل سفارش باندل «{$bundle->name}» برابر {$requiredMoq} است.",
                ]);
            }

            $deliveryDate = JalaliDate::parseDateInput($row['delivery_date'] ?? null);
            $earliest = $leadTime->earliestDate($bundle, $quantity, $timing, $resolver);

            if ($deliveryDate && $earliest && $deliveryDate->lt($earliest)) {
                throw ValidationException::withMessages([
                    'items' => "تاریخ تحویل باندل «{$bundle->name}» نمی‌تواند قبل از ".JalaliDate::toJalaliDate($earliest).' باشد.',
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
                'is_cloud' => $effective->hasProductFiles() || ($existing['is_cloud'] ?? false),
                'design_control_status' => $controlStatus,
                'substituted_product_id' => $substitutedProductId,
                'box_dimensions' => $isCustomPrint ? $this->boxDimensions($effective) : ($existing['box_dimensions'] ?? null),
                'box_material' => $isCustomPrint ? $effective->material : ($existing['box_material'] ?? null),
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
            $isBranding = $component['is_branding'] ?? false;
            $isCustomPrint = $component['is_custom_print'] ?? false;
            $isCloud = $component['is_cloud'] ?? false;
            // Using an alternative requires a new file: design checks it first.
            $substituted = ($component['design_control_status'] ?? null) === DesignControlStatus::Substituted->value;

            return array_merge($component, [
                'design_sync_needed' => $isBranding || $isCustomPrint || $isCloud || $substituted,
                'design_review_needed' => $isBranding || $isCustomPrint || $substituted,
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
        return $product->productFiles()->map(fn ($media) => [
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
            'box_material' => $product->material,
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
        $dimensions = collect([$product->box_length, $product->box_width, $product->box_height])
            ->filter(fn ($value) => $value !== null);

        return $dimensions->isEmpty() ? null : $dimensions->implode('x');
    }

    /**
     * Resolve the pre-payment amount (advance mode) and the remaining balance.
     * Full mode takes the whole total; advance mode takes the amount the admin
     * chose (sent by the frontend).
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{0: float, 1: float}
     */
    protected function resolveAdvance(PaymentMode $mode, array $rows, float $total): array
    {
        if ($mode === PaymentMode::Full) {
            return [0.0, 0.0];
        }

        $amount = round((float) ($rows[0]['amount'] ?? 0), 2);

        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'payments.0.amount' => 'مبلغ پیش‌پرداخت باید بزرگ‌تر از صفر باشد.',
            ]);
        }

        if ($amount > $total) {
            throw ValidationException::withMessages([
                'payments.0.amount' => 'مبلغ پیش‌پرداخت نمی‌تواند از جمع کل بیشتر باشد.',
            ]);
        }

        return [$amount, round($total - $amount, 2)];
    }

    /**
     * Create the order's single payment row. Full mode records the whole total
     * as a settlement; advance mode records the chosen pre-payment amount.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    protected function createPayments(
        Invoice $invoice,
        array $rows,
        PaymentMode $mode,
        float $total,
        float $advanceAmount,
        ?int $createdBy,
    ): void {
        $row = $rows[0];
        $method = PaymentMethod::from($row['method']);
        $role = $mode === PaymentMode::Full ? PaymentRole::Settlement : PaymentRole::Advance;
        $amount = $mode === PaymentMode::Full ? $total : $advanceAmount;

        (new RecordInvoicePaymentAction)->execute($invoice, $role, $method, $amount, $row, $createdBy);
    }
}
