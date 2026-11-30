<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class FreshStartSeeder extends Seeder
{
    public function run(): void
    {
        User::updateOrCreate(
            ['email' => 'admin@smartora.com'],
            [
                'company_id' => null,
                'name' => 'أنور سالم (السوبر أدمن)',
                'password' => Hash::make('password123'),
                'role' => 'super_admin',
                'phone' => '730881873',
                'status' => 'active',
            ]
        );
    }
}
