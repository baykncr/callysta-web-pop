<?php

namespace Database\Seeders;

use App\Models\Kelurahan;
use Illuminate\Database\Seeder;

class KelurahanSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $kelurahans = [
            [
                'code' => 'KTG',
                'name' => 'Karangtengah',
                'is_active' => true,
            ],
            [
                'code' => 'PMJ',
                'name' => 'Pamijen',
                'is_active' => true,
            ],
            [
                'code' => 'KBMN',
                'name' => 'Kebumen',
                'is_active' => true,
            ],
            [
                'code' => 'SKW',
                'name' => 'Sokawera',
                'is_active' => true,
            ],
        ];

        foreach ($kelurahans as $item) {
            Kelurahan::query()->updateOrCreate(
                ['code' => $item['code']],
                $item,
            );
        }
    }
}
