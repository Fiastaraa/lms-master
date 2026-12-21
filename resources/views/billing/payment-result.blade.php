@extends('layouts.tenant-guest')

@section('title', 'Status pembayaran')
@section('heading', match ($result) {
    'selesai' => 'Pembayaran terkirim',
    'menunggu' => 'Pembayaran menunggu',
    default => 'Pembayaran gagal',
})

@section('content')
    @if ($result === 'selesai')
        <p>Midtrans sudah menerima pembayaran {{ $invoice->number }}. Status lunas mengikuti notifikasi server, bukan halaman ini.</p>
    @elseif ($result === 'menunggu')
        <p>Pembayaran {{ $invoice->number }} masih menunggu. Langganan diperpanjang setelah notifikasi Midtrans menyatakan lunas.</p>
    @else
        <p>Pembayaran {{ $invoice->number }} tidak selesai. Anda bisa mencoba lagi dari halaman Tagihan.</p>
    @endif
    <p>Status invoice saat ini: {{ $invoice->status->label() }}.</p>
@endsection
