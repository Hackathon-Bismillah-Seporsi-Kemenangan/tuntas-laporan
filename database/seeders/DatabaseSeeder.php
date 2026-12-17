<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Local login only; production accounts are created by the instance administrator.
        User::factory()->create([
            'name' => 'Diskominfo',
            'email' => 'admin@jemberkab.go.id',
            'password' => bcrypt('jemberkab'),
        ]);

        $this->call([DemoSeeder::class, CitizenReportSeeder::class]);
    }
}
