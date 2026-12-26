<?php

namespace Database\Seeders;

use App\Actions\SeedLeadConfigurationAction;
use App\Models\Organization;
use Illuminate\Database\Seeder;

class LeadConfigurationSeeder extends Seeder
{
    public function run(SeedLeadConfigurationAction $seed): void
    {
        Organization::query()->pluck('id')->each(fn (int $id) => $seed->execute($id));
    }
}
