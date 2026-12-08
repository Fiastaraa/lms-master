<x-filament-panels::page>
    @if ($tenant?->plan)
        <dl class="grid gap-3 text-sm">
            <div>
                <dt class="font-medium">Nama</dt>
                <dd>{{ $tenant->plan->name }}</dd>
            </div>
            <div>
                <dt class="font-medium">Interval</dt>
                <dd>{{ $tenant->plan->interval->value === 'yearly' ? 'Tahunan' : 'Bulanan' }}</dd>
            </div>
            <div>
                <dt class="font-medium">Harga</dt>
                <dd>Rp {{ number_format($tenant->plan->price_idr, 0, ',', '.') }}</dd>
            </div>
            <div>
                <dt class="font-medium">Diskon tahunan</dt>
                <dd>{{ $tenant->plan->yearly_discount_percent }}%</dd>
            </div>
            <div>
                <dt class="font-medium">Kuota siswa</dt>
                <dd>{{ $tenant->plan->student_limit }}</dd>
            </div>
            <div>
                <dt class="font-medium">Kuota storage</dt>
                <dd>{{ $tenant->plan->storage_quota_mb }} MB</dd>
            </div>
            <div>
                <dt class="font-medium">Batas unggah</dt>
                <dd>{{ $tenant->plan->max_upload_mb }} MB</dd>
            </div>
            <div>
                <dt class="font-medium">Add-on kelas online</dt>
                <dd>{{ $tenant->plan->has_online_class_addon ? 'Ya' : 'Tidak' }}</dd>
            </div>
            <div>
                <dt class="font-medium">FreePass</dt>
                <dd>{{ $tenant->is_freepass || $tenant->plan->is_freepass ? 'Ya' : 'Tidak' }}</dd>
            </div>
        </dl>
    @else
        <p>Paket tenant belum tersedia.</p>
    @endif
</x-filament-panels::page>
