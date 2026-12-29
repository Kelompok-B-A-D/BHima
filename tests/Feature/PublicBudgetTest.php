<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PublicBudgetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    private function createBudget(
        string $id,
        string $title,
        int $year,
        int $allocation,
        int $realized
    ): void {
        DB::table('dashboard_records')->insert([
            'collection' => 'budgets',
            'record_key' => $id,
            'payload' => json_encode([
                'id' => $id,
                'title' => $title,
                'year' => $year,
                'allocation' => $allocation,
                'realized' => $realized,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_public_can_access_budget_page_without_login(): void
    {
        $this->createBudget(
            'B1',
            'Pembangunan Desa',
            2026,
            100000000,
            60000000
        );

        $this->get('/transparansi-anggaran')
            ->assertOk()
            ->assertSee('Transparansi Anggaran Publik')
            ->assertSee('Pembangunan Desa')
            ->assertSee('Rp 100.000.000')
            ->assertSee('Rp 60.000.000');

        $this->assertGuest();
    }

    public function test_budget_summary_is_calculated_correctly(): void
    {
        $this->createBudget('B1', 'Pembangunan Jalan', 2026, 100000000, 60000000);
        $this->createBudget('B2', 'Pembangunan Gedung', 2026, 50000000, 20000000);

        $response = $this->get('/transparansi-anggaran?tahun=2026');

        $response->assertOk()
            ->assertSee('Rp 150.000.000')
            ->assertSee('Rp 80.000.000')
            ->assertSee('Rp 70.000.000')
            ->assertSee('53,33%');
    }

    public function test_budget_filter_only_displays_selected_year(): void
    {
        $this->createBudget('B1', 'Anggaran Tahun 2026', 2026, 100000000, 50000000);
        $this->createBudget('B2', 'Anggaran Tahun 2027', 2027, 200000000, 100000000);

        $this->get('/transparansi-anggaran?tahun=2026')
            ->assertOk()
            ->assertSee('Anggaran Tahun 2026')
            ->assertDontSee('Anggaran Tahun 2027')
            ->assertSee('Rp 100.000.000');
    }

    public function test_other_collections_are_not_displayed_as_public_budgets(): void
    {
        $this->createBudget('B1', 'Anggaran Publik', 2026, 100000000, 50000000);

        DB::table('dashboard_records')->insert([
            'collection' => 'contents',
            'record_key' => 'C1',
            'payload' => json_encode([
                'title' => 'Data Rahasia Internal',
                'year' => 2026,
                'allocation' => 999999999,
                'realized' => 0,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->get('/transparansi-anggaran')
            ->assertOk()
            ->assertSee('Anggaran Publik')
            ->assertDontSee('Data Rahasia Internal')
            ->assertDontSee('Rp 999.999.999');
    }

    public function test_empty_budget_data_displays_empty_state(): void
    {
        $this->get('/transparansi-anggaran')
            ->assertOk()
            ->assertSee('Belum ada data anggaran');
    }
}
