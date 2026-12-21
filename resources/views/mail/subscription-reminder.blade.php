@php
    $until = $tenant->grace_ends_at?->copy()->locale('id')->translatedFormat('j F Y');
@endphp

@if ($kind === \App\Enums\SubscriptionReminderKind::GraceStarted)
    <p>Masa tenggang langganan <strong>{{ $tenant->name }}</strong> sudah dimulai.</p>
    <p>Akses tetap penuh sampai {{ $until }}. Setelah tanggal itu seluruh akun tenant, termasuk admin, tidak bisa masuk.</p>
@else
    <p>Masa tenggang <strong>{{ $tenant->name }}</strong> tinggal {{ $kind->daysBeforeBlock() }} hari lagi dan berakhir pada {{ $until }}.</p>
    <p>Selama masa tenggang akses tetap penuh. Setelah tanggal itu akses diblokir penuh.</p>
@endif

<p>Hubungi pemilik platform untuk memperpanjang langganan.</p>
