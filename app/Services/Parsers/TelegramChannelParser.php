<?php

namespace App\Services\Parsers;

use App\Enums\VacancySource;
use App\Services\Parsers\Contracts\VacancyParser;
use App\Services\Parsers\Dto\ParsedVacancy;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Парсер вакансий из публичных Telegram-каналов.
 *
 * Читает превью канала по адресу https://t.me/s/<username>: эта
 * страница отдаётся без авторизации и содержит последние посты.
 */
class TelegramChannelParser implements VacancyParser
{
    private ?string $unavailableReason = null;

    public function source(): VacancySource
    {
        return VacancySource::Telegram;
    }

    public function isAvailable(): bool
    {
        if (! (bool) config('parsers.telegram.enabled', false)) {
            $this->unavailableReason = 'Отключён в config/parsers.php';

            return false;
        }

        if (config('parsers.telegram.channels', []) === []) {
            $this->unavailableReason = 'Не задан TELEGRAM_CHANNELS (список каналов через запятую)';

            return false;
        }

        return true;
    }

    public function unavailableReason(): string
    {
        return $this->unavailableReason ?? '';
    }

    /**
     * @return array<int, ParsedVacancy>
     */
    public function fetch(): array
    {
        /** @var array<int, string> $channels */
        $channels = config('parsers.telegram.channels', []);

        $vacancies = [];

        foreach ($channels as $channel) {
            $html = $this->downloadChannel($channel);

            if ($html === null) {
                continue;
            }

            foreach ($this->parseChannel($html, $channel) as $vacancy) {
                $vacancies[$vacancy->fingerprint()] = $vacancy;
            }

            $this->throttle();
        }

        return array_values($vacancies);
    }

    private function downloadChannel(string $channel): ?string
    {
        $url = 'https://t.me/s/'.ltrim($channel, '@');

        try {
            $response = Http::timeout((int) config('parsers.http.timeout', 20))
                ->retry(
                    times: max(0, (int) config('parsers.http.retries', 2)),
                    sleepMilliseconds: (int) config('parsers.http.retry_delay_ms', 500),
                    when: static fn (Throwable $exception): bool => true,
                    // Отдавать ответ с плохим статусом, а не бросать исключение.
                    throw: false,
                )
                ->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; QaVacancyParser/1.0)'])
                ->get($url);
        } catch (Throwable $exception) {
            $this->unavailableReason = sprintf('Канал @%s недоступен: %s', $channel, $exception->getMessage());

            return null;
        }

        if ($response->failed()) {
            $this->unavailableReason = sprintf('Канал @%s вернул HTTP %d', $channel, $response->status());

            return null;
        }

