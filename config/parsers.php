<?php

/**
 * Разбивает строку из .env по запятой и убирает пустые значения.
 *
 * @return array<int, string>
 */
$csv = static function (?string $value): array {
    return array_values(array_filter(
        array_map(trim(...), explode(',', (string) $value)),
        static fn (string $item): bool => $item !== '',
    ));
};

/**
 * Настройки источников вакансий.
 *
 * Значения по умолчанию подобраны так, чтобы парсер не падал
 * без конфигурации: источник просто помечается как недоступный.
 */
return [

    /*
    |--------------------------------------------------------------------------
    | HTTP
    |--------------------------------------------------------------------------
    */
    'http' => [
        'timeout' => (int) env('PARSER_HTTP_TIMEOUT', 20),
        'retries' => (int) env('PARSER_HTTP_RETRIES', 2),
        'retry_delay_ms' => (int) env('PARSER_HTTP_RETRY_DELAY', 500),
        // Задержка между запросами к одному источнику — бережём чужие серверы.
        'throttle_ms' => (int) env('PARSER_HTTP_THROTTLE', 300),
    ],

    /*
    |--------------------------------------------------------------------------
    | hh.ru (официальный API)
    |--------------------------------------------------------------------------
    |
    | Требуется токен приложения: зарегистрируйте приложение на
    | https://github.com/hh_ru/api и получите client_credentials токен.
    | Без токена источник помечается как недоступный.
    |
    */
    'hh' => [
        'enabled' => (bool) env('HH_PARSER_ENABLED', true),
        'token' => env('HH_API_TOKEN'),
        'user_agent' => env('HH_USER_AGENT', 'QaVacancyParser/1.0 (admin@example.local)'),
        // 113 — вся Россия, 1 — Москва, 2 — Санкт-Петербург.
        'area' => (int) env('HH_AREA', 113),
        'per_page' => (int) env('HH_PER_PAGE', 50),
        'max_pages' => (int) env('HH_MAX_PAGES', 2),
        // Поисковые фразы, разделённые запятой.
        'queries' => $csv(env('HH_QUERIES', 'тестировщик,QA,QA engineer,тестирование')),
    ],

    /*
    |--------------------------------------------------------------------------
    | Telegram-каналы с вакансиями
    |--------------------------------------------------------------------------
    |
    | Используются публичные превью канала (https://t.me/s/<channel>),
    | они отдают HTML без авторизации. Укажите username канала
    | без "@", через запятую.
    |
    */
    'telegram' => [
        'enabled' => (bool) env('TELEGRAM_PARSER_ENABLED', true),
        'channels' => $csv(env('TELEGRAM_CHANNELS', '')),
        // Сколько последних постов канала разбирать за один запуск.
        'max_posts' => (int) env('TELEGRAM_MAX_POSTS', 30),
        // Посты без этих маркеров считаются не вакансиями и отбрасываются.
        'keywords' => $csv(env('TELEGRAM_KEYWORDS', 'ваканси,ищем,требуется,нужен,ищем работу,отклик,qa,тестировщик')),
    ],

];
