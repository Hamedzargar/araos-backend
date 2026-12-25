<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 18mm 14mm 18mm 14mm; }
        html, body, div, p, span, table, th, td { font-family: yekanbakh, sans-serif; }
        body { font-size: 11px; color: #111; line-height: 1.7; }
        h1 { font-family: yekanbakh_semibold, sans-serif; font-size: 20px; text-align: center; margin: 0 0 2px; }
        .brand { text-align: center; font-family: yekanbakh_semibold, sans-serif; font-size: 13px; color: #555; margin-bottom: 4px; }
        .muted { color: #666; font-size: 10px; }
        .header { text-align: center; border-bottom: 2px solid #222; padding-bottom: 10px; margin-bottom: 14px; }
        .meta { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .meta td { border: none; padding: 2px 4px; vertical-align: top; }
        .meta .label { color: #555; width: 18%; }
        .section-title { font-family: yekanbakh_semibold, sans-serif; font-size: 12px; margin: 14px 0 6px; border-right: 4px solid #222; padding-right: 6px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        th, td { border: 1px solid #bbb; padding: 5px 6px; text-align: right; vertical-align: top; }
        th { background: #f2f2f2; font-family: yekanbakh_semibold, sans-serif; font-size: 10px; }
        .center { text-align: center; }
        .totals { width: 55%; margin-right: auto; margin-left: 0; }
        .totals td { border: none; padding: 3px 6px; }
        .totals .label { color: #555; }
        .totals .grand td { border-top: 2px solid #222; font-family: yekanbakh_semibold, sans-serif; font-size: 12px; padding-top: 6px; }
        .sign { margin-top: 36px; }
        .sign td { border: none; padding-top: 34px; text-align: center; color: #555; }
        .notes { border: 1px solid #bbb; padding: 8px; min-height: 34px; }
        .ltr { direction: ltr; text-align: left; font-family: yekanbakh_latin, sans-serif; }
    </style>
</head>
<body>
    @php($isInvoice = $invoice->status?->isInvoice() ?? false)

    <div class="header">
        <div class="brand">{{ config('app.name', 'AraOS') }}</div>
        <h1>{{ $isInvoice ? 'فاکتور فروش' : 'پیش فاکتور' }}</h1>
        <div class="muted">شماره: {{ $invoice->pre_invoice_code }}</div>
        <div class="muted">تاریخ صدور: {{ \App\Support\JalaliDate::toJalaliDateTimeValue($invoice->issued_at) }}</div>
        @if (! $isInvoice && $invoice->valid_until)
            <div class="muted">اعتبار تا: {{ \App\Support\JalaliDate::toJalaliDateTimeValue($invoice->valid_until) }}</div>
        @endif
    </div>

    <div class="section-title">مشخصات خریدار</div>
    <table class="meta">
        <tr>
            <td class="label">نام / شرکت</td>
            <td>{{ $invoice->customer?->legal_name ?? '-' }}</td>
            <td class="label">شناسه ملی</td>
            <td>{{ $invoice->customer?->national_id ?? '-' }}</td>
        </tr>
        <tr>
            <td class="label">کد اقتصادی</td>
            <td>{{ $invoice->customer?->economic_code ?? '-' }}</td>
            <td class="label">تلفن</td>
            <td>{{ $invoice->customerUser?->user?->phone_number ?? '-' }}</td>
        </tr>
        <tr>
            <td class="label">آدرس</td>
            <td colspan="3">{{ $invoice->deliveryAddress?->address ?? '-' }}</td>
        </tr>
    </table>

    <div class="section-title">مشخصات سفارش</div>
    <table class="meta">
        <tr>
            <td class="label">وضعیت</td>
            <td>{{ $invoice->status?->label() ?? '-' }}</td>
            <td class="label">روش تحویل</td>
            <td>{{ $invoice->delivery_method?->label() ?? '-' }}</td>
        </tr>
        <tr>
            <td class="label">نوع تحویل</td>
            <td>{{ $invoice->delivery_mode?->label() ?? '-' }}</td>
            <td class="label">روش فروش</td>
            <td>{{ \App\Support\SaleMethods::label($invoice->sale_method) ?? '-' }}</td>
        </tr>
        <tr>
            <td class="label">نوع پرداخت</td>
            <td>{{ $invoice->payment_mode?->label() ?? '-' }}</td>
            <td class="label">تعداد اقلام</td>
            <td>{{ $invoice->items->count() }}</td>
        </tr>
    </table>

    <div class="section-title">اقلام سفارش</div>
    <table>
        <thead>
            <tr>
                <th class="center">#</th>
                <th>شرح کالا / محصول</th>
                <th class="center">تعداد</th>
                <th class="center">قیمت واحد</th>
                <th class="center">مبلغ</th>
                <th class="center">تاریخ تحویل</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($invoice->items as $index => $item)
                <tr>
                    <td class="center">{{ $index + 1 }}</td>
                    <td>
                        {{ $item->bundle?->name ?? '-' }}
                        @if ($item->bundle?->short_description)
                            <div class="muted">{{ $item->bundle->short_description }}</div>
                        @endif
                    </td>
                    <td class="center">{{ (float) $item->quantity }}</td>
                    <td class="center">{{ number_format((float) $item->unit_price) }}</td>
                    <td class="center">{{ number_format((float) $item->line_total) }}</td>
                    <td class="center">{{ \App\Support\JalaliDate::toJalaliDate($item->delivery_date) ?? '-' }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="center">-</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="section-title">جمع‌بندی مبالغ</div>
    <table class="totals">
        <tr><td class="label">جمع اقلام</td><td>{{ number_format((float) $invoice->items_subtotal) }}</td></tr>
        <tr><td class="label">هزینه ارسال ویژه</td><td>{{ number_format((float) $invoice->vip_amount) }}</td></tr>
        <tr><td class="label">هزینه روش فروش</td><td>{{ number_format((float) $invoice->sale_method_amount) }}</td></tr>
        <tr><td class="label">مالیات</td><td>{{ number_format((float) $invoice->tax_amount) }}</td></tr>
        <tr><td class="label">تخفیف</td><td>{{ number_format((float) $invoice->discount_amount) }}</td></tr>
        @if ($invoice->couponDiscountAmount() > 0)
            <tr><td class="label">تخفیف کوپن</td><td>{{ number_format($invoice->couponDiscountAmount()) }}</td></tr>
        @endif
        <tr class="grand"><td class="label">مبلغ کل</td><td>{{ number_format((float) $invoice->total) }}</td></tr>
        <tr><td class="label">مبلغ پرداخت شده</td><td>{{ number_format($invoice->conversionPaidAmount()) }}</td></tr>
        <tr><td class="label">مانده</td><td>{{ number_format(max(0, $invoice->conversionBaseAmount() - $invoice->conversionPaidAmount())) }}</td></tr>
    </table>

    <div class="section-title">پرداخت‌ها</div>
    <table>
        <thead>
            <tr>
                <th>نوع</th>
                <th>روش</th>
                <th class="center">مبلغ</th>
                <th class="center">وضعیت</th>
                <th class="center">تاریخ پرداخت</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($invoice->payments as $payment)
                <tr>
                    <td>{{ $payment->role?->label() ?? '-' }}</td>
                    <td>{{ $payment->method?->label() ?? '-' }}</td>
                    <td class="center">{{ number_format((float) $payment->amount) }}</td>
                    <td class="center">{{ $payment->status?->label() ?? '-' }}</td>
                    <td class="center">{{ \App\Support\JalaliDate::toJalaliDateTimeValue($payment->paid_at) ?? '-' }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="center">-</td></tr>
            @endforelse
        </tbody>
    </table>

    @if ($invoice->notes)
        <div class="section-title">توضیحات</div>
        <div class="notes">{{ $invoice->notes }}</div>
    @endif

    <table class="sign">
        <tr>
            <td>مهر و امضای فروشنده</td>
            <td>مهر و امضای خریدار</td>
        </tr>
    </table>
</body>
</html>
