<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'Парсер вакансий тестировщика' }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-slate-50 text-slate-900 antialiased">
    <div class="mx-auto max-w-5xl px-4 py-8">
        <header class="mb-6">
            <h1 class="text-2xl font-semibold tracking-tight">Вакансии тестировщика</h1>
            <p class="mt-1 text-sm text-slate-500">
                Сбор из подключённых источников. Всего в базе:
                <span class="font-medium text-slate-700">{{ $totalInDb ?? 0 }}</span>
            </p>
        </header>

        @yield('content')
    </div>
</body>
</html>