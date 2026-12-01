<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Removes the demo accounts, locations, permits, safety reports and master data again:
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
