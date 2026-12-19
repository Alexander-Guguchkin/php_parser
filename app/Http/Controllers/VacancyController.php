<?php

namespace App\Http\Controllers;

use App\Enums\ExperienceLevel;
use App\Enums\VacancySource;
use App\Models\Vacancy;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class VacancyController extends Controller
{
    /**
     * Список вакансий с фильтрами.
     */
    public function __invoke(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'source' => ['nullable', 'string', 'in:'.implode(',', VacancySource::values())],
            'city' => ['nullable', 'string', 'max:120'],
            'salary' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'remote' => ['nullable', 'string', 'in:yes,no'],
            'experience' => ['nullable', 'string', 'in:'.implode(',', ExperienceLevel::values())],
            'sort' => ['nullable', 'string', 'in:fresh,salary,title'],
        ]);

        $query = Vacancy::query()
            ->search($filters['q'] ?? null)
            ->sourceIs($filters['source'] ?? null)
            ->cityIs($filters['city'] ?? null)
            ->experienceIs($filters['experience'] ?? null)
            ->salaryAtLeast(isset($filters['salary']) ? (int) $filters['salary'] : null)
            ->when(($filters['remote'] ?? null) === 'yes', fn ($query) => $query->remoteOnly(true))
            ->when(($filters['remote'] ?? null) === 'no', fn ($query) => $query->remoteOnly(false))
            ->orderByFreshness($filters['sort'] ?? 'fresh');

        /** @var LengthAwarePaginator<int, Vacancy> $vacancies */
        $vacancies = $query->paginate()->withQueryString();

        return view('vacancies.index', [
            'vacancies' => $vacancies,
            'filters' => $filters,
            'sources' => VacancySource::cases(),
            'experienceLevels' => ExperienceLevel::cases(),
            'totalInDb' => Vacancy::query()->count(),
        ]);
    }
}
