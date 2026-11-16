<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use LogicException;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        throw new LogicException('Shared data must be seeded from the admin application. This portal owns no shared seeders.');
    }
}
