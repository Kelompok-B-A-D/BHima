<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PublicBudgetController extends Controller
{
    public function index(Request $request)
    {
        // Ambil seluruh data anggaran
        $records = DB::table('dashboard_records')
            ->where('collection', 'budgets')
            ->get();

        // Ubah payload JSON menjadi array
        $budgets = $records->map(function ($record) {
            return json_decode($record->payload, true) ?? [];
        })->filter(function ($budget) {
            return isset(
                $budget['title'],
                $budget['year'],
                $budget['allocation'],
                $budget['realized']
            );
        })->values();

        // Ambil daftar tahun yang tersedia
        $availableYears = $budgets
            ->pluck('year')
            ->map(fn ($year) => (int) $year)
            ->unique()
            ->sortDesc()
            ->values();

        // Tentukan tahun yang dipilih
        $selectedYear = $request->integer('tahun');

        if (!$selectedYear || !$availableYears->contains($selectedYear)) {
            $selectedYear = $availableYears->first() ?? now()->year;
        }

        // Filter anggaran berdasarkan tahun
        $filteredBudgets = $budgets
            ->filter(function ($budget) use ($selectedYear) {
                return (int) $budget['year'] === $selectedYear;
            })
            ->sortBy('title')
            ->values();

        // Hitung total anggaran
        $totalAllocation = $filteredBudgets->sum('allocation');

        // Hitung total realisasi
        $totalRealized = $filteredBudgets->sum('realized');

        // Hitung sisa anggaran
        $remainingBudget = $totalAllocation - $totalRealized;

        // Hitung persentase penyerapan
        $realizationPercentage = $totalAllocation > 0
            ? round(($totalRealized / $totalAllocation) * 100, 2)
            : 0;

        return view('budget.public', [
            'budgets' => $filteredBudgets,
            'availableYears' => $availableYears,
            'selectedYear' => $selectedYear,
            'totalAllocation' => $totalAllocation,
            'totalRealized' => $totalRealized,
            'remainingBudget' => $remainingBudget,
            'realizationPercentage' => $realizationPercentage,
        ]);
    }
}
