<?php

namespace App\Billing;

use Illuminate\Support\Facades\DB;

/**
 * Nomor INV-YYYY-NNNN.
 *
 * Baris penghitung per tahun dikunci di dalam transaksi. Dua permintaan
 * bersamaan mengantri di lock yang sama, lalu constraint unik invoices.number
 * menolak nomor yang sama bila kunci itu terlewati.
 */
final class InvoiceNumberGenerator
{
    public function next(): string
    {
        return DB::transaction(function (): string {
            $year = (int) now()->year;

            DB::table('invoice_sequences')->insertOrIgnore([
                'year' => $year,
                'last_number' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $row = DB::table('invoice_sequences')
                ->where('year', $year)
                ->lockForUpdate()
                ->first();

            $next = ((int) ($row->last_number ?? 0)) + 1;

            DB::table('invoice_sequences')
                ->where('year', $year)
                ->update([
                    'last_number' => $next,
                    'updated_at' => now(),
                ]);

            return sprintf('INV-%d-%04d', $year, $next);
        });
    }
}
