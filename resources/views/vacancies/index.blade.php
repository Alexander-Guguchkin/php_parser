@extends('layouts.app')

@section('content')
    <form method="GET" action="{{ route('vacancies.index') }}"
          class="mb-6 grid gap-3 rounded-lg border border-slate-200 bg-white p-4 sm:grid-cols-2 lg:grid-cols-3">

        <label class="block lg:col-span-2">
            <span class="mb-1 block text-xs font-medium text-slate-600">Поиск</span>
            <input type="text" name="q" value="{{ $filters['q'] ?? '' }}"
                   placeholder="QA, тестировщик, Playwright…"
                   class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:ring-1 focus:ring-slate-500 focus:outline-none">
        </label>

        <label class="block">
            <span class="mb-1 block text-xs font-medium text-slate-600">Город</span>
            <input type="text" name="city" value="{{ $filters['city'] ?? '' }}"
                   placeholder="Москва"
                   class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:ring-1 focus:ring-slate-500 focus:outline-none">
        </label>

        <label class="block">
            <span class="mb-1 block text-xs font-medium text-slate-600">Источник</span>
            <select name="source"
                    class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:ring-1 focus:ring-slate-500 focus:outline-none">
                <option value="">Все</option>
                @foreach ($sources as $source)
                    <option value="{{ $source->value }}" @selected(($filters['source'] ?? null) === $source->value)>
                        {{ $source->label() }}
                    </option>
                @endforeach
            </select>
        </label>

        <label class="block">
            <span class="mb-1 block text-xs font-medium text-slate-600">Зарплата от</span>
            <input type="number" name="salary" value="{{ $filters['salary'] ?? '' }}" min="0" step="10000"
                   class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:ring-1 focus:ring-slate-500 focus:outline-none">
        </label>

        <label class="block">
            <span class="mb-1 block text-xs font-medium text-slate-600">Формат</span>
            <select name="remote"
                    class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:ring-1 focus:ring-slate-500 focus:outline-none">
                <option value="">Любой</option>
                <option value="yes" @selected(($filters['remote'] ?? null) === 'yes')>Удалённо</option>
                <option value="no" @selected(($filters['remote'] ?? null) === 'no')>В офис</option>
            </select>
        </label>

        <label class="block">
            <span class="mb-1 block text-xs font-medium text-slate-600">Опыт</span>
            <select name="experience"
                    class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:ring-1 focus:ring-slate-500 focus:outline-none">
                <option value="">Любой</option>
                @foreach ($experienceLevels as $level)
                    <option value="{{ $level->value }}" @selected(($filters['experience'] ?? null) === $level->value)>
                        {{ $level->label() }}
                    </option>
                @endforeach
            </select>
        </label>

        <label class="block">
            <span class="mb-1 block text-xs font-medium text-slate-600">Сортировка</span>
            <select name="sort"
                    class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:ring-1 focus:ring-slate-500 focus:outline-none">
                <option value="fresh" @selected(($filters['sort'] ?? 'fresh') === 'fresh')>Сначала свежие</option>
                <option value="salary" @selected(($filters['sort'] ?? '') === 'salary')>По зарплате</option>
                <option value="title" @selected(($filters['sort'] ?? '') === 'title')>По названию</option>
            </select>
        </label>

        <div class="flex items-end gap-2 sm:col-span-2 lg:col-span-3">
            <button type="submit"
                    class="rounded-md bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-700">
                Показать
            </button>
            <a href="{{ route('vacancies.index') }}"
               class="rounded-md border border-slate-300 px-4 py-2 text-sm text-slate-700 hover:bg-slate-100">
                Сбросить
            </a>
            <span class="ml-auto self-center text-sm text-slate-500">
                Найдено: {{ $vacancies->total() }}
            </span>
        </div>
    </form>

    @if ($vacancies->isEmpty())
        <div class="rounded-lg border border-dashed border-slate-300 bg-white p-8 text-center">
            <p class="text-slate-700">Вакансий не найдено.</p>
            @if ($totalInDb === 0)
                <p class="mt-2 text-sm text-slate-500">
                    База пуста. Запустите сбор вручную:
                    <code class="rounded bg-slate-100 px-1.5 py-0.5 text-xs">php artisan vacancies:parse</code>
                </p>
            @endif
        </div>
    @else
        <ul class="space-y-3">
            @foreach ($vacancies as $vacancy)
                <li class="rounded-lg border border-slate-200 bg-white p-4">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div class="min-w-0">
                            @if ($vacancy->hasSourceUrl())
                                <a href="{{ $vacancy->url }}" target="_blank" rel="noopener"
                                   class="font-medium text-slate-900 hover:text-blue-700 hover:underline">
                                    {{ $vacancy->title }}
                                </a>
                            @else
                                <span class="font-medium text-slate-900">{{ $vacancy->title }}</span>
                                <span class="ml-2 rounded bg-slate-200 px-1.5 py-0.5 text-[10px] font-medium tracking-wide text-slate-600 uppercase">
                                    демо
                                </span>
                            @endif
                            @if ($vacancy->company)
                                <p class="mt-0.5 text-sm text-slate-600">{{ $vacancy->company }}</p>
                            @endif
                        </div>

                        @if ($salary = $vacancy->formattedSalary())
                            <span class="whitespace-nowrap rounded-md bg-emerald-50 px-2 py-1 text-sm font-medium text-emerald-800">
                                {{ $salary }}
                            </span>
                        @endif
                    </div>

                    <div class="mt-3 flex flex-wrap gap-1.5 text-xs">
                        @if ($vacancy->source instanceof \App\Enums\VacancySource)
                            <span class="rounded px-2 py-0.5 font-medium {{ $vacancy->source === \App\Enums\VacancySource::HhRu ? 'bg-red-50 text-red-700' : 'bg-sky-50 text-sky-700' }}">
                                {{ $vacancy->source->label() }}
                            </span>
                        @endif

                        @if ($vacancy->city)
                            <span class="rounded bg-slate-100 px-2 py-0.5 text-slate-700">{{ $vacancy->city }}</span>
                        @endif

                        @if ($vacancy->is_remote)
                            <span class="rounded bg-blue-50 px-2 py-0.5 text-blue-700">удалённо</span>
                        @endif

                        @if ($label = $vacancy->experienceLabel())
                            <span class="rounded bg-amber-50 px-2 py-0.5 text-amber-800">{{ $label }}</span>
                        @endif

                        @if ($vacancy->employment)
                            <span class="rounded bg-slate-100 px-2 py-0.5 text-slate-700">{{ $vacancy->employment }}</span>
                        @endif
                    </div>

                    @if ($vacancy->skills)
                        <div class="mt-2 flex flex-wrap gap-1.5">
                            @foreach (array_slice($vacancy->skills, 0, 8) as $skill)
                                <span class="rounded border border-slate-200 px-2 py-0.5 text-xs text-slate-600">
                                    {{ $skill }}
                                </span>
                            @endforeach
                        </div>
                    @endif

                    @if ($vacancy->published_at)
                        <p class="mt-3 text-xs text-slate-400">
                            Опубликовано {{ $vacancy->published_at->diffForHumans() }}
                        </p>
                    @endif
                </li>
            @endforeach
        </ul>

        <div class="mt-6">
            {{ $vacancies->links() }}
        </div>
    @endif
@endsection