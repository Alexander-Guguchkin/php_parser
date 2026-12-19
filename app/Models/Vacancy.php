<?php

namespace App\Models;

use App\Enums\ExperienceLevel;
use App\Enums\VacancySource;
use Database\Factories\VacancyFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Vacancy extends Model
{
    /** @use HasFactory<VacancyFactory> */
    use HasFactory;

    /**
     * Символы валют по коду ISO 4217.
     */
    private const array CURRENCY_SYMBOLS = [
        'RUB' => '₽',
        'USD' => '$',
        'EUR' => '€',
        'KZT' => '₸',
        'UAH' => '₴',
        'BYN' => 'Br',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'source',
        'source_id',
        'fingerprint',
        'title',
        'company',
        'description',
        'url',
        'search_text',
        'city_normalized',
        'salary_min',
        'salary_max',
        'salary_currency',
        'salary_gross',
        'city',
        'is_remote',
        'is_demo',
        'employment',
        'experience',
        'skills',
        'published_at',
        'collected_at',
    ];

    protected static function boot(): void
    {
        parent::boot();

        static::saving(function (self $vacancy): void {
            $vacancy->city_normalized = self::normalize($vacancy->city);
            $vacancy->search_text = self::normalize(implode(' ', array_filter([
                $vacancy->title,
                $vacancy->company,
                $vacancy->city,
                $vacancy->description,
                implode(' ', $vacancy->skills ?? []),
            ])));
        });
    }

    /**
     * Приводит текст к нижнему регистру и сжимает пробелы.
     */
    private static function normalize(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        return Str::of(mb_strtolower($value, 'UTF-8'))
            ->replaceMatches('/[\h\p{Z}]+/u', ' ')
            ->trim()
            ->toString();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source' => VacancySource::class,
            'salary_min' => 'integer',
            'salary_max' => 'integer',
            'salary_gross' => 'boolean',
            'is_remote' => 'boolean',
            'is_demo' => 'boolean',
            'skills' => 'array',
            'published_at' => 'datetime',
            'collected_at' => 'datetime',
        ];
    }

    /**
     * Фильтр по подстроке в названии, компании, городе или описании.
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $normalized = self::normalize($term);

        if ($normalized === null) {
            return $query;
        }

        return $query->where('search_text', 'like', '%'.$normalized.'%');
    }

    /**
     * Фильтр по источнику.
     */
    public function scopeSourceIs(Builder $query, VacancySource|string|null $source): Builder
    {
        if ($source instanceof VacancySource) {
            return $query->where('source', $source->value);
        }

        if (is_string($source) && $source !== '' && VacancySource::tryFrom($source) !== null) {
            return $query->where('source', $source);
        }

        return $query;
    }

    /**
     * Только удалённые (false — только офисные) вакансии.
     */
    public function scopeRemoteOnly(Builder $query, bool $remote): Builder
    {
        return $query->where('is_remote', $remote);
    }

    /**
     * Фильтр по требуемому опыту.
     */
    public function scopeExperienceIs(Builder $query, ExperienceLevel|string|null $experience): Builder
    {
        $level = ExperienceLevel::tryFromValue($experience);

        if ($level === null) {
            return $query;
        }

        return $query->where('experience', $level->value);
    }

    /**
     * Фильтр по городу (частичное совпадение).
     */
    public function scopeCityIs(Builder $query, ?string $city): Builder
    {
        $normalized = self::normalize($city);

        if ($normalized === null) {
            return $query;
        }

        return $query->where('city_normalized', 'like', '%'.$normalized.'%');
    }

    /**
     * Вакансии, чей зарплатный диапазон пересекается с указанным минимумом.
     */
    public function scopeSalaryAtLeast(Builder $query, ?int $amount): Builder
    {
        if ($amount === null || $amount <= 0) {
            return $query;
        }

        // Диапазон пересекается с [amount, +∞), если верхняя граница не ниже
        // amount либо она неизвестна, а нижняя — не ниже amount.
        return $query
            ->where(function (Builder $inner) use ($amount): void {
                $inner->where('salary_max', '>=', $amount);
            })
            ->orWhere(function (Builder $inner) use ($amount): void {
                $inner->whereNull('salary_max')
                    ->where('salary_min', '>=', $amount);
            });
    }

    /**
     * Сортировка списка.
     */
    public function scopeOrderByFreshness(Builder $query, string $sort): Builder
    {
        return match ($sort) {
            'salary' => $query->orderByRaw('coalesce(salary_max, salary_min, 0) desc')->latest('collected_at'),
            'title' => $query->orderBy('title'),
            default => $query->orderByRaw('coalesce(published_at, collected_at) desc'),
        };
    }

    /**
     * Ведёт ли вакансия на настоящую страницу в источнике.
     *
     * У демо-данных адреса выдуманы, поэтому ссылку для них отдавать нельзя.
     */
    public function hasSourceUrl(): bool
    {
        return ! $this->is_demo && $this->url !== '' && str_starts_with($this->url, 'http');
    }

    /**
     * Короткая метка требуемого опыта для бейджа.
     *
     * Источник может вернуть код вне справочника — тогда показываем
     * его как есть, а не роняем страницу.
     */
    public function experienceLabel(): ?string
    {
        $level = ExperienceLevel::tryFromValue($this->experience);

        if ($level !== null) {
            return $level->shortLabel();
        }

        $raw = is_string($this->experience) ? trim($this->experience) : '';

        return $raw === '' ? null : $raw;
    }

    /**
     * Человекочитаемая зарплата: "от 200 000 до 300 000 ₽" или null.
     */
    public function formattedSalary(): ?string
    {
        if ($this->salary_min === null && $this->salary_max === null) {
            return null;
        }

        $symbol = self::CURRENCY_SYMBOLS[$this->salary_currency] ?? (string) $this->salary_currency;

        $format = static fn (int $value): string => number_format($value, 0, '.', ' ');

        $text = match (true) {
            $this->salary_min !== null && $this->salary_max !== null => 'от '.$format($this->salary_min).' до '.$format($this->salary_max),
            $this->salary_min !== null => 'от '.$format($this->salary_min),
            default => 'до '.$format((int) $this->salary_max),
        };

        return $text.' '.$symbol.($this->salary_gross ? ' до вычета налогов' : '');
    }
}
