<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('search_topic_daily_aggregates', function (Blueprint $table) {
            $table->id();
            $table->date('search_date');
            $table->string('topic', 100);
            $table->unsignedInteger('count')->default(0);
            $table->timestamps();
            $table->unique(['search_date', 'topic']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('search_topic_daily_aggregates');
    }
};
