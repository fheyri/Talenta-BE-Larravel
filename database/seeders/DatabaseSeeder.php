<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            TokenPackageSeeder::class,
            SuperAdminSeeder::class,
            DemoContentSeeder::class,
            PsikotesContentSeeder::class,
        ]);
    }
}
