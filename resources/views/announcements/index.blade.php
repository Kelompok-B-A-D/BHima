<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengumuman Resmi · BHIMA</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&amp;family=Newsreader:ital,opsz,wght@0,6..72,500;0,6..72,600;0,6..72,700;1,6..72,600&amp;display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=swap" rel="stylesheet">
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif
</head>
<body class="stitch-beranda-body bg-[#F0FAF8] font-sans text-[#1F2937] antialiased selection:bg-[#CCECE6] selection:text-[#115E59] min-h-screen flex flex-col">
    <a
        href="#main-content"
        class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[60] focus:px-4 focus:py-2.5 focus:rounded-xl focus:bg-[#F59E0B] focus:text-[#111827] focus:font-bold focus:shadow-lg"
    >
        Lewati ke konten utama
    </a>

    <header class="fixed top-0 left-0 right-0 z-50 bg-[#115E59] shadow-md border-b border-[#0F766E] text-white">
        <div class="bg-[#0b4844] text-[#CCFBF1] py-1.5 px-3 sm:px-6 lg:px-8 border-b border-teal-800/40">
            <div class="max-w-[1280px] mx-auto flex items-center justify-between gap-3 text-[11px] sm:text-xs font-bold">
                <div class="flex items-center gap-2 min-w-0 flex-1">
                    <div class="flex flex-col w-4 h-2.5 overflow-hidden rounded-[1px] border border-white/40 shrink-0" aria-hidden="true">
                        <div class="h-1/2 bg-red-600"></div>
                        <div class="h-1/2 bg-white"></div>
                    </div>
                    <span class="tracking-wide truncate">Portal Resmi Edukasi Hukum &amp; Keterbukaan Informasi Publik - Tingkat Desa / Kelurahan &amp; Kota</span>
                </div>
                <span class="hidden md:flex items-center gap-1 shrink-0">
                    <span class="material-symbols-outlined text-[14px]" aria-hidden="true">verified</span>
                    Keterbukaan Informasi Publik
                </span>
            </div>
        </div>
        <div class="h-16 sm:h-20 max-w-[1280px] mx-auto px-3 sm:px-6 lg:px-8 flex items-center justify-between gap-2 sm:gap-4">
            <a href="{{ route('consultation.home') }}" class="flex items-center gap-2.5 sm:gap-3.5 text-white no-underline min-w-0">
                <img
                    src="/images/bhima-logo.svg"
                    alt="Logo BHIMA"
                    width="44"
                    height="44"
                    class="h-9 w-9 sm:h-11 sm:w-11 object-contain bg-white/10 p-1 rounded-lg shrink-0"
                >
                <div class="flex flex-col min-w-0">
                    <span class="font-headline text-lg sm:text-[22px] font-semibold text-white tracking-tight leading-tight truncate">BHIMA</span>
                    <span class="text-[11px] sm:text-xs text-[#CCFBF1] font-normal tracking-wide truncate">Bantuan Hukum &amp; Informasi Masyarakat</span>
                </div>
            </a>

            <nav class="hidden xl:flex items-center gap-1.5 text-sm font-semibold" aria-label="Navigasi Utama Portal">
                <a class="text-[#CCFBF1] hover:text-white hover:bg-white/10 rounded-lg transition-colors py-2.5 px-3 min-h-[44px] inline-flex items-center" href="{{ route('consultation.home') }}">Beranda</a>
                <a class="text-[#CCFBF1] hover:text-white hover:bg-white/10 rounded-lg transition-colors py-2.5 px-3 min-h-[44px] inline-flex items-center" href="{{ route('services.index') }}">Layanan</a>
                <a aria-current="page" class="transition-colors bg-white/20 text-white font-bold rounded-lg px-3.5 py-2.5 border border-white/20 shadow-sm min-h-[44px] inline-flex items-center" href="{{ route('announcements.index') }}">Pengumuman</a>
                <a class="text-[#CCFBF1] hover:text-white hover:bg-white/10 rounded-lg transition-colors py-2.5 px-3 min-h-[44px] inline-flex items-center" href="{{ route('consultation.index') }}">Asisten Hukum</a>
                <a class="text-[#CCFBF1] hover:text-white hover:bg-white/10 rounded-lg transition-colors py-2.5 px-3 min-h-[44px] inline-flex items-center" href="{{ route('complaint.track') }}">Lacak Tiket</a>
            </nav>

            <div class="flex items-center gap-2 sm:gap-3 shrink-0">
                <a
                    href="{{ route('complaint.create') }}"
                    class="min-h-[44px] flex items-center gap-1.5 bg-[#F59E0B] hover:bg-[#d97706] text-[#111827] font-bold text-xs sm:text-sm px-3.5 sm:px-5 py-2.5 rounded-lg shadow-md transition-all"
                >
                    <span class="material-symbols-outlined text-[18px]" aria-hidden="true">campaign</span>
                    <span>Lapor</span>
                </a>
                <a
                    href="{{ route('consultation.home') }}"
                    class="xl:hidden min-h-[44px] inline-flex items-center gap-1 px-3 py-2 rounded-lg bg-[#0b4844] hover:bg-[#0F766E] border border-teal-300/40 text-white text-xs font-bold"
                >
                    <span class="material-symbols-outlined text-[17px]" aria-hidden="true">arrow_back</span>
                    <span>Beranda</span>
                </a>
            </div>
        </div>
    </header>

    @php($hasActiveFilter = ! empty($filters['q']) || ! empty($filters['category']))

    <main id="main-content" class="flex-1 pt-[108px] sm:pt-[132px] pb-12 sm:pb-16">
        <section class="w-full max-w-[1280px] mx-auto px-3 sm:px-6 lg:px-8 space-y-5">
            <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
                <div class="max-w-2xl">
                    <div class="flex items-center gap-2 text-[#0F766E] mb-1.5">
                        <span class="material-symbols-outlined text-[20px]" aria-hidden="true">feed</span>
                        <span class="text-xs sm:text-sm uppercase tracking-wider font-bold">Keterbukaan Informasi Publik</span>
                    </div>
                    <h1 class="font-headline text-2xl sm:text-3xl font-semibold text-[#0F766E] tracking-tight">
                        Pengumuman Resmi BHIMA
                    </h1>
                    <p class="text-sm sm:text-base text-[#374151] mt-1 leading-relaxed">
                        Informasi resmi, jadwal layanan, pembaruan regulasi, dan pemberitahuan penting yang sedang aktif untuk masyarakat.
                    </p>
                </div>
                <a
                    href="{{ route('consultation.home') }}#pengumuman"
                    class="min-h-[44px] inline-flex items-center gap-1.5 text-sm text-[#0F766E] hover:text-[#115E59] font-bold shrink-0"
                >
                    <span class="material-symbols-outlined text-[18px]" aria-hidden="true">arrow_back</span>
                    <span>Kembali ke Beranda</span>
                </a>
            </div>

            <form
                method="get"
                action="{{ route('announcements.index') }}"
                class="bg-white rounded-2xl border border-[#CCECE6] shadow-sm p-4 sm:p-5 grid grid-cols-1 md:grid-cols-4 gap-3 sm:gap-4 items-end"
                role="search"
                aria-label="Cari dan filter pengumuman resmi"
            >
                <div class="md:col-span-2 flex flex-col gap-1.5">
                    <label for="announcement-search" class="text-xs font-bold text-[#1F2937]">Kata Kunci</label>
                    <input
                        id="announcement-search"
                        type="search"
                        name="q"
                        maxlength="200"
                        value="{{ $filters['q'] ?? '' }}"
                        placeholder="Cari judul, nomor referensi, instansi, atau isi pengumuman..."
                        class="min-h-[44px] w-full rounded-xl border border-[#CCECE6] bg-[#F0FAF8] px-3.5 py-2 text-sm text-[#1F2937]"
                    >
                </div>

                <div class="flex flex-col gap-1.5">
                    <label for="announcement-category" class="text-xs font-bold text-[#1F2937]">Kategori</label>
                    <select
                        id="announcement-category"
                        name="category"
                        class="min-h-[44px] w-full rounded-xl border border-[#CCECE6] bg-[#F0FAF8] px-3 py-2 text-sm text-[#1F2937]"
                    >
                        <option value="">Semua Kategori</option>
                        @foreach($categories as $category)
                            <option value="{{ $category }}" @selected(($filters['category'] ?? '') === $category)>{{ $category }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="flex items-center gap-2">
                    <button
                        type="submit"
                        class="min-h-[44px] flex-1 inline-flex items-center justify-center gap-1.5 bg-[#0F766E] hover:bg-[#115E59] text-white font-bold text-sm px-4 py-2 rounded-xl shadow-sm transition-colors"
                    >
                        <span class="material-symbols-outlined text-[18px]" aria-hidden="true">search</span>
                        <span>Cari</span>
                    </button>
                    @if($hasActiveFilter)
                        <a
                            href="{{ route('announcements.index') }}"
                            class="min-h-[44px] inline-flex items-center justify-center px-3.5 py-2 rounded-xl border border-[#CCECE6] bg-white hover:bg-[#F0FAF8] text-[#0F766E] text-xs font-bold transition-colors"
                        >
                            Reset
                        </a>
                    @endif
                </div>
            </form>

            <div class="flex flex-wrap items-center gap-2 text-xs sm:text-sm text-[#374151]" role="status">
                <span><strong class="text-[#0F766E]">{{ $announcements->total() }}</strong> pengumuman aktif ditemukan.</span>
                @if(! empty($filters['q']))
                    <span class="px-2.5 py-1 rounded-full bg-[#E6F5F2] text-[#0F766E] border border-[#CCECE6] text-xs font-bold">
                        Kata kunci: {{ $filters['q'] }}
                    </span>
                @endif
                @if(! empty($filters['category']))
                    <span class="px-2.5 py-1 rounded-full bg-[#E0F2FE] text-[#075985] border border-[#bae6fd] text-xs font-bold">
                        Kategori: {{ $filters['category'] }}
                    </span>
                @endif
            </div>

            @if($announcements->count() > 0)
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 sm:gap-6">
                    @foreach($announcements as $item)
                        @php($categoryStyle = match($item->category) {
                            'Transparansi Anggaran' => 'bg-[#E0F2FE] text-[#075985] border-[#bae6fd]',
                            'Penyuluhan Hukum' => 'bg-[#DCFCE7] text-[#166534] border-[#BBF7D0]',
                            'Regulasi Baru' => 'bg-[#FEF3C7] text-[#92400E] border-[#fde68a]',
                            default => 'bg-[#E6F5F2] text-[#0F766E] border-[#CCECE6]',
                        })
                        <article class="bg-white rounded-2xl shadow-sm flex flex-col justify-between overflow-hidden border {{ $item->is_pinned ? 'border-[#F59E0B]' : 'border-[#CCECE6]' }}">
                            <div class="p-5 sm:p-6 flex flex-col gap-3">
                                <div class="flex items-center justify-between gap-2 flex-wrap">
                                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold border {{ $categoryStyle }}">
                                        {{ $item->category }}
                                    </span>
                                    @if($item->is_pinned)
                                        <span class="px-2.5 py-0.5 rounded-full bg-[#FEF3C7] text-[#92400E] border border-[#FDE68A] text-xs font-bold inline-flex items-center gap-1">
                                            <span class="material-symbols-outlined text-[14px]" aria-hidden="true">push_pin</span>
                                            Penting
                                        </span>
                                    @endif
                                </div>

                                <h2 class="font-headline text-lg sm:text-xl font-semibold text-[#1F2937] leading-snug break-words">
                                    <a href="{{ route('announcements.show', $item->slug) }}" class="hover:text-[#0F766E] transition-colors">
                                        {{ $item->title }}
                                    </a>
                                </h2>

                                <p class="text-sm text-[#374151] leading-relaxed break-words">
                                    {{ \Illuminate\Support\Str::limit($item->summary, 180) }}
                                </p>

                                <div class="flex flex-wrap items-center gap-3 text-xs text-[#4B5563]">
                                    <span class="inline-flex items-center gap-1">
                                        <span class="material-symbols-outlined text-[15px] text-[#0F766E]" aria-hidden="true">calendar_today</span>
                                        {{ $item->published_at?->locale('id')->translatedFormat('d M Y') ?? '—' }}
                                    </span>
                                    <span class="inline-flex items-center gap-1 min-w-0">
                                        <span class="material-symbols-outlined text-[15px] text-[#0F766E]" aria-hidden="true">apartment</span>
                                        <span class="truncate">{{ $item->issuer }}</span>
                                    </span>
                                    @if($item->attachment_path && $item->attachment_name)
                                        <span class="inline-flex items-center gap-1 text-[#0F766E] font-bold">
                                            <span class="material-symbols-outlined text-[15px]" aria-hidden="true">picture_as_pdf</span>
                                            PDF Tersedia
                                        </span>
                                    @endif
                                </div>
                            </div>

                            <div class="px-5 sm:px-6 py-3.5 bg-[#F0FAF8] border-t border-[#CCECE6] flex items-center justify-between gap-2">
                                <span class="text-xs text-[#374151] font-semibold truncate">
                                    {{ $item->reference_number ? 'No: '.$item->reference_number : 'Informasi Resmi' }}
                                </span>
                                <a
                                    href="{{ route('announcements.show', $item->slug) }}"
                                    class="min-h-[44px] inline-flex items-center gap-1 text-xs text-[#0F766E] hover:text-[#115E59] font-bold shrink-0"
                                >
                                    <span>Baca Detail</span>
                                    <span class="material-symbols-outlined text-[17px]" aria-hidden="true">arrow_forward</span>
                                </a>
                            </div>
                        </article>
                    @endforeach
                </div>

                <div class="pt-2">
                    {{ $announcements->links() }}
                </div>
            @elseif($hasActiveFilter)
                <div class="bg-white rounded-2xl border border-[#CCECE6] shadow-sm p-6 sm:p-8 text-center space-y-3">
                    <span class="material-symbols-outlined text-2xl text-[#0F766E]" aria-hidden="true">search_off</span>
                    <h2 class="font-headline text-xl sm:text-2xl font-semibold text-[#1F2937]">
                        Tidak ada pengumuman yang cocok
                    </h2>
                    <p class="text-sm text-[#374151] max-w-lg mx-auto leading-relaxed">
                        Kami tidak menemukan pengumuman aktif yang sesuai dengan kata kunci atau kategori yang dipilih. Coba ubah pencarian atau tampilkan semua pengumuman.
                    </p>
                    <div class="pt-2">
                        <a
                            href="{{ route('announcements.index') }}"
                            class="min-h-[44px] inline-flex items-center gap-1.5 bg-[#0F766E] hover:bg-[#115E59] text-white font-bold text-sm px-5 py-2.5 rounded-xl shadow-sm transition-colors"
                        >
                            <span class="material-symbols-outlined text-[18px]" aria-hidden="true">refresh</span>
                            <span>Reset Filter Pencarian</span>
                        </a>
                    </div>
                </div>
            @else
                <div class="bg-white rounded-2xl border border-[#CCECE6] shadow-sm p-6 sm:p-8 text-center space-y-3">
                    <span class="material-symbols-outlined text-2xl text-[#0F766E]" aria-hidden="true">campaign</span>
                    <h2 class="font-headline text-xl sm:text-2xl font-semibold text-[#1F2937]">
                        Belum ada pengumuman resmi
                    </h2>
                    <p class="text-sm text-[#374151] max-w-lg mx-auto leading-relaxed">
                        Saat ini belum ada pengumuman resmi yang sedang tayang. Silakan periksa kembali secara berkala atau akses informasi regulasi melalui Beranda BHIMA.
                    </p>
                    <div class="pt-2">
                        <a
                            href="{{ route('consultation.home') }}"
                            class="min-h-[44px] inline-flex items-center gap-1.5 border border-[#CCECE6] bg-[#F0FAF8] hover:bg-teal-50 text-[#0F766E] font-bold text-sm px-5 py-2.5 rounded-xl transition-colors"
                        >
                            <span class="material-symbols-outlined text-[18px]" aria-hidden="true">home</span>
                            <span>Kembali ke Beranda</span>
                        </a>
                    </div>
                </div>
            @endif
        </section>
    </main>

    <footer class="w-full bg-[#115E59] text-white border-t border-teal-800 py-8 px-3 sm:px-6 lg:px-8">
        <div class="max-w-[1280px] mx-auto flex flex-col sm:flex-row items-center justify-between gap-3 text-[#CCFBF1] text-xs">
            <p>© {{ date('Y') }} Portal BHIMA · Bantuan Hukum dan Informasi Masyarakat.</p>
            <a href="{{ route('consultation.home') }}" class="text-[#CCFBF1] hover:text-white font-bold">Beranda Portal</a>
        </div>
    </footer>
</body>
</html>
