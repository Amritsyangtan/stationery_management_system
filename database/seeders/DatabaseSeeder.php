<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * आधारभूत data मात्र (कुनै नक्कली कारोबार होइन)।
     * Super Admin: php artisan app:create-super-admin
     */
    public function run(): void
    {
        $this->call([
            RolePermissionSeeder::class,
            ShopSetupSeeder::class,
        ]);
    }
}
