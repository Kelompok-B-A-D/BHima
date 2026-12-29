<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dashboard_budgets', function (Blueprint $table) {
            $table->string('record_key', 80)->primary();
            $table->string('title', 200);
            $table->string('title_key', 64);
            $table->unsignedSmallInteger('year');
            $table->decimal('allocation', 14, 2);
            $table->decimal('realized', 14, 2);
            $table->timestamps();
            $table->unique(['year', 'title_key'], 'dashboard_budgets_year_title_key_unique');
        });

        DB::transaction(function () {
            DB::table('dashboard_records')
                ->where('collection', 'budgets')
                ->orderBy('id')
                ->get()
                ->each(function ($record) {
                    $payload = json_decode($record->payload, true, 512, JSON_THROW_ON_ERROR);
                    $title = trim((string) $payload['title']);
                    $normalizedTitle = Str::lower(preg_replace('/\s+/', ' ', $title) ?? '');

                    DB::table('dashboard_budgets')->insert([
                        'record_key' => $record->record_key,
                        'title' => $title,
                        'title_key' => hash('sha256', $normalizedTitle),
                        'year' => $payload['year'],
                        'allocation' => $payload['allocation'],
                        'realized' => $payload['realized'],
                        'created_at' => $record->created_at,
                        'updated_at' => $record->updated_at,
                    ]);
                });

            DB::table('dashboard_records')->where('collection', 'budgets')->delete();
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            DB::table('dashboard_budgets')
                ->orderBy('record_key')
                ->get()
                ->each(function ($budget) {
                    $payload = [
                        'id' => $budget->record_key,
                        'title' => $budget->title,
                        'year' => (int) $budget->year,
                        'allocation' => 0 + $budget->allocation,
                        'realized' => 0 + $budget->realized,
                        'updated' => substr($budget->updated_at, 0, 10),
                    ];

                    DB::table('dashboard_records')->updateOrInsert(
                        ['collection' => 'budgets', 'record_key' => $budget->record_key],
                        [
                            'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
                            'assigned_to' => null,
                            'file_path' => null,
                            'created_at' => $budget->created_at,
                            'updated_at' => $budget->updated_at,
                        ],
                    );
                });
        });

        Schema::dropIfExists('dashboard_budgets');
    }
};
