<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <style>
        html, body, div, p, span, table, th, td { font-family: yekanbakh, sans-serif; }
        body { font-size: 12px; color: #111; }
        h1 { font-family: yekanbakh_semibold, sans-serif; font-size: 18px; text-align: center; margin: 0 0 4px; }
        .muted { color: #666; font-size: 11px; }
        .header { text-align: center; margin-bottom: 16px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        th, td { border: 1px solid #999; padding: 5px 6px; text-align: right; vertical-align: top; }
        th { background: #f0f0f0; font-family: yekanbakh_semibold, sans-serif; }
        .section-title { font-family: yekanbakh_semibold, sans-serif; font-weight: bold; margin: 12px 0 6px; }
        .totals td { border: none; padding: 2px 6px; }
        .sign { margin-top: 40px; }
        .sign td { border: none; padding-top: 30px; text-align: center; }
    </style>
</head>
<body>
    <div class="header">
        <h1>فرم تعهد سفارش</h1>
        <div class="muted">کد پیش‌فاکتور: {{ $invoice->pre_invoice_code }}</div>
        <div class="muted">تاریخ ثبت: {{ \App\Support\JalaliDate::toJalaliDateTimeValue($invoice->issued_at) }}</div>
    </div>

    <div class="section-title">مشخصات شرکت</div>
    <table>
        <tr>
            <th>نام شرکت</th><td>{{ $invoice->customer?->legal_name ?? '—' }}</td>
            <th>شناسه ملی</th><td>{{ $invoice->customer?->national_id ?? '—' }}</td>
        </tr>
        <tr>
            <th>کد اقتصادی</th><td>{{ $invoice->customer?->economic_code ?? '—' }}</td>
            <th>تلفن</th><td>{{ $invoice->customerUser?->user?->phone_number ?? '—' }}</td>
        </tr>
        <tr>
            <th>آدرس</th><td colspan="3">{{ $invoice->deliveryAddress?->address ?? '—' }}</td>
        </tr>
    </table>

    <div class="section-title">اقلام سفارش</div>
    <table>
        <thead>
            <tr>
                <th>#</th><th>باندل</th><th>تعداد</th><th>قیمت واحد</th><th>جمع</th><th>تاریخ تحویل</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($invoice->items as $index => $item)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td>{{ $item->bundle?->name ?? '—' }}</td>
                    <td>{{ (float) $item->quantity }}</td>
                    <td>{{ number_format((float) $item->unit_price) }}</td>
                    <td>{{ number_format((float) $item->line_total) }}</td>
                    <td>{{ \App\Support\JalaliDate::toJalaliDate($item->delivery_date) ?? '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="section-title">شرایط پرداخت</div>
    <table>
        <thead>
            <tr><th>نوع</th><th>روش</th><th>مبلغ</th><th>وضعیت</th></tr>
        </thead>
        <tbody>
            @forelse ($invoice->payments as $payment)
                <tr>
                    <td>{{ $payment->role?->label() }}</td>
                    <td>{{ $payment->method?->label() }}</td>
                    <td>{{ number_format((float) $payment->amount) }}</td>
                    <td>{{ $payment->status?->label() }}</td>
                </tr>
            @empty
                <tr><td colspan="4">—</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="section-title">جمع مبالغ (ریال)</div>
    <table class="totals">
        <tr><td>جمع اقلام</td><td>{{ number_format((float) $invoice->items_subtotal) }}</td></tr>
        <tr><td>هزینه ارسال ویژه</td><td>{{ number_format((float) $invoice->vip_amount) }}</td></tr>
        <tr><td>هزینه روش فروش</td><td>{{ number_format((float) $invoice->sale_method_amount) }}</td></tr>
        <tr><td>مالیات</td><td>{{ number_format((float) $invoice->tax_amount) }}</td></tr>
        <tr><td><strong>جمع کل</strong></td><td><strong>{{ number_format((float) $invoice->total) }}</strong></td></tr>
    </table>

    <table class="sign">
        <tr>
            <td>مهر و امضای مشتری</td>
            <td>مهر و امضای فروشنده</td>
        </tr>
    </table>
</body>
</html>
