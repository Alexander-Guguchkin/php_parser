<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('vacancies', function (Blueprint $table) {
            $table->id();

            // Источник: hh / telegram
            $table->string('source', 32)->index();

            // Идентификатор вакансии внутри источника
            $table->string('source_id', 191)->nullable();

            // Уникальный отпечаток для дедупликации между источниками
            $table->string('fingerprint', 64)->unique();

            $table->string('title');
            $table->string('company')->nullable();
            $table->text('description')->nullable();
            $table->text('url');

            /*
             * Нормализованные копии полей для поиска.
             *
             * SQLite приводит к нижнему регистру только ASCII, поэтому
             * lower() в SQL не находит кириллицу. Регистр нормализуется
             * на стороне приложения, а запрос идёт по этим колонкам.
             */
            $table->text('search_text')->nullable();
            $table->string('city_normalized')->nullable()->index();

            $table->unsignedInteger('salary_min')->nullable();
            $table->unsignedInteger('salary_max')->nullable();
            $table->string('salary_currency', 8)->nullable();
            $table->boolean('salary_gross')->default(false);

            $table->string('city')->nullable()->index();
            $table->boolean('is_remote')->default(false);

            // Занятость и требуемый опыт
            $table->string('employment')->nullable();
            $table->string('experience')->nullable();

            // Ключевые навыки / теги
            $table->json('skills')->nullable();

            // Дата публикации в источнике и момент сбора
            $table->timestamp('published_at')->nullable()->index();
            $table->timestamp('collected_at')->index();

            $table->timestamps();

            // Составной индекс под основные фильтры морды
            $table->index(['source', 'is_remote']);
            $table->index(['salary_min', 'salary_max']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('vacancies');
    }
};
