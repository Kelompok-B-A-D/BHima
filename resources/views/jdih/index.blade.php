<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Katalog produk hukum JDIH BHIMA untuk mencari, membaca ringkasan, dan mengakses dokumen resmi.">
    <title>Katalog Produk Hukum JDIH · BHIMA</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&amp;family=Newsreader:opsz,wght@6..72,500;6..72,600;6..72,700&amp;display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=swap" rel="stylesheet">
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif
</head>
<body class="stitch-liquid-body min-h-screen bg-[#F8F9FF] font-sans text-[#171C21] antialiased selection:bg-[#D6E3FF] selection:text-[#00468D]">
    @include('partials.liquid-header', ['activeNav' => 'jdih'])

    <main
        id="jdih-catalog"
        data-search-url="{{ route('jdih.search') }}"
        class="pt-24 min-[641px]:pt-28 pb-8 px-3 min-[481px]:px-4 min-[641px]:px-6"
    >
        <div class="max-w-[1200px] mx-auto space-y-5 min-[641px]:space-y-7">
            <section class="relative overflow-hidden rounded-[28px] bg-[#071E33] text-white px-5 py-8 min-[641px]:px-9 min-[641px]:py-11 shadow-[0_22px_55px_rgba(7,30,51,0.16)]">
                <div class="absolute -right-16 -top-24 w-72 h-72 rounded-full bg-[#005AB3]/35 blur-3xl" aria-hidden="true"></div>
                <div class="absolute right-20 -bottom-28 w-64 h-64 rounded-full bg-[#0F766E]/35 blur-3xl" aria-hidden="true"></div>
                <div class="relative max-w-3xl space-y-4">
                    <span class="inline-flex items-center gap-2 rounded-full border border-white/20 bg-white/10 px-3 py-1.5 text-xs font-bold tracking-wide">
                        <span class="material-symbols-outlined text-[17px] text-[#9CF2E8]" aria-hidden="true">verified</span>
                        Produk hukum terindeks BHIMA
                    </span>
                    <h1 class="font-headline text-3xl min-[481px]:text-4xl min-[1008px]:text-5xl font-bold leading-tight">Temukan dasar hukum yang Anda perlukan.</h1>
                    <p class="max-w-2xl text-sm min-[641px]:text-base leading-relaxed text-[#D9E3F6]">Cari berdasarkan kata kunci, kategori, atau nomor peraturan. Setiap hasil berasal dari basis pengetahuan JDIH yang telah diindeks dan ditautkan ke sumber resmi bila tersedia.</p>
                    <div class="flex flex-wrap gap-3 pt-1 text-xs min-[481px]:text-sm">
                        <span class="rounded-xl bg-white/10 border border-white/15 px-3 py-2"><strong data-catalog-total>{{ $catalog['meta']['catalog_total'] }}</strong> dokumen tersedia</span>
                        <span class="rounded-xl bg-white/10 border border-white/15 px-3 py-2">Maksimum kapasitas: <strong>100 dokumen</strong></span>
                    </div>
                </div>
            </section>

            <section class="rounded-[24px] bg-white/90 border border-white shadow-[0_16px_36px_rgba(20,30,80,0.07)] p-4 min-[641px]:p-6" aria-labelledby="catalog-filter-title">
                <div class="mb-4">
                    <h2 id="catalog-filter-title" class="font-headline text-xl min-[641px]:text-2xl font-bold">Cari produk hukum</h2>
                    <p class="mt-1 text-xs min-[481px]:text-sm text-[#414754]">Gunakan satu atau beberapa filter. Pencarian mencakup judul, ringkasan, dan isi bagian terindeks.</p>
                </div>
                <form data-catalog-form action="{{ route('jdih.index') }}" method="get" class="grid grid-cols-1 min-[641px]:grid-cols-2 min-[1008px]:grid-cols-12 gap-3">
                    <label class="min-[1008px]:col-span-5 text-xs font-bold text-[#414754]">
                        Kata kunci
                        <span class="mt-1.5 flex min-h-[48px] items-center gap-2 rounded-2xl border border-[#C0C6D6] bg-white px-3 focus-within:border-[#005AB3] focus-within:ring-2 focus-within:ring-[#D6E3FF]">
                            <span class="material-symbols-outlined text-[20px] text-[#005AB3]" aria-hidden="true">search</span>
                            <input class="w-full border-0 bg-transparent text-sm outline-none" type="search" name="q" maxlength="100" value="{{ $query['q'] ?? '' }}" placeholder="Contoh: pelayanan publik">
                        </span>
                    </label>
                    <label class="min-[1008px]:col-span-3 text-xs font-bold text-[#414754]">
                        Kategori
                        <select name="category" class="mt-1.5 min-h-[48px] w-full rounded-2xl border border-[#C0C6D6] bg-white px-3 text-sm outline-none focus:border-[#005AB3] focus:ring-2 focus:ring-[#D6E3FF]">
                            <option value="">Semua kategori</option>
                            @foreach($catalog['filters']['categories'] as $category)
                                <option value="{{ $category }}" @selected(($query['category'] ?? '') === $category)>{{ $category }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="min-[1008px]:col-span-2 text-xs font-bold text-[#414754]">
                        Nomor peraturan
                        <input class="mt-1.5 min-h-[48px] w-full rounded-2xl border border-[#C0C6D6] bg-white px-3 text-sm outline-none focus:border-[#005AB3] focus:ring-2 focus:ring-[#D6E3FF]" type="search" name="number" maxlength="100" value="{{ $query['number'] ?? '' }}" placeholder="24 / 2013">
                    </label>
                    <div class="min-[641px]:col-span-2 min-[1008px]:col-span-2 flex min-[1008px]:items-end gap-2">
                        <button class="min-h-[48px] flex-1 rounded-2xl bg-[#005AB3] px-4 text-sm font-bold text-white shadow-sm hover:bg-[#00468D] focus:outline-none focus:ring-2 focus:ring-[#005AB3] focus:ring-offset-2" type="submit">Cari</button>
                        <a data-catalog-reset class="min-h-[48px] min-w-[48px] inline-flex items-center justify-center rounded-2xl border border-[#C0C6D6] text-[#414754] hover:bg-[#EFF4FB]" href="{{ route('jdih.index') }}" aria-label="Reset semua filter" title="Reset filter">
                            <span class="material-symbols-outlined" aria-hidden="true">restart_alt</span>
                        </a>
                    </div>
                </form>
            </section>

            <section aria-labelledby="catalog-results-title" aria-live="polite" aria-busy="false" data-catalog-region>
                <div class="mb-4 flex flex-wrap items-end justify-between gap-2">
                    <div>
                        <h2 id="catalog-results-title" class="font-headline text-xl min-[641px]:text-2xl font-bold">Katalog peraturan</h2>
                        <p class="mt-1 text-xs min-[481px]:text-sm text-[#414754]"><strong data-result-total>{{ $catalog['meta']['total'] }}</strong> hasil ditemukan</p>
                    </div>
                    <p class="text-xs font-semibold text-[#414754]">Halaman <span data-current-page>{{ $catalog['meta']['current_page'] }}</span> dari <span data-last-page>{{ $catalog['meta']['last_page'] }}</span></p>
                </div>

                <div data-catalog-loading hidden class="rounded-[24px] border border-[#DEE3EA] bg-white p-10 text-center text-sm text-[#414754]">
                    <span class="material-symbols-outlined animate-spin text-3xl text-[#005AB3]" aria-hidden="true">progress_activity</span>
                    <p class="mt-2 font-semibold">Memuat katalog JDIH…</p>
                </div>
                <div data-catalog-error hidden class="rounded-[24px] border border-[#F87171] bg-[#FFF1F0] p-7 text-center">
                    <span class="material-symbols-outlined text-3xl text-[#BA1A1A]" aria-hidden="true">cloud_off</span>
                    <h3 class="mt-2 font-bold">Katalog belum dapat dimuat</h3>
                    <p class="mt-1 text-sm text-[#414754]" data-error-message>Silakan periksa koneksi dan coba lagi.</p>
                    <button data-catalog-retry type="button" class="mt-4 min-h-[44px] rounded-full bg-[#005AB3] px-5 text-sm font-bold text-white">Coba lagi</button>
                </div>
                <div data-catalog-empty @if($catalog['meta']['total'] !== 0) hidden @endif class="rounded-[24px] border border-[#DEE3EA] bg-white p-8 min-[641px]:p-12 text-center">
                    <span class="material-symbols-outlined text-4xl text-[#005AB3]" aria-hidden="true">search_off</span>
                    <h3 class="mt-3 font-headline text-xl font-bold">Produk hukum tidak ditemukan</h3>
                    <p class="mt-1 text-sm text-[#414754]">Coba kata kunci yang lebih umum atau reset filter pencarian.</p>
                </div>

                <div data-catalog-grid class="grid grid-cols-1 min-[740px]:grid-cols-2 min-[1100px]:grid-cols-3 gap-4">
                    @foreach($catalog['data'] as $document)
                        @include('jdih.partials.card', ['document' => $document])
                    @endforeach
                </div>
                <nav data-catalog-pagination class="mt-6 flex flex-wrap items-center justify-center gap-2" aria-label="Navigasi halaman katalog"></nav>
            </section>
        </div>
    </main>

    @include('partials.liquid-footer')
</body>
</html>
