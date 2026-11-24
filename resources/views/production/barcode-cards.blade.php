<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <style>
        html, body, div, p, span, table, th, td { font-family: yekanbakh; }
        body { font-size: 9pt; color: #111; }
        table.cards { width: 100%; border-collapse: collapse; }
        td.card {
            width: 33.33%;
            border: 1px solid #bbb;
            padding: 4mm 3mm;
            text-align: center;
            vertical-align: middle;
        }
        .name { font-weight: bold; font-size: 10pt; margin-bottom: 1mm; }
        .meta { font-size: 8pt; color: #444; }
        .code-text { font-size: 8pt; letter-spacing: 1px; margin-top: 1mm; }
    </style>
</head>
<body>
    <table class="cards">
        @foreach ($units->chunk(3) as $row)
            <tr>
                @foreach ($row as $unit)
                    <td class="card">
                        <div class="name">{{ $bundleName }}</div>
                        <div class="meta">فاکتور: {{ $invoiceNumber }}</div>
                        <div class="meta">{{ $customerName }}</div>
                        <barcode code="{{ $unit->assemble_barcode }}" type="C128B" text="1" size="0.9" height="2" />
                        <div class="code-text">{{ $unit->assemble_barcode }}</div>
                    </td>
                @endforeach
                @for ($i = $row->count(); $i < 3; $i++)
                    <td class="card" style="border: none;"></td>
                @endfor
            </tr>
        @endforeach
    </table>
</body>
</html>
