<p>Invoice <strong>{{ $invoice->number }}</strong> untuk {{ $invoice->tenant?->name }} sudah terbit.</p>
<p>Periode: {{ $invoice->period_start?->locale('id')->translatedFormat('j F Y') }} – {{ $invoice->period_end?->locale('id')->translatedFormat('j F Y') }}.</p>
<p>Paket: {{ $invoice->plan?->name ?? 'langganan' }} ({{ $invoice->formatIdr((int) $invoice->amount_idr) }}).</p>
<p>Add-on kelas online: {{ $invoice->formatIdr((int) $invoice->addon_amount_idr) }}.</p>
<p>Total: {{ $invoice->formattedTotal() }}.</p>
<p>Jatuh tempo: {{ $invoice->due_at?->locale('id')->translatedFormat('j F Y') }}.</p>
<p>Status: {{ $invoice->status->label() }}.</p>
<p>PDF invoice terlampir. Admin tenant juga bisa mengunduhnya dari panel.</p>