        return $response->body();
    }

    /**
     * @return array<int, ParsedVacancy>
     */
    private function parseChannel(string $html, string $channel): array
    {
        $dom = new DOMDocument;

        // Превью отдаёт невалидный с точки зрения строгого парсером HTML.
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?>'."\n".$html);
        libxml_clear_errors();

        $xpath = new DOMXPath($dom);

        // Каждое сообщение в превью канала несёт атрибут data-post вида "channel/123".
        $posts = $xpath->query('//div[@data-post]');

        if ($posts === false) {
            return [];
        }

        $vacancies = [];
        $maxPosts = max(1, (int) config('parsers.telegram.max_posts', 30));
        $seen = 0;

        foreach ($posts as $post) {
            if (! $post instanceof \DOMElement) {
                continue;
            }

            $seen++;

            if ($seen > $maxPosts) {
                break;
            }

            $dataPost = trim($post->getAttribute('data-post'));

            if ($dataPost === '') {
                continue;
            }

            $text = $this->extractText($xpath, $post);

            if ($text === '' || ! $this->looksLikeVacancy($text)) {
                continue;
            }

            $salary = $this->extractSalary($text);

            $vacancies[] = new ParsedVacancy(
                source: VacancySource::Telegram,
                sourceId: $dataPost,
                title: $this->extractTitle($text),
                company: null,
                description: $text,
                url: 'https://t.me/'.$dataPost,
                salaryMin: $salary['min'],
                salaryMax: $salary['max'],
                salaryCurrency: $salary['currency'],
                isRemote: $this->looksLikeRemote($text),
                publishedAt: $this->extractPublishedAt($xpath, $post),
            );
        }

        return $vacancies;
    }

    private function extractText(DOMXPath $xpath, \DOMElement $post): string
    {
        $textNodes = $xpath->query('.//div[contains(@class, "tgme_widget_message_text")]', $post);

        if ($textNodes === false || $textNodes->length === 0) {
            return '';
        }

        $first = $textNodes->item(0);

        if (! $first instanceof \DOMElement) {
            return '';
        }

        return trim((string) preg_replace('/\s+/u', ' ', $first->textContent));
    }

    private function extractPublishedAt(DOMXPath $xpath, \DOMElement $post): ?Carbon
    {
        $timeNodes = $xpath->query('.//a[contains(@class, "tgme_widget_message_date")]', $post);

        if ($timeNodes === false || $timeNodes->length === 0) {
            return null;
        }

        $first = $timeNodes->item(0);

        if (! $first instanceof \DOMElement) {
            return null;
        }

        $dateTime = trim($first->getAttribute('datetime'));

        if ($dateTime === '') {
            return null;
        }

        try {
            return Carbon::parse($dateTime);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * В названии поста — его первые слова до первого разделителя.
     */
    private function extractTitle(string $text): string
    {
        $parts = preg_split('/[\n—]| - |\. /u', $text, 2);

        $title = Str::of(trim($parts[0] ?? ''))->trim()->limit(120, '…');

        return $title->isEmpty() ? 'Вакансия из Telegram' : $title->toString();
    }

    /**
     * @return array{min: int|null, max: int|null, currency: string|null}
     */
    private function extractSalary(string $text): array
    {
        $numbers = [];

        // Ищем суммы вида "150 000", "150.000", "150к", "от 150000 до 250000".
        if (preg_match_all('/(\d[\d\s\x{00A0}]{2,})(?:\s*(?:–|-|—|до)\s*(\d[\d\s\x{00A0}]{2,}))?/u', $text, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $value = $this->toAmount($match[1]);

                if ($value !== null && $value >= 20000) {
                    $numbers[] = $value;
                }

                if (isset($match[2])) {
                    $second = $this->toAmount($match[2]);

                    if ($second !== null && $second >= 20000) {
                        $numbers[] = $second;
                    }
                }
            }
        }

        if ($numbers === []) {
            return ['min' => null, 'max' => null, 'currency' => null];
        }

        $currency = match (true) {
            Str::contains($text, ['$', 'usd', 'доллар']) => 'USD',
            Str::contains($text, ['€', 'eur']) => 'EUR',
            Str::contains($text, ['₸', 'тенге']) => 'KZT',
            Str::contains($text, ['₴', 'грн']) => 'UAH',
            default => 'RUB',
        };

        sort($numbers);

        return [
            'min' => $numbers[0],
            'max' => count($numbers) > 1 ? $numbers[count($numbers) - 1] : null,
            'currency' => $currency,
        ];
    }

    private function toAmount(string $raw): ?int
    {
        $digits = preg_replace('/\D/', '', $raw);

        if ($digits === '' || strlen($digits) < 5) {
            return null;
        }

        return (int) $digits;
    }

    private function looksLikeVacancy(string $text): bool
    {
        $haystack = Str::lower($text);

        /** @var array<int, string> $keywords */
        $keywords = config('parsers.telegram.keywords', []);

        foreach ($keywords as $keyword) {
            if (Str::contains($haystack, Str::lower($keyword))) {
                return true;
            }
        }

        return false;
    }

    private function looksLikeRemote(string $text): bool
    {
        return Str::contains(Str::lower($text), ['удалён', 'удален', 'удалёнк', 'remote', 'из дома', 'из офиса не']);
    }

    private function throttle(): void
    {
        $delay = (int) config('parsers.http.throttle_ms', 0);

        if ($delay > 0) {
            usleep($delay * 1000);
        }
    }
}
