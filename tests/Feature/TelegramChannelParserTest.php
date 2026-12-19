<?php

namespace Tests\Feature;

use App\Enums\VacancySource;
use App\Services\Parsers\TelegramChannelParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TelegramChannelParserTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Фрагмент страницы https://t.me/s/<channel> с двумя постами:
     * вакансия и обычный пост без признаков вакансии.
     */
    private function channelHtml(): string
    {
        return <<<'HTML'
            <div class="tgme_widget_message" data-post="qa_jobs/101">
                <div class="tgme_widget_message_text">
                    🔥 Вакансия: QA-инженер в студию. Требуется опыт с Playwright и SQL.
                    Зарплата от 150 000 до 250 000 ₽, удалённо.
                </div>
                <a class="tgme_widget_message_date" href="https://t.me/qa_jobs/101" datetime="2026-12-19T09:30:00+00:00">
                    <time>12:30</time>
                </a>
            </div>
            <div class="tgme_widget_message" data-post="qa_jobs/102">
                <div class="tgme_widget_message_text">
                    Просто анонс конференции, ничего не продаём.
                </div>
                <a class="tgme_widget_message_date" href="https://t.me/qa_jobs/102" datetime="2026-12-19T08:00:00+00:00">
                    <time>11:00</time>
                </a>
            </div>
            HTML;
    }

    public function test_it_reports_unavailable_without_channels(): void
    {
        config(['parsers.telegram.channels' => []]);

        $parser = app(TelegramChannelParser::class);

        $this->assertFalse($parser->isAvailable());
        $this->assertStringContainsString('TELEGRAM_CHANNELS', $parser->unavailableReason());
    }

    public function test_it_parses_vacancy_and_skips_unrelated_post(): void
    {
        config(['parsers.telegram.channels' => ['qa_jobs']]);

        Http::fake([
            't.me/s/qa_jobs' => Http::response($this->channelHtml(), 200),
        ]);

        $vacancies = app(TelegramChannelParser::class)->fetch();

        // Второй пост не проходит фильтр по ключевым словам.
        $this->assertCount(1, $vacancies);

        $vacancy = $vacancies[0];

        $this->assertSame(VacancySource::Telegram, $vacancy->source);
        $this->assertSame('qa_jobs/101', $vacancy->sourceId);
        $this->assertSame('https://t.me/qa_jobs/101', $vacancy->url);
        $this->assertTrue($vacancy->isRemote);
        $this->assertStringContainsString('QA-инженер', $vacancy->title);
        $this->assertNotNull($vacancy->publishedAt);
        $this->assertSame('2026-12-19', $vacancy->publishedAt?->toDateString());
    }

    public function test_it_extracts_salary_from_post_text(): void
    {
        config(['parsers.telegram.channels' => ['qa_jobs']]);

        Http::fake([
            't.me/s/qa_jobs' => Http::response($this->channelHtml(), 200),
        ]);

        $vacancy = app(TelegramChannelParser::class)->fetch()[0];

        $this->assertSame(150000, $vacancy->salaryMin);
        $this->assertSame(250000, $vacancy->salaryMax);
        $this->assertSame('RUB', $vacancy->salaryCurrency);
    }

    public function test_it_records_reason_on_http_error(): void
    {
        config(['parsers.telegram.channels' => ['qa_jobs']]);

        Http::fake([
            't.me/s/qa_jobs' => Http::response('', 404),
        ]);

        $parser = app(TelegramChannelParser::class);

        $this->assertSame([], $parser->fetch());
        $this->assertStringContainsString('404', $parser->unavailableReason());
    }
}
