<?php

namespace Tests\Feature;

use App\Enums\VacancySource;
use App\Models\Vacancy;
use App\Services\Parsers\Contracts\VacancyParser;
use App\Services\Parsers\Dto\ParsedVacancy;
use App\Services\VacancyCollector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VacancyCollectorTest extends TestCase
{
    use RefreshDatabase;

    private function vacancy(string $sourceId, string $title = 'QA-инженер'): ParsedVacancy
    {
        return new ParsedVacancy(
            source: VacancySource::HhRu,
            sourceId: $sourceId,
            title: $title,
            company: 'ООО Ромашка',
            description: 'Тестирование веб-приложений',
            url: 'https://hh.ru/vacancy/'.$sourceId,
            salaryMin: 200000,
            salaryCurrency: 'RUB',
            city: 'Москва',
        );
    }

    /**
     * @param  array<int, ParsedVacancy>  $vacancies
     */
    private function parserStub(array $vacancies, VacancySource $source = VacancySource::HhRu): VacancyParser
    {
        return new class($vacancies, $source) implements VacancyParser
        {
            /**
             * @param  array<int, ParsedVacancy>  $vacancies
             */
            public function __construct(
                private readonly array $vacancies,
                private readonly VacancySource $source,
            ) {}

            public function source(): VacancySource
            {
                return $this->source;
            }

            public function fetch(): array
            {
                return $this->vacancies;
            }

            public function isAvailable(): bool
            {
                return true;
            }

            public function unavailableReason(): string
            {
                return '';
            }
        };
    }

    public function test_it_creates_vacancies_from_parser(): void
    {
        $collector = new VacancyCollector([$this->parserStub([
            $this->vacancy('111'),
            $this->vacancy('222', 'Тестировщик ПО'),
        ])]);

        $result = $collector->collect();

        $this->assertSame(2, $result->fetched);
        $this->assertSame(2, $result->created);
        $this->assertSame(0, $result->updated);
        $this->assertSame(2, Vacancy::query()->count());
    }

    public function test_second_run_updates_instead_of_duplicating(): void
    {
        $collector = new VacancyCollector([$this->parserStub([$this->vacancy('111')])]);

        $collector->collect();
        $result = $collector->collect();

        $this->assertSame(1, Vacancy::query()->count());
        $this->assertSame(0, $result->created);
        $this->assertSame(1, $result->updated);
    }

    public function test_it_deduplicates_same_id_inside_single_run(): void
    {
        // Одна вакансия пришла дважды — например, под разными поисковыми фразами.
        $collector = new VacancyCollector([$this->parserStub([
            $this->vacancy('111'),
            $this->vacancy('111'),
        ])]);

        $result = $collector->collect();

        $this->assertSame(1, $result->fetched);
        $this->assertSame(1, Vacancy::query()->count());
    }

    public function test_it_skips_unavailable_parser_and_reports_reason(): void
    {
        $unavailable = new class implements VacancyParser
        {
            public function source(): VacancySource
            {
                return VacancySource::Telegram;
            }

            public function fetch(): array
            {
                return [];
            }

            public function isAvailable(): bool
            {
                return false;
            }

            public function unavailableReason(): string
            {
                return 'Не задан TELEGRAM_CHANNELS';
            }
        };

        $result = (new VacancyCollector([
            $this->parserStub([$this->vacancy('111')]),
            $unavailable,
        ]))->collect();

        $this->assertSame(1, $result->created);
        $this->assertSame(['Не задан TELEGRAM_CHANNELS'], $result->skipped);
    }

    public function test_it_collects_errors_without_stopping_other_sources(): void
    {
        $broken = new class implements VacancyParser
        {
            public function source(): VacancySource
            {
                return VacancySource::Telegram;
            }

            public function fetch(): array
            {
                throw new \RuntimeException('Канал недоступен');
            }

            public function isAvailable(): bool
            {
                return true;
            }

            public function unavailableReason(): string
            {
                return '';
            }
        };

        $result = (new VacancyCollector([
            $this->parserStub([$this->vacancy('111')]),
            $broken,
        ]))->collect();

        $this->assertSame(1, $result->created);
        $this->assertCount(1, $result->errors);
        $this->assertStringContainsString('Канал недоступен', $result->errors[0]);
    }

    public function test_it_collects_only_requested_source(): void
    {
        $telegramParser = $this->parserStub(
            [new ParsedVacancy(
                source: VacancySource::Telegram,
                sourceId: 'qa_jobs/101',
                title: 'Вакансия из Telegram',
                company: null,
                description: 'Текст поста',
                url: 'https://t.me/qa_jobs/101',
            )],
            VacancySource::Telegram,
        );

        $result = (new VacancyCollector([
            $this->parserStub([$this->vacancy('111')]),
            $telegramParser,
        ]))->collect(VacancySource::Telegram);

        $this->assertSame(1, $result->created);
        $this->assertSame('telegram', Vacancy::query()->sole()->source->value);
    }

    public function test_it_persists_normalized_search_columns(): void
    {
        $collector = new VacancyCollector([$this->parserStub([$this->vacancy('111')])]);

        $collector->collect();

        $vacancy = Vacancy::query()->sole();

        $this->assertSame('москва', $vacancy->city_normalized);
        $this->assertStringContainsString('qa-инженер', (string) $vacancy->search_text);

        // Поиск по кириллице должен работать, несмотря на ограничения lower() в SQLite.
        $this->assertSame(1, Vacancy::query()->search('Инженер')->count());
        $this->assertSame(1, Vacancy::query()->cityIs('москва')->count());
    }
}
