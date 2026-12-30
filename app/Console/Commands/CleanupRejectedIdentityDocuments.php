<?php

namespace App\Console\Commands;

use App\Services\Identity\IdentityVerificationService;
use Illuminate\Console\Command;

class CleanupRejectedIdentityDocuments extends Command
{
    protected $signature = 'identity:cleanup-rejected';

    protected $description = 'Hapus foto pengajuan verifikasi identitas yang ditolak setelah masa retensi';

    public function handle(IdentityVerificationService $service): int
    {
        $result = $service->cleanupRejectedDocuments();

        $this->info('Dokumen pengajuan ditolak dihapus: ' . $result['deleted']);

        return self::SUCCESS;
    }
}
