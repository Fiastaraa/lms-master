@extends('layouts.tenant-guest')

@section('title', 'Bayar '.$invoice->number)
@section('heading', 'Bayar tagihan')
@section('subheading', $invoice->number)

@section('content')
    <p>Total Rp {{ number_format($invoice->totalIdr(), 0, ',', '.') }}. Pembayaran dibuka lewat Midtrans. Kunci server tidak dikirim ke browser.</p>
    <button type="button" class="btn btn-primary" id="pay-button">Buka pembayaran</button>
    <script src="{{ $snapScript }}" data-client-key="{{ $clientKey }}"></script>
    <script>
        document.getElementById('pay-button').addEventListener('click', function () {
            window.snap.pay(@json($payment->snap_token), {
                onSuccess: function () {
                    window.location.href = @json($successUrl);
                },
                onPending: function () {
                    window.location.href = @json($pendingUrl);
                },
                onError: function () {
                    window.location.href = @json($errorUrl);
                }
            });
        });
    </script>
@endsection
