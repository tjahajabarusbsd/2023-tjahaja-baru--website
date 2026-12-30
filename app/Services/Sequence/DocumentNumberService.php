<?php

namespace App\Services\Sequence;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Generator nomor dokumen berbasis tabel `document_sequences`.
 *
 * Setiap prefix + periode (mis. BKG + 2612) punya satu baris penghitung.
 * Nomor berikutnya diambil dengan UPDATE atomik `LAST_INSERT_ID(last_number + 1)`
 * sehingga dua request bersamaan tidak pernah mendapat nomor yang sama dan
 * tidak saling deadlock. Bila baris belum ada, nomor pertama diinisialisasi
 * dari data lama lewat callback $fallbackMax (nomor terakhir yang sudah
 * dipakai) agar tidak mengulang nomor.
 */
class DocumentNumberService
{
    public function next(
        string $prefix,
        string $period,
        ?callable $fallbackMax = null,
        int $pad = 4,
        int $maxAttempts = 5
    ): string {
        $attempt = 0;

        while (true) {
            $attempt++;

            try {
                $exists = DB::table('document_sequences')
                    ->where('prefix', $prefix)
                    ->where('period', $period)
                    ->exists();

                if (! $exists) {
                    $start = $fallbackMax ? max(0, (int) $fallbackMax()) : 0;
                    $now = now()->toDateTimeString();

                    // INSERT IGNORE: bila proses lain sudah lebih dulu
                    // membuat baris ini, baris itu yang dipakai.
                    DB::statement(
                        'INSERT IGNORE INTO document_sequences (prefix, period, last_number, created_at, updated_at) VALUES (?, ?, ?, ?, ?)',
                        [$prefix, $period, $start, $now, $now]
                    );
                }

                $updated = DB::update(
                    'UPDATE document_sequences SET last_number = LAST_INSERT_ID(last_number + 1), updated_at = ? WHERE prefix = ? AND period = ?',
                    [now()->toDateTimeString(), $prefix, $period]
                );

                if ($updated === 0) {
                    // Baris hilang di antara EXISTS dan UPDATE (mis. dibersihkan
                    // manual); ulangi dari awal.
                    if ($attempt < $maxAttempts) {
                        usleep(10000);
                        continue;
                    }

                    throw new \RuntimeException('Gagal mengambil nomor dokumen untuk ' . $prefix . $period);
                }

                $number = (int) DB::selectOne('SELECT LAST_INSERT_ID() AS next_number')->next_number;

                return $prefix . $period . str_pad((string) $number, $pad, '0', STR_PAD_LEFT);
            } catch (QueryException $e) {
                $driverCode = (int) ($e->errorInfo[1] ?? 0);
                $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
                $retryable = in_array($driverCode, [1213, 1205], true)
                    || $sqlState === '40001'
                    || (string) $e->getCode() === '23000'
                    || str_contains(strtolower($e->getMessage()), 'deadlock');

                if ($retryable && $attempt < $maxAttempts) {
                    usleep(25000 * $attempt);
                    continue;
                }

                throw $e;
            }
        }
    }
}
