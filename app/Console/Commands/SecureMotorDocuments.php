<?php

namespace App\Console\Commands;

use App\Models\NomorRangka;
use App\Services\Identity\IdentityDocumentService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Pindahkan foto KTP/KK motor dari disk publik (`public/uploads`) ke disk
 * privat `identity`, lalu perbarui path di database.
 *
 * Jalankan sekali setelah deploy T1 verifikasi identitas:
 *   php artisan identity:secure-motor-documents
 */
class SecureMotorDocuments extends Command
{
    protected $signature = 'identity:secure-motor-documents
        {--dry-run : Hanya laporkan, tidak memindahkan berkas}
        {--prune-orphans : Hapus berkas KTP/KK di folder publik yang tidak lagi dipakai baris mana pun}';

    protected $description = 'Pindahkan foto KTP/KK motor dari public/uploads ke disk privat identity';

    public function handle(IdentityDocumentService $documents): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $moved = 0;
        $missing = 0;
        $failed = 0;

        NomorRangka::query()
            ->where(function ($q) {
                $q->where('ktp', 'like', 'uploads/%')
                    ->orWhere('kk', 'like', 'uploads/%');
            })
            ->chunkById(50, function ($motors) use ($documents, $dryRun, &$moved, &$missing, &$failed) {
                foreach ($motors as $motor) {
                    foreach (['ktp', 'kk'] as $jenis) {
                        $value = $motor->{$jenis};

                        if (!$value || !Str::startsWith($value, 'uploads/')) {
                            continue;
                        }

                        $absolute = $documents->legacyAbsolutePath($value);

                        if ($absolute === null) {
                            $missing++;
                            $this->warn("Motor #{$motor->id}: berkas {$jenis} tidak ditemukan ({$value})");
                            continue;
                        }

                        $this->line("Motor #{$motor->id}: {$jenis} {$value} → motor/{$jenis}/" . basename($value));

                        if ($dryRun) {
                            $moved++;
                            continue;
                        }

                        try {
                            $newPath = 'motor/' . $jenis . '/' . Str::uuid() . '.' . strtolower(pathinfo($absolute, PATHINFO_EXTENSION));
                            Storage::disk(config('identity.disk', 'identity'))->put($newPath, file_get_contents($absolute));

                            $motor->forceFill([$jenis => $newPath])->saveQuietly();
                            @unlink($absolute);

                            $moved++;
                        } catch (\Throwable $e) {
                            $failed++;
                            $this->error("Motor #{$motor->id}: gagal memindahkan {$jenis} — {$e->getMessage()}");
                        }
                    }
                }
            });

        if ($this->option('prune-orphans')) {
            $pruned = $this->pruneOrphans($dryRun);
            $this->info("Berkas yatim dihapus={$pruned}" . ($dryRun ? ' (dry-run)' : ''));
        }

        $this->info("Selesai. dipindahkan={$moved} tidak_ada={$missing} gagal={$failed}" . ($dryRun ? ' (dry-run)' : ''));

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Hapus sisa berkas di folder publik KTP/KK yang tidak lagi dirujuk
     * nomor_rangkas (mis. baris motor sudah dihapus). Folder ini hanya dipakai
     * mutator KTP/KK motor, jadi berkas tanpa rujukan = yatim.
     */
    private function pruneOrphans(bool $dryRun): int
    {
        $references = NomorRangka::query()
            ->where(function ($q) {
                $q->whereNotNull('ktp')->orWhereNotNull('kk');
            })
            ->get(['ktp', 'kk'])
            ->flatMap(fn ($m) => [basename((string) $m->ktp), basename((string) $m->kk)])
            ->filter()
            ->unique()
            ->all();

        $pruned = 0;

        foreach (['ktp', 'kk'] as $jenis) {
            $directory = Storage::disk('uploads')->path('users/' . $jenis . '/thumbnail');

            if (!is_dir($directory)) {
                continue;
            }

            foreach (glob($directory . '/*') ?: [] as $file) {
                if (in_array(basename($file), $references, true)) {
                    continue;
                }

                $this->line('Yatim: ' . $file);

                if (!$dryRun) {
                    @unlink($file);
                }

                $pruned++;
            }
        }

        return $pruned;
    }
}
