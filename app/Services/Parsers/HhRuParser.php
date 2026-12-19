<?php

namespace App\Services\Parsers;

use App\Enums\VacancySource;
use App\Services\Parsers\Contracts\VacancyParser;
use App\Services\Parsers\Dto\ParsedVacancy;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Парсер вакансий через официальный API hh.ru.
 *
 * Требует токен приложения (HH_API_TOKEN). Без него источник
 * считается недоступным и пропускается.
 */
class HhRuParser implements VacancyParser
{
    private const string ENDPOINT = 'https://api.hh.ru/vacancies';

    private ?string $unavailableReason = null;

    public function source(): VacancySource
    {
        return VacancySource::HhRu;
    }

    public function isAvailable(): bool
    {
        if (! (bool) config('parsers.hh.enabled', false)) {
            $this->unavailableReason = 'Отключён в config/parsers.php';

            return false;
        }

        if (blank(config('parsers.hh.token'))) {
            $this->unavailableReason = 'Не задан HH_API_TOKEN (нужен токен приложения hh.ru)';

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
        /** @var array<int, string> $queries */
        $queries = config('parsers.hh.queries', []);

        $vacancies = [];

        foreach ($queries as $query) {
            foreach ($this->fetchByQuery($query) as $vacancy) {
                // Одна вакансия может подойти под несколько поисковых фраз.
                $vacancies[$vacancy->fingerprint()] = $vacancy;
            }
        }

        return array_values($vacancies);
    }

    /**
     * @return array<int, ParsedVacancy>
     */
    private function fetchByQuery(string $query): array
    {
        $perPage = max(10, min(100, (int) config('parsers.hh.per_page', 50)));
        $maxPages = max(1, (int) config('parsers.hh.max_pages', 1));

        $vacancies = [];

        for ($page = 0; $page < $maxPages; $page++) {
            $response = $this->request()->get(self::ENDPOINT, [
                'text' => $query,
                'per_page' => $perPage,
                'page' => $page,
                'area' => (int) config('parsers.hh.area', 113),
            ]);

            if ($response->failed()) {
                $this->unavailableReason = sprintf(
                    'hh.ru вернул %d для фразы "%s"',
                    $response->status(),
                    $query,
                );

                break;
            }

            $payload = $response->json();
            $items = $payload['items'] ?? [];

            if (! is_array($items) || $items === []) {
                break;
            }

            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }

                $vacancy = $this->mapItem($item);

                if ($vacancy !== null) {
                    $vacancies[$vacancy->fingerprint()] = $vacancy;
                }
            }

            $pages = (int) ($payload['pages'] ?? 1);

            if ($page + 1 >= min($pages, $maxPages)) {
                break;
            }

            $this->throttle();
        }

