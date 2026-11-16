<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        Model::unguard();

        $this->call([
            AdministratorSeeder::class,
            ExpressTableSeeder::class,
            SystemTableSeeder::class,
            ShortRegionTableSeeder::class,
        ]);
    }
}
