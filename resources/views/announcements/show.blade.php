<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $announcement->title }} · Pengumuman Resmi BHIMA</title>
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
                    <span class="tracking-wide truncate">Portal Resmi Edukasi Hukum &amp; Keterbukaan Informasi Publik - Pengumuman Resmi</span>
                </div>
                <span class="hidden sm:flex items-center gap-1 shrink-0">
                    <span class="material-symbols-outlined text-[14px]" aria-hidden="true">verified</span>
                    Informasi Resmi BHIMA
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
            <div class="flex items-center gap-2 sm:gap-3 shrink-0">
                <a
                    href="{{ route('announcements.index') }}"
                    class="min-h-[44px] flex items-center gap-1.5 bg-[#F59E0B] hover:bg-[#d97706] text-[#111827] font-bold text-xs sm:text-sm px-3 sm:px-4 py-2 rounded-lg shadow-sm transition-all"
                >
                    <span class="material-symbols-outlined text-[18px] text-[#111827]" aria-hidden="true">arrow_back</span>
                    <span class="hidden sm:inline">Kembali ke Daftar Pengumuman</span>
                    <span class="sm:hidden">Kembali</span>
                </a>
            </div>
        </div>
    </header>

    @php($categoryStyle = match($announcement->category) {
        'Transparansi Anggaran' => 'bg-[#E0F2FE] text-[#075985] border-[#bae6fd]',
        'Penyuluhan Hukum' => 'bg-[#DCFCE7] text-[#166534] border-[#BBF7D0]',
        'Regulasi Baru' => 'bg-[#FEF3C7] text-[#92400E] border-[#fde68a]',
        default => 'bg-[#E6F5F2] text-[#0F766E] border-[#CCECE6]',
    })
    @php($rawReferenceUrl = trim((string) ($announcement->reference_url ?? '')))
    @php($isSafeRelativeUrl = $rawReferenceUrl !== '' && str_starts_with($rawReferenceUrl, '/') && ! str_starts_with($rawReferenceUrl, '//'))
    @php($isSafeExternalUrl = $rawReferenceUrl !== '' && filter_var($rawReferenceUrl, FILTER_VALIDATE_URL) !== false && in_array(strtolower((string) parse_url($rawReferenceUrl, PHP_URL_SCHEME)), ['http', 'https'], true))

    <main id="main-content" class="flex-1 pt-[108px] sm:pt-[132px] pb-12 sm:pb-16 px-3 sm:px-6 lg:px-8 max-w-[1120px] w-full mx-auto space-y-5 sm:space-y-6">
        <nav aria-label="Breadcrumb" class="flex flex-wrap items-center gap-1.5 text-xs text-[#4B5563]">
            <a href="{{ route('consultation.home') }}" class="text-[#0F766E] hover:text-[#115E59] font-semibold">Beranda</a>
            <span aria-hidden="true">/</span>
            <a href="{{ route('announcements.index') }}" class="text-[#0F766E] hover:text-[#115E59] font-semibold">Pengumuman Resmi</a>
            <span aria-hidden="true">/</span>
            <span class="truncate">{{ \Illuminate\Support\Str::limit($announcement->title, 60) }}</span>
        </nav>

        <article class="bg-white rounded-2xl border border-[#CCECE6] shadow-sm p-5 sm:p-6 md:p-8 space-y-5 sm:space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-2 sm:gap-3">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="px-3 py-1 rounded-full border text-xs font-bold {{ $categoryStyle }}">
                        {{ $announcement->category }}
                    </span>
                    @if($announcement->is_pinned)
                        <span class="px-3 py-1 rounded-full bg-[#FEF3C7] text-[#92400E] border border-[#FDE68A] text-xs font-bold inline-flex items-center gap-1">
                            <span class="material-symbols-outlined text-[15px]" aria-hidden="true">push_pin</span>
                            Pengumuman Penting
                        </span>
                    @endif
                </div>
                @if($announcement->reference_number)
                    <span class="text-xs font-bold text-[#0F766E] bg-[#E6F5F2] border border-[#CCECE6] px-3 py-1 rounded-lg">
                        No. {{ $announcement->reference_number }}
                    </span>
                @endif
            </div>

            <h1 class="font-headline text-2xl sm:text-3xl font-semibold text-[#111827] tracking-tight leading-snug break-words">
                {{ $announcement->title }}
            </h1>

            <dl class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-3 sm:gap-4 p-4 bg-[#F0FAF8] rounded-xl border border-[#CCECE6] text-xs">
                <div>
                    <dt class="text-[#4B5563] font-medium">Nomor Referensi</dt>
                    <dd class="font-bold text-[#1F2937] text-sm mt-1 break-words">{{ $announcement->reference_number ?: 'Tidak tercantum' }}</dd>
                </div>
                <div>
                    <dt class="text-[#4B5563] font-medium">Instansi Penerbit</dt>
                    <dd class="font-bold text-[#1F2937] text-sm mt-1 break-words">{{ $announcement->issuer }}</dd>
                </div>
                <div>
                    <dt class="text-[#4B5563] font-medium">Tanggal Publikasi</dt>
                    <dd class="font-bold text-[#0F766E] text-sm mt-1">
                        {{ $announcement->published_at?->locale('id')->translatedFormat('d M Y, H:i') ?? '—' }}
                    </dd>
                </div>
                <div>
                    <dt class="text-[#4B5563] font-medium">Berlaku Hingga</dt>
                    <dd class="font-bold text-[#1F2937] text-sm mt-1">
                        {{ $announcement->expires_at ? $announcement->expires_at->locale('id')->translatedFormat('d M Y, H:i') : 'Tidak dibatasi' }}
                    </dd>
                </div>
            </dl>

            <div class="p-4 rounded-xl bg-[#EBF7F5] border border-[#CCECE6] space-y-1.5">
                <h2 class="text-xs font-bold text-[#0F766E] uppercase tracking-wider">Ringkasan</h2>
                <p class="text-sm text-[#1F2937] leading-relaxed break-words">{{ $announcement->summary }}</p>
            </div>

            <div class="space-y-2">
                <h2 class="text-xs sm:text-sm font-bold text-[#0F766E] uppercase tracking-wider">Isi Pengumuman</h2>
                <div class="text-sm sm:text-base text-[#1F2937] leading-relaxed whitespace-pre-wrap break-words">{{ $announcement->content }}</div>
            </div>

            @if($isSafeRelativeUrl || $isSafeExternalUrl)
                <div class="p-4 rounded-xl bg-[#F0FAF8] border border-[#CCECE6] flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="space-y-1 min-w-0">
                        <h2 class="text-xs font-bold text-[#0F766E] uppercase tracking-wider">Rujukan Terkait</h2>
                        <p class="text-xs text-[#374151] break-words">{{ $rawReferenceUrl }}</p>
                    </div>
                    <a
                        href="{{ $rawReferenceUrl }}"
                        @if($isSafeExternalUrl) target="_blank" rel="noopener noreferrer" @endif
                        class="min-h-[44px] inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl border border-[#CCECE6] bg-white hover:bg-[#F0FAF8] text-[#0F766E] text-xs font-bold shrink-0 transition-colors"
                    >
                        <span class="material-symbols-outlined text-[17px]" aria-hidden="true">{{ $isSafeExternalUrl ? 'open_in_new' : 'menu_book' }}</span>
                        <span>Buka Rujukan</span>
                    </a>
                </div>
            @endif

            @if($announcement->attachment_path && $announcement->attachment_name)
                <div class="p-4 sm:p-5 rounded-xl bg-[#FEF3C7] border border-[#FDE68A] flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="flex items-center gap-3 min-w-0">
                        <span class="material-symbols-outlined text-[24px] text-[#92400E] shrink-0" aria-hidden="true">picture_as_pdf</span>
                        <div class="min-w-0">
                            <h2 class="text-xs font-bold text-[#92400E] uppercase tracking-wider">Lampiran Dokumen Resmi</h2>
                            <p class="text-sm font-semibold text-[#1F2937] truncate">{{ $announcement->attachment_name }}</p>
                        </div>
                    </div>
                    <a
                        href="{{ route('announcements.download', $announcement->slug) }}"
                        class="min-h-[44px] inline-flex items-center justify-center gap-1.5 bg-[#0F766E] hover:bg-[#115E59] text-white font-bold text-sm px-5 py-2.5 rounded-xl shadow-sm shrink-0 transition-colors"
                    >
                        <span class="material-symbols-outlined text-[18px]" aria-hidden="true">download</span>
                        <span>Unduh PDF</span>
                    </a>
                </div>
            @endif

            <div class="pt-4 border-t border-[#CCECE6] flex flex-wrap items-center justify-between gap-3">
                <a
                    href="{{ route('announcements.index') }}"
                    class="min-h-[44px] inline-flex items-center gap-1.5 text-sm text-[#0F766E] hover:text-[#115E59] font-bold"
                >
                    <span class="material-symbols-outlined text-[18px]" aria-hidden="true">arrow_back</span>
                    <span>Lihat Daftar Pengumuman</span>
                </a>
                <a
                    href="{{ route('consultation.home') }}"
                    class="min-h-[44px] inline-flex items-center gap-1.5 text-sm text-[#374151] hover:text-[#0F766E] font-semibold"
                >
                    <span class="material-symbols-outlined text-[18px]" aria-hidden="true">home</span>
                    <span>Beranda BHIMA</span>
                </a>
            </div>
        </article>
    </main>

    <footer class="w-full bg-[#115E59] text-white border-t border-teal-800 py-8 px-3 sm:px-6 lg:px-8">
        <div class="max-w-[1280px] mx-auto flex flex-col sm:flex-row items-center justify-between gap-3 text-[#CCFBF1] text-xs">
            <p>© {{ date('Y') }} Portal BHIMA · Bantuan Hukum dan Informasi Masyarakat.</p>
            <a href="{{ route('announcements.index') }}" class="text-[#CCFBF1] hover:text-white font-bold">Daftar Pengumuman</a>
        </div>
    </footer>
</body>
</html>
