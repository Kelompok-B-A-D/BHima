<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\LegalRetrievalService;
use App\Services\SearchAnalyticsService;
use Database\Seeders\LegalKnowledgeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SearchAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_successful_retrieval_records_a_daily_topic_without_storing_the_query(): void
    {
        $this->seed(LegalKnowledgeSeeder::class);
        $query = 'Saya mengurus KTP elektronik yang hilang di kecamatan dan membutuhkan penggantian.';
        $result = app(LegalRetrievalService::class)->retrieve($query, 5);

        $this->assertTrue($result['has_context']);
        $this->assertSame('Administrasi Kependudukan', $result['topic_hint']);
        $this->assertDatabaseHas('search_topic_daily_aggregates', [
            'search_date' => now()->toDateString(),
            'topic' => 'Administrasi Kependudukan',
            'count' => 1,
        ]);
        $this->assertDatabaseCount('search_topic_daily_aggregates', 1);
        $this->assertNotContains('query', Schema::getColumnListing('search_topic_daily_aggregates'));
    }

    public function test_retrieval_without_relevant_context_does_not_increment_search_analytics(): void
    {
        $this->seed(LegalKnowledgeSeeder::class);
        $result = app(LegalRetrievalService::class)->retrieve(
            'Bagaimana resep memasak rendang dan siapa juara turnamen sepak bola minggu ini?',
            5
        );

        $this->assertFalse($result['has_context']);
        $this->assertDatabaseCount('search_topic_daily_aggregates', 0);
    }

    public function test_topic_counts_increment_per_day_and_start_a_new_bucket_on_the_next_day(): void
    {
        $analytics = app(SearchAnalyticsService::class);
        $firstDate = now()->startOfDay();
        $this->travelTo($firstDate);
        $analytics->recordSuccessfulTopic('Administrasi Kependudukan');
        $analytics->recordSuccessfulTopic('Administrasi Kependudukan');

        $this->travelTo($firstDate->copy()->addDay());
        $analytics->recordSuccessfulTopic('Administrasi Kependudukan');

        $this->assertDatabaseHas('search_topic_daily_aggregates', [
            'search_date' => $firstDate->toDateString(),
            'topic' => 'Administrasi Kependudukan',
            'count' => 2,
        ]);
        $this->assertDatabaseHas('search_topic_daily_aggregates', [
            'search_date' => $firstDate->copy()->addDay()->toDateString(),
            'topic' => 'Administrasi Kependudukan',
            'count' => 1,
        ]);
        $this->assertDatabaseCount('search_topic_daily_aggregates', 2);
    }

    public function test_admin_sees_recent_aggregates_while_verifiers_do_not(): void
    {
        $today = now()->toDateString();
        DB::table('search_topic_daily_aggregates')->insert([
            [
                'search_date' => now()->subDays(29)->toDateString(),
                'topic' => 'Administrasi Kependudukan',
                'count' => 2,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'search_date' => $today,
                'topic' => 'Pelayanan Kesehatan',
                'count' => 3,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'search_date' => now()->subDays(30)->toDateString(),
                'topic' => 'Data di luar periode',
                'count' => 99,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        DB::table('dashboard_records')->insert([
            'collection' => 'searches',
            'record_key' => 'LEGACY-SEARCH',
            'payload' => json_encode(['term' => 'Agregat lawas', 'count' => 100]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin)->getJson('/internal/data')
            ->assertOk()
            ->assertJsonCount(2, 'searches')
            ->assertJsonPath('searches.0.term', 'Administrasi Kependudukan')
            ->assertJsonPath('searches.1.term', 'Pelayanan Kesehatan')
            ->assertJsonPath('searches.1.count', 3)
            ->assertJsonMissing(['term' => 'Agregat lawas'])
            ->assertJsonMissing(['term' => 'Data di luar periode']);

        $verifier = User::factory()->create(['role' => 'verifikator', 'is_active' => true]);
        $this->actingAs($verifier)->getJson('/internal/data')
            ->assertOk()
            ->assertJsonCount(0, 'searches');
    }
}
