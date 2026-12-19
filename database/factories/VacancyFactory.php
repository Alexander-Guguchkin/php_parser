<?php

namespace Database\Factories;

use App\Enums\ExperienceLevel;
use App\Enums\VacancySource;
use App\Models\Vacancy;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Vacancy>
 */
class VacancyFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = fake()->randomElement([
            'QA-инженер',
            'Тестировщик ПО',
            'Инженер по тестированию (QA)',
            'Автоматизатор тестирования',
            'QA Engineer',
        ]);

        // Источник выбирается один раз, чтобы url и source не рассогласовывались.
        $source = fake()->randomElement(VacancySource::cases());

        return [
            'source' => $source,
            'source_id' => (string) fake()->numberBetween(100000, 999999),
            'fingerprint' => (string) Str::uuid(),
            'title' => $title,
            'company' => fake()->company(),
            'description' => fake()->paragraphs(2, true),
            // Адрес виден только в демо-режиме и ведёт на заглушку,
            // а не на выдуманный домен, который выглядит как настоящий.
            'url' => $this->demoUrl($source),
            'salary_min' => fake()->numberBetween(80000, 200000),
            'salary_max' => null,
            'salary_currency' => 'RUB',
            'salary_gross' => false,
            'city' => fake()->randomElement(['Москва', 'Санкт-Петербург', 'Казань', 'Новосибирск']),
            'is_remote' => fake()->boolean(),
            'employment' => 'full',
            'experience' => fake()->randomElement(ExperienceLevel::values()),
            'skills' => fake()->randomElements(['Selenium', 'Playwright', 'Postman', 'SQL', 'Python'], 3),
            'published_at' => fake()->dateTimeBetween('-1 week'),
            'collected_at' => now(),
        ];
    }

    /**
     * Ссылка на локальную страницу-заглушку вместо выдуманного внешнего адреса.
     */
    private function demoUrl(VacancySource $source): string
    {
        return '/demo-vacancy?source='.$source->value;
    }

    /**
     * Вакансия с удалённым форматом работы.
     */
    public function remote(): static
    {
        return $this->state(fn (array $attributes): array => ['is_remote' => true]);
    }

    /**
     * Пометить вакансию как демо-данные.
     */
    public function demo(): static
    {
        return $this->state(fn (array $attributes): array => ['is_demo' => true]);
    }
}
