<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Invoice {{ $invoice->number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #0f172a; }
        h1 { font-size: 22px; margin: 0 0 4px; }
        .muted { color: #475569; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; }
        th, td { border-bottom: 1px solid #cbd5e1; padding: 8px 4px; text-align: left; }
        th.num, td.num { text-align: right; }
        .total td { font-weight: bold; border-bottom: none; }
        .meta { margin-top: 12px; }
        .meta div { margin-bottom: 4px; }
        .status { display: inline-block; padding: 2px 8px; border: 1px solid #cbd5e1; border-radius: 8px; }
    </style>
</head>
<body>
    <h1>Invoice</h1>
    <div class="muted">LMS Master</div>

    <div class="meta">
        <div><strong>Nomor:</strong> {{ $invoice->number }}</div>
        <div><strong>Status:</strong> <span class="status">{{ $invoice->status->label() }}</span></div>
        <div><strong>Tenant:</strong> {{ $invoice->tenant?->name }} ({{ $invoice->tenant?->slug }})</div>
        <div><strong>Periode:</strong> {{ $invoice->period_start?->locale('id')->translatedFormat('j F Y') }} – {{ $invoice->period_end?->locale('id')->translatedFormat('j F Y') }}</div>
        <div><strong>Jatuh tempo:</strong> {{ $invoice->due_at?->locale('id')->translatedFormat('j F Y') }}</div>
        @if ($invoice->paid_at)
            <div><strong>Dibayar:</strong> {{ $invoice->paid_at->locale('id')->translatedFormat('j F Y H:i') }}</div>
        @endif
    </div>

    <table>
        <thead>
            <tr>
                <th>Rincian</th>
                <th class="num">Jumlah</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>
                    Paket {{ $invoice->plan?->name ?? 'langganan' }}
                    @if ($invoice->plan)
                        ({{ $invoice->plan->interval->label() }})
                    @endif
                </td>
                <td class="num">{{ $invoice->formatIdr((int) $invoice->amount_idr) }}</td>
            </tr>
            <tr>
                <td>Add-on kelas online{{ (int) $invoice->addon_amount_idr === 0 ? ' (tidak aktif)' : '' }}</td>
                <td class="num">{{ $invoice->formatIdr((int) $invoice->addon_amount_idr) }}</td>
            </tr>
            <tr class="total">
                <td>Total</td>
                <td class="num">{{ $invoice->formattedTotal() }}</td>
            </tr>
        </tbody>
    </table>

    <p class="muted">Pembayaran manual ditandai oleh pemilik platform. Hubungi pemilik platform bila invoice ini perlu dikonfirmasi.</p>
</body>
</html>
