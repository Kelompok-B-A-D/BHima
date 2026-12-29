@extends('services.layout')

@section('title', 'Transparansi Anggaran Publik')

@section('content')

@php
    $formatRupiah = fn ($value) => 'Rp ' . number_format((float) $value, 0, ',', '.');
@endphp

<div class="space-y-6">

    {{-- Header halaman --}}
    <section class="rounded-[28px] bg-[#102B50] text-white p-6 md:p-10 overflow-hidden relative">
        <div class="relative z-10 max-w-3xl">
            <span class="text-xs font-bold tracking-[0.2em] text-blue-200">
                KETERBUKAAN INFORMASI PUBLIK
            </span>

            <h1 class="text-3xl md:text-4xl font-extrabold mt-4 leading-tight">
                Transparansi Anggaran Publik
            </h1>

            <p class="text-blue-100 mt-4 leading-relaxed text-sm md:text-base">
                Pantau penggunaan anggaran secara terbuka dan transparan.
                Masyarakat dapat melihat alokasi, realisasi, dan sisa anggaran
                berdasarkan tahun anggaran.
            </p>

            <div class="mt-6 inline-flex items-center gap-2 rounded-full bg-white/10 px-4 py-2 text-sm">
                <span class="material-symbols-outlined text-green-300">
                    verified_user
                </span>
                Informasi Anggaran Publik
            </div>
        </div>
    </section>

    {{-- Filter tahun --}}
    <section class="bg-white rounded-[24px] border border-slate-200 p-5 md:p-6">
        <form method="GET"
              action="{{ route('budget.public') }}"
              class="flex flex-col sm:flex-row sm:items-end gap-4">

            <div class="flex-1">
                <label for="tahun"
                       class="block text-sm font-bold text-slate-700 mb-2">
                    Pilih Tahun Anggaran
                </label>

                <select
                    name="tahun"
                    id="tahun"
                    class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:ring-2 focus:ring-blue-500">

                    @forelse ($availableYears as $year)
                        <option value="{{ $year }}"
                            @selected((int) $selectedYear === (int) $year)>
                            Tahun {{ $year }}
                        </option>
                    @empty
                        <option value="{{ $selectedYear }}">
                            Tahun {{ $selectedYear }}
                        </option>
                    @endforelse

                </select>
            </div>

            <button type="submit"
                    class="rounded-xl bg-[#1456A0] hover:bg-[#0E407A] text-white font-bold px-6 py-3 text-sm transition">
                <span class="material-symbols-outlined text-sm align-middle mr-1">
                    filter_alt
                </span>
                Terapkan Filter
            </button>
        </form>
    </section>

    {{-- Ringkasan anggaran --}}
    <section>
        <div class="mb-4">
            <h2 class="text-xl font-extrabold text-slate-900">
                Ringkasan Anggaran
            </h2>
            <p class="text-sm text-slate-500 mt-1">
                Ringkasan penggunaan anggaran tahun {{ $selectedYear }}.
            </p>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">

            {{-- Total pagu --}}
            <div class="bg-white rounded-[22px] border border-slate-200 p-5">
                <div class="flex items-center justify-between">
                    <span class="text-sm font-semibold text-slate-500">
                        Total Pagu
                    </span>
                    <span class="material-symbols-outlined text-blue-600">
                        account_balance_wallet
                    </span>
                </div>

                <p class="text-xl md:text-2xl font-extrabold text-slate-900 mt-4 break-words">
                    {{ $formatRupiah($totalAllocation) }}
                </p>

                <p class="text-xs text-slate-400 mt-2">
                    Total anggaran dialokasikan
                </p>
            </div>

            {{-- Total realisasi --}}
            <div class="bg-white rounded-[22px] border border-slate-200 p-5">
                <div class="flex items-center justify-between">
                    <span class="text-sm font-semibold text-slate-500">
                        Total Realisasi
                    </span>
                    <span class="material-symbols-outlined text-green-600">
                        payments
                    </span>
                </div>

                <p class="text-xl md:text-2xl font-extrabold text-green-700 mt-4 break-words">
                    {{ $formatRupiah($totalRealized) }}
                </p>

                <p class="text-xs text-slate-400 mt-2">
                    Anggaran yang telah direalisasikan
                </p>
            </div>

            {{-- Sisa anggaran --}}
            <div class="bg-white rounded-[22px] border border-slate-200 p-5">
                <div class="flex items-center justify-between">
                    <span class="text-sm font-semibold text-slate-500">
                        Sisa Anggaran
                    </span>
                    <span class="material-symbols-outlined text-orange-500">
                        savings
                    </span>
                </div>

                <p class="text-xl md:text-2xl font-extrabold text-orange-600 mt-4 break-words">
                    {{ $formatRupiah($remainingBudget) }}
                </p>

                <p class="text-xs text-slate-400 mt-2">
                    Anggaran yang belum direalisasikan
                </p>
            </div>

            {{-- Persentase --}}
            <div class="bg-white rounded-[22px] border border-slate-200 p-5">
                <div class="flex items-center justify-between">
                    <span class="text-sm font-semibold text-slate-500">
                        Penyerapan Anggaran
                    </span>
                    <span class="material-symbols-outlined text-purple-600">
                        analytics
                    </span>
                </div>

                <p class="text-2xl font-extrabold text-purple-700 mt-4">
                    {{ number_format($realizationPercentage, 2, ',', '.') }}%
                </p>

                <p class="text-xs text-slate-400 mt-2">
                    Persentase realisasi anggaran
                </p>
            </div>

        </div>
    </section>

    {{-- Progress penyerapan --}}
    <section class="bg-white rounded-[24px] border border-slate-200 p-5 md:p-7">

        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 mb-5">
            <div>
                <h2 class="text-lg font-extrabold text-slate-900">
                    Progres Penyerapan Anggaran
                </h2>
                <p class="text-sm text-slate-500 mt-1">
                    Perbandingan pagu dan realisasi tahun {{ $selectedYear }}.
                </p>
            </div>

            <span class="text-2xl font-extrabold text-blue-700">
                {{ number_format($realizationPercentage, 2, ',', '.') }}%
            </span>
        </div>

        <div class="w-full bg-slate-100 rounded-full h-4 overflow-hidden">
            <div
                class="bg-blue-600 h-4 rounded-full transition-all duration-500"
                style="width: {{ min(100, max(0, $realizationPercentage)) }}%">
            </div>
        </div>

        <div class="flex justify-between gap-3 mt-3 text-xs text-slate-500">
            <span>Realisasi: {{ $formatRupiah($totalRealized) }}</span>
            <span>Pagu: {{ $formatRupiah($totalAllocation) }}</span>
        </div>
    </section>

    {{-- Tabel rincian anggaran --}}
    <section class="bg-white rounded-[24px] border border-slate-200 overflow-hidden">

        <div class="p-5 md:p-6 border-b border-slate-100">
            <h2 class="text-lg font-extrabold text-slate-900">
                Rincian Anggaran Publik
            </h2>

            <p class="text-sm text-slate-500 mt-1">
                Daftar kegiatan dan penggunaan anggaran tahun {{ $selectedYear }}.
            </p>
        </div>

        <div class="overflow-x-auto">

            <table class="w-full text-sm text-left">
                <thead class="bg-slate-50 text-slate-600">
                    <tr>
                        <th class="px-5 py-4 font-bold">No.</th>
                        <th class="px-5 py-4 font-bold">Nama Kegiatan</th>
                        <th class="px-5 py-4 font-bold">Tahun</th>
                        <th class="px-5 py-4 font-bold">Pagu Anggaran</th>
                        <th class="px-5 py-4 font-bold">Realisasi</th>
                        <th class="px-5 py-4 font-bold">Penyerapan</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-slate-100">

                    @forelse ($budgets as $index => $budget)

                        @php
                            $percentage = (float) $budget['allocation'] > 0
                                ? ((float) $budget['realized'] / (float) $budget['allocation']) * 100
                                : 0;
                        @endphp

                        <tr class="hover:bg-slate-50 transition">

                            <td class="px-5 py-4 text-slate-500">
                                {{ $index + 1 }}
                            </td>

                            <td class="px-5 py-4 font-bold text-slate-800">
                                {{ $budget['title'] }}
                            </td>

                            <td class="px-5 py-4 text-slate-600">
                                {{ $budget['year'] }}
                            </td>

                            <td class="px-5 py-4 font-semibold text-slate-700 whitespace-nowrap">
                                {{ $formatRupiah($budget['allocation']) }}
                            </td>

                            <td class="px-5 py-4 font-semibold text-green-700 whitespace-nowrap">
                                {{ $formatRupiah($budget['realized']) }}
                            </td>

                            <td class="px-5 py-4 min-w-[160px]">
                                <div class="flex items-center gap-2">
                                    <div class="flex-1 bg-slate-100 h-2 rounded-full overflow-hidden">
                                        <div
                                            class="bg-blue-600 h-2 rounded-full"
                                            style="width: {{ min(100, max(0, $percentage)) }}%">
                                        </div>
                                    </div>

                                    <span class="text-xs font-bold text-slate-600 whitespace-nowrap">
                                        {{ number_format($percentage, 1) }}%
                                    </span>
                                </div>
                            </td>

                        </tr>

                    @empty

                        <tr>
                            <td colspan="6" class="px-5 py-12 text-center">
                                <span class="material-symbols-outlined text-4xl text-slate-300">
                                    account_balance
                                </span>

                                <p class="font-bold text-slate-700 mt-3">
                                    Belum ada data anggaran
                                </p>

                                <p class="text-sm text-slate-500 mt-1">
                                    Belum tersedia data anggaran untuk tahun {{ $selectedYear }}.
                                </p>
                            </td>
                        </tr>

                    @endforelse

                </tbody>
            </table>

        </div>

        <div class="p-5 border-t border-slate-100 text-xs text-slate-500">
            Data ditampilkan berdasarkan informasi anggaran yang tersimpan dalam sistem BHIMA.
        </div>

    </section>

</div>

@endsection
