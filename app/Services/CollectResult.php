<?php

namespace App\Services;

/**
 * Итог одного запуска сбора вакансий.
 */
final readonly class CollectResult
{
    /**
     * @param  array<int, string>  $skipped  причины пропуска источников
     * @param  array<int, string>  $errors  ошибки при разборе источников
     */
    public function __construct(
        public int $fetched = 0,
        public int $created = 0,
        public int $updated = 0,
        public array $skipped = [],
        public array $errors = [],
    ) {}

    public function isEmpty(): bool
    {
        return $this->fetched === 0 && $this->created === 0 && $this->updated === 0;
    }
}
