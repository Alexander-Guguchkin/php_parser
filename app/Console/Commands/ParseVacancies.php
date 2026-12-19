<?php

namespace App\Console\Commands;

use App\Enums\VacancySource;
use App\Services\VacancyCollector;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('vacancies:parse {--source= : Собрать только один источник: hh, telegram} {--quiet-errors : Не показывать ошибки источников}')]
#[Description('Собрать вакансии тестировщика из подключённых источников и сохранить в базу')]
class ParseVacancies extends Command
{
    public function handle(VacancyCollector $collector): int
    {
        $only = $this->resolveSource();

        if ($only === null && $this->option('source') !== null) {
            $this->components->error(sprintf(
                'Неизвестный источник "%s". Доступны: %s',
                (string) $this->option('source'),
                implode(', ', array_column(VacancySource::cases(), 'value')),
            ));

            return self::FAILURE;
        }

        $this->components->info($only === null
            ? 'Собираю вакансии из всех источников…'
            : sprintf('Собираю вакансии из источника "%s"…', $only->label()));

        $result = $collector->collect($only);

        if ($result->skipped !== []) {
            foreach ($result->skipped as $reason) {
                $this->components->warn('Пропущен источник: '.$reason);
            }
        }

        if ($result->errors !== [] && ! $this->option('quiet-errors')) {
            foreach ($result->errors as $error) {
                $this->components->error($error);
            }
        }

        if ($result->isEmpty()) {
            $this->components->warn('Ни одной вакансии не получено.');

            return self::SUCCESS;
        }

        $this->components->info(sprintf(
            'Получено: %d, новых: %d, обновлено: %d',
            $result->fetched,
            $result->created,
            $result->updated,
        ));

        return self::SUCCESS;
    }

    private function resolveSource(): ?VacancySource
    {
        $value = $this->option('source');

        if ($value === null || $value === '') {
            return null;
        }

        return VacancySource::tryFrom((string) $value);
    }
}
