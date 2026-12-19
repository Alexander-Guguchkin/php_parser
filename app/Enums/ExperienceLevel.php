<?php

namespace App\Enums;

/**
 * Требуемый опыт работы.
 *
 * Коды совпадают со справочником experience из api.hh.ru/dictionaries,
 * поэтому значения хранятся в БД как есть и не требуют маппинга.
 */
enum ExperienceLevel: string
{
    case NoExperience = 'noExperience';
    case Between1And3 = 'between1And3';
    case Between3And6 = 'between3And6';
    case MoreThan6 = 'moreThan6';

    /**
     * Человекочитаемое название для морды.
     *
     * @return non-empty-string
     */
    public function label(): string
    {
        return match ($this) {
            self::NoExperience => 'Без опыта',
            self::Between1And3 => 'От 1 года до 3 лет',
            self::Between3And6 => 'От 3 до 6 лет',
            self::MoreThan6 => 'Более 6 лет',
        };
    }

    /**
     * Короткая метка для бейджа в списке.
     *
     * @return non-empty-string
     */
    public function shortLabel(): string
    {
        return match ($this) {
            self::NoExperience => 'без опыта',
            self::Between1And3 => '1–3 года',
            self::Between3And6 => '3–6 лет',
            self::MoreThan6 => 'более 6 лет',
        };
    }

    /**
     * Значение из БД как enum, если код известен.
     *
     * Источники могут вернуть код, которого нет в справочнике,
     * поэтому возвращает null вместо исключения.
     */
    public static function tryFromValue(mixed $value): ?self
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        return self::tryFrom($value);
    }

    /**
     * @return array<int, string> значения для валидации фильтров
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
