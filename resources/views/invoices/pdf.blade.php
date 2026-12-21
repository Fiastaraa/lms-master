<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Invoice {{ $invoice->number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #111827; font-size: 12px; }
        h1 { font-size: 20px; margin: 0 0 4px; }
        .muted { color: #4b5563; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; }
        th, td { border-bottom: 1px solid #e5e7eb; text-align: left; padding: 8px 4px; }
        th { font-size: 11px; text-transform: uppercase; letter-spacing: 0.04em; }
        .right { text-align: right; }
        .total { font-size: 14px; font-weight: bold; }
    </style>
</head>
<body>
    <h1>Invoice {{ $invoice->number }}</h1>
    <p class="muted">Status: {{ $invoice->status->label() }}</p>

    <p>
        <strong>Tenant:</strong> {{ $tenant?->name }}<br>
        <strong>Periode:</strong> {{ $invoice->period_start->format('d-m-Y') }} s/d {{ $invoice->period_end->format('d-m-Y') }}<br>
        <strong>Jatuh tempo:</strong> {{ $invoice->due_at->format('d-m-Y') }}
    </p>

    <table>
        <thead>
            <tr>
                <th>Rincian</th>
                <th class="right">Jumlah</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Paket {{ $plan?->name }}</td>
                <td class="right">Rp {{ number_format((int) $invoice->amount_idr, 0, ',', '.') }}</td>
            </tr>
            <tr>
                <td>Add-on kelas online</td>
                <td class="right">Rp {{ number_format((int) $invoice->addon_amount_idr, 0, ',', '.') }}</td>
            </tr>
            <tr>
                <td class="total">Total</td>
                <td class="right total">Rp {{ number_format($invoice->totalIdr(), 0, ',', '.') }}</td>
            </tr>
        </tbody>
    </table>
</body>
</html>
