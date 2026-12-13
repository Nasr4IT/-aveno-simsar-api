<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            GeoSeeder::class,
            AdPackageSeeder::class,
            CategorySeeder::class,
            NewSectionsSeeder::class,
            AdminUserSeeder::class,
        ]);
    }
}
