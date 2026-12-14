@php
    $primary = \App\Support\BrandPalette::resolve($rawPrimary, 'primary');
    $secondary = \App\Support\BrandPalette::resolve($rawSecondary, 'secondary');
    $primaryLowContrast = \App\Support\BrandPalette::isLowContrast($rawPrimary, 'primary');
    $secondaryLowContrast = \App\Support\BrandPalette::isLowContrast($rawSecondary, 'secondary');
    $initials = mb_strtoupper(mb_substr(trim($tenantName), 0, 2));
@endphp

<div class="space-y-3">
    <div style="border: 1px solid #E2E8F0; border-radius: 14px; overflow: hidden; background: #F8FAFC;">
        <div style="height: 6px; background: linear-gradient(90deg, {{ $primary }}, {{ $secondary }});"></div>
        <div style="padding: 14px 16px; display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; background: #FFFFFF;">
            <div style="display: flex; align-items: center; gap: 10px;">
                @if ($logoUrl)
                    <img src="{{ $logoUrl }}" alt="Pratinjau logo {{ $tenantName }}" style="height: 36px; width: auto; max-width: 120px; border-radius: 8px; object-fit: contain;">
                @else
                    <span style="display: inline-flex; align-items: center; justify-content: center; width: 36px; height: 36px; border-radius: 10px; background: {{ $primary }}; color: #FFFFFF; font-weight: 800; font-size: 0.875rem;">
                        {{ $initials }}
                    </span>
                @endif
                <span style="font-weight: 800; color: #0F172A;">{{ $tenantName }}</span>
            </div>

            <span style="display: inline-flex; align-items: center; padding: 6px 14px; border-radius: 10px; background: {{ $primary }}; color: #FFFFFF; font-weight: 700; font-size: 0.875rem;">
                Buka Kursus
            </span>
        </div>

        <div style="margin: 12px; padding: 14px 16px; border-radius: 12px; background: linear-gradient(135deg, {{ $primary }}, {{ $secondary }}); color: #FFFFFF;">
            <div style="font-weight: 800; font-size: 1rem;">Halo, Siswa Demo</div>
            <div style="font-size: 0.875rem; opacity: 0.94;">Pratinjau tampilan halaman belajar siswa.</div>
        </div>
    </div>

    @if ($primaryLowContrast || $secondaryLowContrast)
        <div style="padding: 10px 14px; border-radius: 10px; border: 1px solid #FDE68A; background: #FEF3C7; color: #92400E; font-size: 0.875rem;">
            <strong>Peringatan kontras rendah:</strong>
            @if ($primaryLowContrast)
                Warna utama (<code>{{ $rawPrimary }}</code>) terlalu terang untuk teks putih sehingga halaman siswa otomatis memakai warna aman default ({{ \App\Support\BrandPalette::DEFAULT_PRIMARY }}).
            @endif
            @if ($secondaryLowContrast)
                Warna sekunder (<code>{{ $rawSecondary }}</code>) terlalu terang sehingga halaman siswa otomatis memakai warna aman default ({{ \App\Support\BrandPalette::DEFAULT_SECONDARY }}).
            @endif
        </div>
    @endif
</div>
