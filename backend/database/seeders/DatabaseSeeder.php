<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Producto usado por el dashboard de demostración.
        // firstOrCreate mantiene el stock si el contenedor se reinicia.
        Product::firstOrCreate(
            ['id' => 1],
            [
                'name' => 'Camisa Laravel',
                'price' => 25.00,
                'stock' => 50,
            ]
        );

        // Usuario de demo para acceder al dashboard.
        User::updateOrCreate(
            ['email' => config('app.demo_user_email')],
            [
                'name' => 'Demo User',
                'password' => Hash::make(config('app.demo_user_password')),
            ]
        );
    }
}
