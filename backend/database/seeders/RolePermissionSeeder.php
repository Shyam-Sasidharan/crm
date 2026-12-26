<?php

namespace Database\Seeders;

use App\Services\PermissionSynchronizer;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionSynchronizer::class)->sync();
    }
}
