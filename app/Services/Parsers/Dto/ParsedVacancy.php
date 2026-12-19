<?php

namespace App\Services\Parsers\Dto;

use App\Enums\VacancySource;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Нормализованная вакансия, пришедшая из любого источника.
 *
 * Парсеры обязаны приводить данные к этому виду, а сохранением
 * и дедупликацией занимается VacancyCollector.
 */
final readonly class ParsedVacancy
{
    /**
     * @param  array<int, string>|null  $skills
     */
    public function __construct(
        public VacancySource $source,
        public ?string $sourceId,
        public string $title,
        public ?string $company,
        public ?string $description,
        public string $url,
        public ?int $salaryMin = null,
        public ?int $salaryMax = null,
        public ?string $salaryCurrency = null,
        public bool $salaryGross = false,
        public ?string $city = null,
        public bool $isRemote = false,
        public ?string $employment = null,
        public ?string $experience = null,
        public ?array $skills = null,
        public ?Carbon $publishedAt = null,
    ) {}

    /**
     * Отпечаток для дедупликации.
     *
     * Приоритет у идентификатору источника: он стабилен между запусками.
     * Если его нет (например, выгрузка из Telegram), отпечаток считается
     * по связке «источник + название + компания + город», чтобы не
     * плодить дубликаты одного и того же объявления.
     */
    public function fingerprint(): string
    {
        if ($this->sourceId !== null && $this->sourceId !== '') {
            $raw = $this->source->value.':id:'.$this->sourceId;
        } else {
            $raw = $this->source->value.':'.implode('|', [
                $this->normalize($this->title),
                $this->normalize($this->company),
                $this->normalize($this->city),
            ]);
        }

        return hash('sha256', $raw);
    }

    /**
     * @return non-empty-string
     */
    private function normalize(?string $value): string
    {
        return Str::of((string) $value)->lower()->trim()->replaceMatches('/\s+/u', ' ')->toString();
    }
}
