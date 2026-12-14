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
        $this->call(PlanSeeder::class);

        // Never outside a developer machine: this account has a known password.
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        // Local test login: test@example.com / password (see UserFactory).
        // The test user is also a platform administrator.
        User::factory()->withWorkspace()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ])->forceFill(['is_admin' => true])->save();
    }
}
