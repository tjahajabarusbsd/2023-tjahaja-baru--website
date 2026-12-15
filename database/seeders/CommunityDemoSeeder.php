<?php

namespace Database\Seeders;

use App\Models\Club;
use App\Models\ClubMember;
use App\Models\UserPublic;
use App\Services\PhoneNumberService;
use Illuminate\Database\Seeder;

/**
 * Data contoh modul Komunitas untuk pengembangan lokal.
 *
 * Nama klub, kota, fokus, dan mode keanggotaan mengikuti prototipe
 * `261129-ThetaApp-Draft.html`. Yang TIDAK disalin dari prototipe:
 * - jumlah anggota: dihitung dari baris `club_members` (bukan angka contoh
 *   312/540/186/95), jadi kartu menampilkan angka sebenarnya;
 * - rating: kosong sampai ada acara dan ulasan nyata (kartu menampilkan
 *   "baru" seperti perilaku prototipe untuk klub tanpa ulasan);
 * - nama pengurus: hanya ketua (akun demo) yang diisi, tidak ada nama palsu
 *   sekretaris/bendahara.
 *
 * Akun ketua Theta Riders diambil dari `COMMUNITY_DEMO_PHONE` bila diset,
 * kalau tidak dari pengguna aktif pertama.
 *
 * Idempoten: dijalankan ulang tidak membuat klub ganda.
 *
 *   php artisan db:seed --class=CommunityDemoSeeder
 */
class CommunityDemoSeeder extends Seeder
{
    public function run(): void
    {
        $user = $this->resolveOwner();

        if (! $user) {
            $this->command?->error(
                'CommunityDemoSeeder: tidak ada akun konsumen aktif. Daftarkan satu akun dulu, '
                . 'atau set COMMUNITY_DEMO_PHONE di .env.'
            );

            return;
        }

        /** @var array<int, Club> $created */
        $created = [];

        foreach ($this->clubs() as $row) {
            $club = Club::updateOrCreate(
                ['name' => $row['name']],
                [
                    'city' => $row['city'],
                    'focus' => $row['focus'],
                    'membership_mode' => $row['membership_mode'],
                    'fee_monthly' => $row['fee_monthly'],
                    'bank_account' => $row['bank_account'],
                    'avatar_color' => $row['avatar_color'],
                    'status' => 'verified',
                    'verified_at' => now(),
                    'reject_reason' => null,
                    'proposed_officers' => $row['managed']
                        ? [[
                            'role' => 'ketua',
                            'name' => $user->name,
                            'phone' => $user->phone_number,
                            'user_public_id' => $user->id,
                        ]]
                        : null,
                    'created_by' => $user->id,
                ]
            );

            // Klub yang "dikelola" pengguna demo: ketua aktif supaya halaman
            // Kelola klub bisa dibuka tanpa membuat data pengurus palsu.
            if ($row['managed']) {
                ClubMember::updateOrCreate(
                    ['club_id' => $club->id, 'user_public_id' => $user->id],
                    [
                        'role' => 'ketua',
                        'status' => ClubMember::STATUS_ACTIVE,
                        'joined_at' => now(),
                        'approved_at' => now(),
                        'terms_version' => config('community.terms_version', 'v1'),
                    ]
                );
            }

            $club->refreshMembersCount();
            $club->refreshRatings();

            if ($row['name'] === 'Theta Riders') {
                $this->seedActivities($club, $user);
            }

            $created[] = $club;
        }

        $this->command?->info(sprintf(
            'CommunityDemoSeeder: %d klub (%s) memakai akun ketua %s — %s.',
            count($created),
            collect($created)->pluck('name')->implode(', '),
            $user->name,
            $user->phone_number
        ));
        $this->command?->line('Jumlah anggota dihitung dari club_members, bukan angka contoh prototipe.');
    }

    /**
     * Contoh acara untuk Theta Riders (T8): satu touring rute contoh dan
     * satu event. Tanggal selalu di depan supaya kartu tidak kedaluwarsa.
     */
    private function seedActivities(Club $club, UserPublic $user): void
    {
        $routes = array_values((array) config('community.routes', []));
        $route = $routes[0] ?? null;
        $tourStart = now()->addDays(7)->toDateString();
        $eventDate = now()->addDays(10)->toDateString();

        if ($route) {
            \App\Models\ClubActivity::updateOrCreate(
                [
                    'club_id' => $club->id,
                    'kind' => 'tour',
                    'route_name' => $route['title'],
                    'start_date' => $tourStart,
                ],
                [
                    'route_distance_km' => (int) ($route['distance_km'] ?? 0) ?: null,
                    'route_stops' => array_values((array) ($route['stops'] ?? [])),
                    'custom_route' => null,
                    'title' => null,
                    'location' => null,
                    'end_date' => $tourStart,
                    'meet_time' => '07.00',
                    'quota' => 30,
                    'fee' => 0,
                    'registration_mode' => 'open',
                    'bank_account' => null,
                    'bank_holder' => null,
                    'fee_usage' => null,
                    'refund_policy' => null,
                    'status' => 'published',
                    'created_by' => $user->id,
                ]
            );
        }

        \App\Models\ClubActivity::updateOrCreate(
            [
                'club_id' => $club->id,
                'kind' => 'event',
                'title' => 'Kopdar akhir tahun',
                'start_date' => $eventDate,
            ],
            [
                'location' => 'Kinol Padang',
                'route_name' => null,
                'route_distance_km' => null,
                'route_stops' => null,
                'custom_route' => null,
                'end_date' => $eventDate,
                'meet_time' => '15.00',
                'quota' => 40,
                'fee' => 0,
                'registration_mode' => 'open',
                'bank_account' => null,
                'bank_holder' => null,
                'fee_usage' => null,
                'refund_policy' => null,
                'status' => 'published',
                'created_by' => $user->id,
            ]
        );
    }

    private function resolveOwner(): ?UserPublic
    {
        $phone = env('COMMUNITY_DEMO_PHONE');

        if ($phone) {
            return UserPublic::where('phone_number', PhoneNumberService::normalize($phone))->first();
        }

        return UserPublic::where('status_akun', 'aktif')->orderBy('id')->first();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function clubs(): array
    {
        return [
            [
                'name' => 'Klub Maxi Padang',
                'city' => 'Padang',
                'focus' => 'maxi',
                'membership_mode' => 'approval',
                'fee_monthly' => 0,
                'bank_account' => null,
                'avatar_color' => '#1442C8',
                'managed' => false,
            ],
            [
                'name' => 'Theta Riders',
                'city' => 'Padang',
                'focus' => 'semua',
                'membership_mode' => 'open',
                'fee_monthly' => 0,
                'bank_account' => null,
                'avatar_color' => '#C25E0A',
                'managed' => true,
            ],
            [
                'name' => 'Fazzio Ladies Sumbar',
                'city' => 'Bukittinggi',
                'focus' => 'daily',
                'membership_mode' => 'approval',
                'fee_monthly' => 20000,
                'bank_account' => 'Bank Nagari 456xxxx a.n. Bendahara FLS',
                'avatar_color' => '#6A3FB5',
                'managed' => false,
            ],
            [
                'name' => 'Gear Ultima Pekerja',
                'city' => 'Padang',
                'focus' => 'semua',
                'membership_mode' => 'open',
                'fee_monthly' => 0,
                'bank_account' => null,
                'avatar_color' => '#1E7A4C',
                'managed' => false,
            ],
        ];
    }
}
