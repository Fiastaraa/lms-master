<x-filament-panels::page>
    <form wire:submit="import">
        {{ $this->form }}

        <div class="mt-6">
            <x-filament::button type="submit">
                Impor
            </x-filament::button>
        </div>
    </form>

    @if ($results !== [])
        <div class="mt-8 space-y-3">
            <p class="text-sm">
                {{ $createdCount }} siswa disimpan, {{ $failedCount }} baris gagal.
                Kata sandi hanya ditampilkan di halaman ini. Salin sekarang. Email tidak dikirim.
            </p>

            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left">
                            <th class="px-2 py-1">Baris</th>
                            <th class="px-2 py-1">Username</th>
                            <th class="px-2 py-1">Hasil</th>
                            <th class="px-2 py-1">Kata sandi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($results as $row)
                            <tr>
                                <td class="px-2 py-1">{{ $row['line'] }}</td>
                                <td class="px-2 py-1">{{ $row['username'] ?: '—' }}</td>
                                <td class="px-2 py-1">{{ $row['message'] }}</td>
                                <td class="px-2 py-1">{{ $row['password'] ?: '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</x-filament-panels::page>
