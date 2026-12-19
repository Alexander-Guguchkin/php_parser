<?php

namespace Database\Seeders;

use App\Models\Vacancy;
use Illuminate\Database\Seeder;

/**
 * Демо-данные для проверки морды без обращения к внешним источникам.
 *
 * Запуск: php artisan db:seed --class=VacancyDemoSeeder
 */
class VacancyDemoSeeder extends Seeder
{
    public function run(): void
    {
        Vacancy::factory()->demo()->count(30)->create();
        Vacancy::factory()->demo()->remote()->count(10)->create();
    }
}
