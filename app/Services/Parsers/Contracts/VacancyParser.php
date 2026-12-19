<?php

namespace App\Services\Parsers\Contracts;

use App\Enums\VacancySource;
use App\Services\Parsers\Dto\ParsedVacancy;

interface VacancyParser
{
    /**
     * Источник, который разбирает эта реализация.
     */
    public function source(): VacancySource;

    /**
     * Собрать вакансии из источника.
     *
     * Реализация не сохраняет данные в БД, а только приводит их
     * к нормализованному виду.
     *
     * @return array<int, ParsedVacancy>
     */
    public function fetch(): array;

    /**
     * Доступен ли источник в текущем окружении (настроен ли ключ,
     * отвечает ли endpoint). Команда парсинга пропускает недоступные
     * источники вместо падения.
     */
    public function isAvailable(): bool;

    /**
     * Причина, по которой источник пропущен. Пустая строка,
     * если источник доступен.
     */
    public function unavailableReason(): string;
}
