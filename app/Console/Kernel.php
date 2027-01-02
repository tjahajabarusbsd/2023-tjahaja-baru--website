<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [
        //
    ];

    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        // $schedule->command('inspire')->hourly();
        $schedule->command('booking:sync-status')
            ->everyFiveMinutes()
            ->withoutOverlapping()
            ->onOneServer();

        // Pengingat servis: dicek tiap 5 menit, sama seperti sync-status.
        // Toleransi di ServiceReminderService::GRACE_MINUTES harus > interval ini.
        $schedule->command('booking:service-reminder')
            ->everyFiveMinutes()
            ->withoutOverlapping()
            ->onOneServer();

        // Sinkron unit motor bekas dari API penjualan: unit baru dibuatkan baris
        // harga, unit yang hilang dari sumber ditandai tidak tersedia.
        $schedule->command('mokas:sync')
            ->hourly()
            ->withoutOverlapping()
            ->onOneServer();

        // Tandai voucher Deal Hari Ini yang sudah lewat expires_at sebagai kedaluwarsa.
        // Closure wajib diberi name() sebelum withoutOverlapping() (Laravel melempar LogicException).
        $schedule->call(function () {
            app(\App\Services\Loyalty\DailyDealService::class)->expireOverdue();
        })->name('daily-deal-expire')->everyFiveMinutes()->withoutOverlapping()->onOneServer();

        // Hanguskan sisa lot Point yang sudah melewati 12 bulan.
        $schedule->command('points:expire')
            ->dailyAt('00:15')
            ->withoutOverlapping()
            ->onOneServer();

        // Pengingat Point akan hangus (H-30 dan H-7).
        $schedule->command('points:expire-reminder')
            ->dailyAt('08:00')
            ->withoutOverlapping()
            ->onOneServer();

        // Evaluasi jaminan level 12 bulan dan pengingat H-60/H-30.
        $schedule->command('loyalty:review')
            ->dailyAt('00:30')
            ->withoutOverlapping()
            ->onOneServer();

        // Retensi dokumen verifikasi identitas yang ditolak.
        $schedule->command('identity:cleanup-rejected')
            ->dailyAt('01:00')
            ->withoutOverlapping()
            ->onOneServer();

        // Bersihkan token login yang sudah kedaluwarsa (Sanctum expiration 30 hari).
        $schedule->command('sanctum:prune-expired --hours=24')
            ->dailyAt('01:30')
            ->withoutOverlapping()
            ->onOneServer();
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__ . '/Commands');

        require base_path('routes/console.php');
    }
}
