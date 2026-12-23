<?php

namespace Database\Seeders;

use App\Services\Integrations\IntegrationManager;
use Illuminate\Database\Seeder;

class IntegrationSeeder extends Seeder
{
    public function run(IntegrationManager $manager): void
    {
        $manager->ensureSeeded();
    }
}
