<?php

namespace App\Enums;

/**
 * Источники вакансий, которые умеет собирать парсер.
 */
enum VacancySource: string
{
    case HhRu = 'hh';
    case Telegram = 'telegram';

    /**
     * Человекочитаемое название источника для морды.
     *
     * @return non-empty-string
     */
    public function label(): string
    {
        return match ($this) {
            self::HhRu => 'hh.ru',
            self::Telegram => 'Telegram',
        };
    }

    /**
     * @return array<int, string> значения для валидации фильтров
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