        return array_values($vacancies);
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl('https://api.hh.ru')
            ->asForm()
            ->timeout((int) config('parsers.http.timeout', 20))
            ->retry(
                times: max(0, (int) config('parsers.http.retries', 2)),
                sleepMilliseconds: (int) config('parsers.http.retry_delay_ms', 500),
                when: static fn (Throwable $exception): bool => true,
                // Отдавать ответ с плохим статусом, а не бросать исключение:
                // парсер сам решает, считать ли источник недоступным.
                throw: false,
            )
            ->withHeaders([
                'User-Agent' => config('parsers.hh.user_agent'),
                'Accept' => 'application/json',
            ])
            ->withToken((string) config('parsers.hh.token'));
    }

    private function throttle(): void
    {
        $delay = (int) config('parsers.http.throttle_ms', 0);

        if ($delay > 0) {
            usleep($delay * 1000);
        }
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function mapItem(array $item): ?ParsedVacancy
    {
        $url = (string) ($item['alternate_url'] ?? '');

        if ($url === '') {
            return null;
        }

        $title = trim((string) ($item['name'] ?? ''));

        if ($title === '') {
            return null;
        }

        $salary = is_array($item['salary'] ?? null) ? $item['salary'] : [];

        return new ParsedVacancy(
            source: VacancySource::HhRu,
            sourceId: isset($item['id']) ? (string) $item['id'] : null,
            title: $title,
            company: $this->companyName($item),
            description: $this->cleanText($this->buildDescription($item)),
            url: $url,
            salaryMin: $this->salaryBound($salary, 'from'),
            salaryMax: $this->salaryBound($salary, 'to'),
            salaryCurrency: $this->salaryCurrency($salary),
            salaryGross: (bool) ($salary['gross'] ?? false),
            city: $this->cityName($item),
            isRemote: $this->isRemote($item),
            employment: $this->nestedString($item, 'employment', 'name'),
            experience: $this->nestedString($item, 'experience', 'name'),
            skills: $this->skillNames($item),
            publishedAt: $this->publishedAt($item),
        );
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function companyName(array $item): ?string
    {
        $employer = $item['employer'] ?? null;

        if (! is_array($employer)) {
            return null;
        }

        $name = trim((string) ($employer['name'] ?? ''));

        return $name === '' ? null : $name;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function cityName(array $item): ?string
    {
        $address = $item['address'] ?? null;

        if (! is_array($address)) {
            return null;
        }

        // У удалённых вакансий города может не быть.
        $city = trim((string) ($address['city'] ?? ''));

        return $city === '' ? null : $city;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function isRemote(array $item): bool
    {
        $schedule = $item['schedule'] ?? null;

        if (is_array($schedule) && ($schedule['remote'] ?? false)) {
            return true;
        }

        return Str::contains(Str::lower((string) ($item['name'] ?? '')), ['удалён', 'удален', 'remote']);
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function buildDescription(array $item): string
    {
        $parts = [];

        $snippet = $item['snippet'] ?? null;

        if (is_array($snippet)) {
            foreach (['requirement', 'responsibility'] as $key) {
                if (! empty($snippet[$key])) {
                    $parts[] = (string) $snippet[$key];
                }
            }
        }

        if (! empty($item['description'])) {
            $parts[] = (string) $item['description'];
        }

        return implode("\n\n", $parts);
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<int, string>|null
     */
    private function skillNames(array $item): ?array
    {
        $skills = $item['key_skills'] ?? null;

        if (! is_array($skills) || $skills === []) {
            return null;
        }

        $names = [];

        foreach ($skills as $skill) {
            if (is_array($skill) && ! empty($skill['name'])) {
                $names[] = (string) $skill['name'];
            }
        }

        return $names === [] ? null : $names;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function publishedAt(array $item): ?Carbon
    {
        $value = $item['published_at'] ?? null;

        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $salary
     */
    private function salaryBound(array $salary, string $key): ?int
    {
        $value = $salary[$key] ?? null;

        if ($value === null || $value === false || ! is_numeric($value)) {
            return null;
        }

        return (int) $value;
    }

    /**
     * @param  array<string, mixed>  $salary
     */
    private function salaryCurrency(array $salary): ?string
    {
        $currency = $salary['currency'] ?? null;

        if (! is_string($currency) || $currency === '') {
            return null;
        }

        return $currency;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function nestedString(array $item, string $key, string $nestedKey): ?string
    {
        $nested = $item[$key] ?? null;

        if (! is_array($nested)) {
            return null;
        }

        $value = trim((string) ($nested[$nestedKey] ?? ''));

        return $value === '' ? null : $value;
    }

    /**
     * Убирает HTML-разметку и лишние пробелы из описания.
     */
    private function cleanText(?string $text): ?string
    {
        if ($text === null || trim($text) === '') {
            return null;
        }

        $clean = html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</li>'], "\n", $text)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $clean = Str::of($clean)->replaceMatches('/[ \t]+/', ' ')->trim();

        return $clean->isEmpty() ? null : $clean->limit(20000, '…')->toString();
    }
}
