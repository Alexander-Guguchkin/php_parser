<?php

namespace App\Providers;

use App\Services\Parsers\Contracts\VacancyParser;
use App\Services\Parsers\HhRuParser;
use App\Services\Parsers\TelegramChannelParser;
use App\Services\VacancyCollector;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Парсеры, участвующие в сборе. Новый источник добавляется
     * одной строкой после реализации VacancyParser.
     *
     * @var list<class-string<VacancyParser>>
     */
    private const array PARSERS = [
        HhRuParser::class,
        TelegramChannelParser::class,
    ];

    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(VacancyCollector::class, function (): VacancyCollector {
            /** @var array<int, VacancyParser> $parsers */
            $parsers = array_map(
                static fn (string $parser): VacancyParser => app($parser),
                self::PARSERS,
            );

            return new VacancyCollector($parsers);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
