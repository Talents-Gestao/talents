<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Frases do dia (Baralho da Metamorfose) editáveis por inquilino. Nasce com as cartas de
 * resources/data/metamorfose-quotes.json, em cada banco que roda a migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_quotes', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('number')->unique();
            $table->string('word', 60);
            $table->text('phrase');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $now = now();
        $rows = array_map(fn (array $quote) => [
            'number' => (int) $quote['number'],
            'word' => (string) $quote['word'],
            'phrase' => (string) $quote['phrase'],
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ], config('metamorfose_quotes', []));

        if ($rows !== []) {
            DB::table('daily_quotes')->insert($rows);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_quotes');
    }
};
