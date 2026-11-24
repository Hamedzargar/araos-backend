<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <style>
        html, body, div, p, span, table, th, td { font-family: yekanbakh; }
        body { font-size: 8pt; color: #111; }
        h1 { font-family: yekanbakh_semibold; font-size: 13pt; margin: 0 0 2mm; }
        .meta { font-size: 8pt; color: #555; margin-bottom: 3mm; }
        table.metrics { width: 100%; border-collapse: collapse; margin-bottom: 3mm; }
        table.metrics td { border: 1px solid #ccc; padding: 2mm; text-align: center; width: 25%; }
        table.report { width: 100%; border-collapse: collapse; }
        table.report th, table.report td { border: 1px solid #ccc; padding: 1.6mm; text-align: center; }
        table.report th { background: #f3f4f6; font-family: yekanbakh_semibold; font-weight: bold; }
        .barcode { font-family: monospace; direction: ltr; }
        .scanned { color: #15803d; }
        .unscanned { color: #b91c1c; }
    </style>
</head>
<body>
    <h1>آرشیو و گزارش بارکد</h1>

    <div class="meta">
        فاکتور:
        <span dir="ltr">{{ $invoice?->pre_invoice_code ?: $invoice?->id ?: '-' }}</span>
        @if ($invoice?->customer)
            &nbsp;•&nbsp; {{ $invoice->customer->legal_name }}
        @endif
    </div>

    <table class="metrics">
        <tr>
            <td>کل بارکدها<br><b>{{ number_format($metrics['total_barcodes']) }}</b></td>
            <td>تولیدشده<br><b>{{ number_format($metrics['produced']) }}</b></td>
            <td>تولیدنشده<br><b>{{ number_format($metrics['not_produced']) }}</b></td>
            <td>اسکن‌شده<br><b>{{ number_format($metrics['scanned']) }}</b> ({{ $metrics['progress_percent'] }}%)</td>
        </tr>
    </table>

    <table class="report">
        <thead>
            <tr>
                <th>#</th>
                <th>بارکد</th>
                <th>محصول / پروژه</th>
                <th>وضعیت اسکن</th>
                <th>تاریخ اسکن</th>
                <th>اپراتور</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($units as $index => $unit)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td class="barcode">{{ $unit->assemble_barcode }}</td>
                    <td>{{ $unit->batch?->invoiceItem?->bundle?->name ?? '-' }}</td>
                    <td class="{{ $unit->status?->value === 'qc_passed' ? 'scanned' : 'unscanned' }}">
                        {{ $unit->status?->value === 'qc_passed' ? 'اسکن‌شده' : 'اسکن‌نشده' }}
                    </td>
                    <td>{{ $unit->qc_passed_at ? \App\Support\JalaliDate::toJalaliDateTimeValue($unit->qc_passed_at) : '-' }}</td>
                    <td>
                        @php($operator = $unit->qcPassedBy ?? $unit->assembledBy)
                        {{ $operator ? trim($operator->first_name.' '.$operator->last_name) : '-' }}
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6">رکوردی یافت نشد.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
