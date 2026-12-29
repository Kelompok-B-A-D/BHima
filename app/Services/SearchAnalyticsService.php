<?php

namespace App\Services;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SearchAnalyticsService
{
    public function recordSuccessfulTopic(?string $topic): void
    {
        if ($topic === null || trim($topic) === '') {
            return;
        }

        $date = now()->toDateString();
        $now = now();

        try {
            DB::table('search_topic_daily_aggregates')->insertOrIgnore([
                'search_date' => $date,
                'topic' => $topic,
                'count' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('search_topic_daily_aggregates')
                ->where('search_date', $date)
                ->where('topic', $topic)
                ->increment('count', 1, ['updated_at' => $now]);
        } catch (QueryException $exception) {
            Log::warning('Topik pencarian tidak dapat dicatat.', [
                'topic' => $topic,
                'exception' => $exception,
            ]);
        }
    }
}
