<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DemoCrmSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolePermissionSeeder::class,
            UserSeeder::class,
            CustomerSeeder::class,
            CommerceSeeder::class,
            ActivitySeeder::class,
            PipelineSeeder::class,
            BiSeeder::class,
        ]);
    }
}
