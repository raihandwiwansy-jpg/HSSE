<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Removes the demo accounts, locations, permits and safety reports again:
 *
 *   php artisan db:seed --class=DemoDataPurgeSeeder
 */
class DemoDataPurgeSeeder extends Seeder
{
    public function run()
    {
        DemoDataSeeder::purge();

        if ($this->command) {
            $this->command->info('Data demo dihapus.');
        }
    }
}
