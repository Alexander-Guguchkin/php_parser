<?php

namespace Tests\Feature;

use App\Enums\VacancySource;
use App\Services\Parsers\HhRuParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HhRuParserTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Ответ hh.ru в той структуре, которую отдаёт /vacancies.
     *
     * @return array<string, mixed>
     */
    private function hhResponse(): array
    {
        return [
            'items' => [
                [
                    'id' => '12345678',
                    'name' => 'QA-инженер',
                    'alternate_url' => 'https://hh.ru/vacancy/12345678',
                    'published_at' => '2026-12-19T10:00:00+0300',
                    'salary' => [
                        'id' => 'RUB-200000-',
                        'amount' => null,
                        'currency' => 'RUB',
                        // from/to — границы вилки оклада: number или null.
                        'from' => 200000,
                        'to' => null,
                        'gross' => true,
                        'frequency' => 'PER_MONTH',
                    ],
                    'address' => ['city' => 'Москва'],
                    'employer' => ['id' => '1', 'name' => 'ООО Ромашка'],
                    'schedule' => ['id' => 'remote', 'name' => 'Удалённая работа', 'remote' => true],
                    'employment' => ['id' => 'full', 'name' => 'Полная занятость'],
                    'experience' => ['id' => 'between1And3', 'name' => 'От 1 года до 3 лет'],
                    'snippet' => [
                        'requirement' => 'Опыт тестирования от 1 года',
                        'responsibility' => 'Тестирование веб-приложений',
                    ],
                    'description' => '<p>Мы ищем QA-инженера в команду.</p>',
                    'key_skills' => [
                        ['id' => '1', 'name' => 'SQL'],
                        ['id' => '2', 'name' => 'Postman'],
                    ],
                    'type' => ['id' => 'open', 'name' => 'Открытая'],
                ],
            ],
            'found' => 1,
            'pages' => 1,
            'page' => 0,
            'per_page' => 50,
        ];
    }

    public function test_it_reports_unavailable_without_token(): void
    {
        config(['parsers.hh.token' => null]);

        $parser = app(HhRuParser::class);

        $this->assertFalse($parser->isAvailable());
        $this->assertStringContainsString('HH_API_TOKEN', $parser->unavailableReason());
    }

    public function test_it_maps_hh_response_to_normalized_vacancy(): void
    {
        config(['parsers.hh.token' => 'test-token']);

        Http::fake([
            'api.hh.ru/vacancies*' => Http::response($this->hhResponse(), 200),
        ]);

        $vacancies = app(HhRuParser::class)->fetch();

        $this->assertCount(1, $vacancies);

        $vacancy = $vacancies[0];

        $this->assertSame(VacancySource::HhRu, $vacancy->source);
        $this->assertSame('12345678', $vacancy->sourceId);
        $this->assertSame('QA-инженер', $vacancy->title);
        $this->assertSame('ООО Ромашка', $vacancy->company);
        $this->assertSame('https://hh.ru/vacancy/12345678', $vacancy->url);
        $this->assertSame(200000, $vacancy->salaryMin);
        $this->assertNull($vacancy->salaryMax);
        $this->assertSame('RUB', $vacancy->salaryCurrency);
        $this->assertTrue($vacancy->salaryGross);
        $this->assertSame('Москва', $vacancy->city);
        $this->assertTrue($vacancy->isRemote);
        $this->assertSame('Полная занятость', $vacancy->employment);
        $this->assertSame('От 1 года до 3 лет', $vacancy->experience);
        $this->assertSame(['SQL', 'Postman'], $vacancy->skills);
        $this->assertNotNull($vacancy->publishedAt);

        // Описание должно приходить текстом без HTML-разметки.
        $this->assertStringContainsString('Мы ищем QA-инженера в команду.', (string) $vacancy->description);
        $this->assertStringNotContainsString('<p>', (string) $vacancy->description);
        $this->assertStringContainsString('Опыт тестирования от 1 года', (string) $vacancy->description);
    }

    public function test_fingerprint_is_stable_for_same_id(): void
    {
        config(['parsers.hh.token' => 'test-token']);

        Http::fake([
            'api.hh.ru/vacancies*' => Http::response($this->hhResponse(), 200),
        ]);

        $first = app(HhRuParser::class)->fetch()[0]->fingerprint();
        $second = app(HhRuParser::class)->fetch()[0]->fingerprint();

        $this->assertSame($first, $second);
        $this->assertSame(hash('sha256', 'hh:id:12345678'), $first);
    }

    public function test_it_deduplicates_vacancies_matching_several_queries(): void
    {
        config([
            'parsers.hh.token' => 'test-token',
            'parsers.hh.queries' => ['тестировщик', 'QA'],
        ]);

        Http::fake([
            'api.hh.ru/vacancies*' => Http::response($this->hhResponse(), 200),
        ]);

        // Одна и та же вакансия подходит под обе фразы — она должна вернуться один раз.
        $this->assertCount(1, app(HhRuParser::class)->fetch());
    }

    public function test_it_stops_on_http_error_and_records_reason(): void
    {
        config(['parsers.hh.token' => 'test-token']);

        Http::fake([
            'api.hh.ru/vacancies*' => Http::response(['errors' => [['type' => 'forbidden']]], 403),
        ]);

        $parser = app(HhRuParser::class);

        $this->assertSame([], $parser->fetch());
        $this->assertStringContainsString('403', $parser->unavailableReason());
    }
}
