<?php

namespace App\Billing;

use App\Models\InvoiceSequence;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Nomor invoice INV-YYYY-NNNN. Baris urutan dikunci supaya dua permintaan
 * bersamaan tidak mendapat nomor yang sama.
 */
final class InvoiceNumber
{
    public function next(int $year): string
    {
        return DB::transaction(function () use ($year): string {
            $sequence = InvoiceSequence::query()->where('year', $year)->lockForUpdate()->first();

            if ($sequence === null) {
                try {
                    $sequence = InvoiceSequence::query()->create([
                        'year' => $year,
                        'last_number' => 0,
                    ]);
                } catch (QueryException) {
                    $sequence = InvoiceSequence::query()->where('year', $year)->lockForUpdate()->first();
                }
            }

            if (! $sequence instanceof InvoiceSequence) {
                throw new RuntimeException('Nomor invoice gagal dibuat.');
            }

            $sequence = InvoiceSequence::query()->whereKey($sequence->getKey())->lockForUpdate()->first() ?? $sequence;
            $sequence->last_number = (int) $sequence->last_number + 1;
            $sequence->save();

            return sprintf('INV-%d-%04d', $year, $sequence->last_number);
        });
    }
}
