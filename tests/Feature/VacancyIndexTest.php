<?php

namespace Tests\Feature;

use App\Models\Vacancy;
use Database\Seeders\VacancyDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VacancyIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_renders_empty_state_on_fresh_database(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Вакансии тестировщика')
            ->assertSee('Вакансий не найдено.');
    }

    public function test_it_lists_vacancies_with_salary_and_tags(): void
    {
        Vacancy::factory()->create([
            'title' => 'QA-инженер',
            'company' => 'ООО Ромашка',
            'city' => 'Москва',
            'salary_min' => 200000,
            'salary_max' => null,
            'salary_currency' => 'RUB',
            'is_remote' => true,
            'url' => 'https://hh.ru/vacancy/1',
        ]);

        $this->get('/')
            ->assertOk()
            ->assertSee('QA-инженер')
            ->assertSee('ООО Ромашка')
            ->assertSee('от 200 000 ₽')
            ->assertSee('Найдено: 1')
            ->assertSee('https://hh.ru/vacancy/1');
    }

    public function test_it_filters_by_search_term(): void
    {
        Vacancy::factory()->create([
            'title' => 'QA-инженер',
            'description' => 'Тестирование веб-приложений',
            'skills' => ['Playwright', 'SQL'],
        ]);
        Vacancy::factory()->create([
            'title' => 'Разработчик 1С',
            'description' => 'Поддержка учётных систем',
            'skills' => ['1С', 'SQL'],
        ]);

        $this->get('/?q=Playwright')
            ->assertOk()
            ->assertSee('QA-инженер')
            ->assertDontSee('Разработчик 1С')
            ->assertSee('Найдено: 1');

        $this->get('/?q=1С')
            ->assertOk()
            ->assertSee('Разработчик 1С')
            ->assertSee('Найдено: 1');
    }

    public function test_it_filters_by_source(): void
    {
        Vacancy::factory()->create(['source' => 'hh', 'title' => 'Вакансия с hh']);
        Vacancy::factory()->create(['source' => 'telegram', 'title' => 'Вакансия из Telegram']);

        $this->get('/?source=telegram')
            ->assertOk()
            ->assertSee('Вакансия из Telegram')
            ->assertDontSee('Вакансия с hh')
            ->assertSee('Найдено: 1');
    }

    public function test_it_filters_remote_vacancies_only(): void
    {
        Vacancy::factory()->create(['title' => 'Удалённая вакансия', 'is_remote' => true]);
        Vacancy::factory()->create(['title' => 'Офисная вакансия', 'is_remote' => false]);

        $this->get('/?remote=yes')
            ->assertOk()
            ->assertSee('Удалённая вакансия')
            ->assertDontSee('Офисная вакансия');
    }

    public function test_it_filters_by_minimum_salary(): void
    {
        Vacancy::factory()->create(['title' => 'Дорогая вакансия', 'salary_min' => 300000, 'salary_max' => 400000]);
        Vacancy::factory()->create(['title' => 'Дешёвая вакансия', 'salary_min' => 80000, 'salary_max' => 90000]);

        $this->get('/?salary=250000')
            ->assertOk()
            ->assertSee('Дорогая вакансия')
            ->assertDontSee('Дешёвая вакансия');
    }

    public function test_it_rejects_unknown_sort_option(): void
    {
        $this->get('/?sort=unknown')
            ->assertStatus(302);
    }

    public function test_it_filters_by_experience(): void
    {
        Vacancy::factory()->create(['title' => 'Для джуна', 'experience' => 'noExperience']);
        Vacancy::factory()->create(['title' => 'Для сеньора', 'experience' => 'moreThan6']);

        $this->get('/?experience=noExperience')
            ->assertOk()
            ->assertSee('Для джуна')
            ->assertDontSee('Для сеньора')
            ->assertSee('Найдено: 1');

        $this->get('/?experience=moreThan6')
            ->assertOk()
            ->assertSee('Для сеньора')
            ->assertSee('Найдено: 1');
    }

    public function test_it_rejects_unknown_experience_option(): void
    {
        $this->get('/?experience=senior')
            ->assertStatus(302);
    }

    public function test_it_shows_readable_experience_label(): void
    {
        Vacancy::factory()->create(['title' => 'Джун', 'experience' => 'noExperience']);
        Vacancy::factory()->create(['title' => 'Опытный', 'experience' => 'between1And3']);

        $this->get('/')
            ->assertOk()
            ->assertSee('без опыта')
            ->assertSee('1–3 года')
            // Сырые коды hh.ru допустимы только в value опций фильтра,
            // но не должны попадать в текст карточки вакансии.
            ->assertDontSee('>noExperience<')
            ->assertDontSee('>between1And3<');
    }

    public function test_it_shows_unknown_experience_code_as_is(): void
    {
        // Источник вернул код вне справочника — страница не должна падать.
        Vacancy::factory()->create(['title' => 'Экзотика', 'experience' => 'someNewCode']);

        $this->get('/')
            ->assertOk()
            ->assertSee('someNewCode');
    }

    public function test_it_marks_vacancy_with_its_source(): void
    {
        Vacancy::factory()->create(['title' => 'С hh', 'source' => 'hh']);
        Vacancy::factory()->create(['title' => 'Из тг', 'source' => 'telegram']);

        $this->get('/')
            ->assertOk()
            ->assertSee('hh.ru')
            ->assertSee('Telegram');
    }

    public function test_it_combines_source_and_experience_filters(): void
    {
        Vacancy::factory()->create(['title' => 'ТГ без опыта', 'source' => 'telegram', 'experience' => 'noExperience']);
        Vacancy::factory()->create(['title' => 'HH без опыта', 'source' => 'hh', 'experience' => 'noExperience']);
        Vacancy::factory()->create(['title' => 'ТГ с опытом', 'source' => 'telegram', 'experience' => 'moreThan6']);

        $this->get('/?source=telegram&experience=noExperience')
            ->assertOk()
            ->assertSee('ТГ без опыта')
            ->assertDontSee('HH без опыта')
            ->assertDontSee('ТГ с опытом')
            ->assertSee('Найдено: 1');
    }

    public function test_it_links_real_vacancy_to_its_source_page(): void
    {
        Vacancy::factory()->create([
            'title' => 'Настоящая вакансия',
            'source' => 'hh',
            'is_demo' => false,
            'url' => 'https://hh.ru/vacancy/12345678',
        ]);

        $this->get('/')
            ->assertOk()
            ->assertSee('href="https://hh.ru/vacancy/12345678"', false);
    }

    public function test_it_does_not_link_demo_vacancy_to_fabricated_url(): void
    {
        Vacancy::factory()->create([
            'title' => 'Демо-вакансия',
            'is_demo' => true,
            'url' => 'https://example.invalid/fake',
        ]);

        $this->get('/')
            ->assertOk()
            ->assertSee('Демо-вакансия')
            ->assertSee('демо')
            // Ссылки на выдуманный адрес быть не должно.
            ->assertDontSee('example.invalid')
            // Единственная ссылка в списке — «Сбросить» фильтров.
            ->assertSee('href="http://localhost:8000"', false)
            ->assertDontSee('target="_blank"');
    }

    public function test_demo_seeder_marks_records_as_demo(): void
    {
        $this->seed(VacancyDemoSeeder::class);

        $this->assertSame(0, Vacancy::query()->where('is_demo', false)->count());
        $this->assertGreaterThan(0, Vacancy::query()->where('is_demo', true)->count());
    }

    public function test_it_paginates_results(): void
    {
        Vacancy::factory()->count(20)->create();

        $this->get('/')
            ->assertOk()
            ->assertSee('Найдено: 20');

        $this->get('/?page=2')
            ->assertOk()
            ->assertSee('Найдено: 20');
    }
}
