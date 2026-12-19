<?php

namespace App\Services;

use App\Enums\VacancySource;
use App\Models\Vacancy;
use App\Services\Parsers\Contracts\VacancyParser;
use App\Services\Parsers\Dto\ParsedVacancy;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Сбор вакансий из всех подключённых источников и сохранение
 * в базу с дедупликацией по отпечатку.
 */
class VacancyCollector
{
    /**
     * @param  iterable<int, VacancyParser>  $parsers
     */
    public function __construct(private readonly iterable $parsers) {}

    /**
     * @param  VacancySource|null  $only  собрать только один источник
     */
    public function collect(?VacancySource $only = null): CollectResult
    {
        $skipped = [];
        $errors = [];
        $fetched = [];

        foreach ($this->parsers as $parser) {
            if ($only !== null && $parser->source() !== $only) {
                continue;
            }

            if (! $parser->isAvailable()) {
                $reason = $parser->unavailableReason();

                if ($reason !== '') {
                    $skipped[] = $reason;
                }

                continue;
            }

            try {
                foreach ($parser->fetch() as $vacancy) {
                    $fetched[$vacancy->fingerprint()] = $vacancy;
                }
            } catch (Throwable $exception) {
                $errors[] = sprintf('%s: %s', $parser::class, $exception->getMessage());
            }
        }

        $persisted = $this->persist(new Collection(array_values($fetched)));

        return new CollectResult(
            fetched: count($fetched),
            created: $persisted['created'],
            updated: $persisted['updated'],
            skipped: $skipped,
            errors: $errors,
        );
    }

    /**
     * Сохраняет новые вакансии и обновляет уже известные.
     *
     * @param  Collection<int, ParsedVacancy>  $vacancies
     * @return array{created: int, updated: int}
     */
    private function persist(Collection $vacancies): array
    {
        if ($vacancies->isEmpty()) {
            return ['created' => 0, 'updated' => 0];
        }

        // fingerprint() — метод DTO, а не свойство, поэтому pluck() здесь
        // не подходит: он вернул бы null и отключил дедупликацию.
        $fingerprints = $vacancies
            ->map(static fn (ParsedVacancy $vacancy): string => $vacancy->fingerprint())
            ->unique()
            ->values()
            ->all();

        $existingIds = Vacancy::query()
            ->whereIn('fingerprint', $fingerprints)
            ->pluck('id', 'fingerprint');

        $created = 0;
        $updated = 0;
        $now = now();

        foreach ($vacancies as $vacancy) {
            $attributes = $this->toAttributes($vacancy, $now);

            $existingId = $existingIds->get($vacancy->fingerprint());

            if ($existingId === null) {
                Vacancy::query()->create($attributes);
                $created++;

                continue;
            }

            Vacancy::query()->whereKey($existingId)->update($attributes);
            $updated++;
        }

        return ['created' => $created, 'updated' => $updated];
    }

    /**
     * @return array<string, mixed>
     */
    private function toAttributes(ParsedVacancy $vacancy, Carbon $now): array
    {
        return [
            'source' => $vacancy->source->value,
            'source_id' => $vacancy->sourceId,
            'fingerprint' => $vacancy->fingerprint(),
            'title' => $vacancy->title,
            'company' => $vacancy->company,
            'description' => $vacancy->description,
            'url' => $vacancy->url,
            'salary_min' => $vacancy->salaryMin,
            'salary_max' => $vacancy->salaryMax,
            'salary_currency' => $vacancy->salaryCurrency,
            'salary_gross' => $vacancy->salaryGross,
            'city' => $vacancy->city,
            'is_remote' => $vacancy->isRemote,
            'employment' => $vacancy->employment,
            'experience' => $vacancy->experience,
            'skills' => $vacancy->skills,
            'published_at' => $vacancy->publishedAt,
            'collected_at' => $now,
        ];
    }
}
