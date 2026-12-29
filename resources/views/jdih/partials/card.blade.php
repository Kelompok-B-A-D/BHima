@php
    $status = strtolower((string) ($document['status_berlaku'] ?? 'berlaku'));
    $statusLabel = $status === 'dicabut' ? 'Dicabut (Arsip)' : ($status === 'diubah' ? 'Berlaku (Diubah)' : 'Berlaku');
    $statusClass = $status === 'dicabut' ? 'bg-[#FFDAD6] text-[#93000A]' : ($status === 'diubah' ? 'bg-[#FEF3C7] text-[#78350F]' : 'bg-[#DCFCE7] text-[#166534]');
@endphp
<article class="flex min-h-full flex-col rounded-[22px] border border-[#DEE3EA] bg-white p-5 shadow-[0_8px_24px_rgba(20,30,80,0.05)] transition hover:-translate-y-0.5 hover:border-[#93C5FD] hover:shadow-[0_14px_30px_rgba(20,30,80,0.09)]">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <span class="rounded-full px-2.5 py-1 text-[10px] font-extrabold uppercase tracking-wide {{ $statusClass }}">{{ $statusLabel }}</span>
        <span class="text-[11px] font-bold text-[#005AB3]">{{ $document['key'] }}</span>
    </div>
    <div class="mt-4 flex-1">
        <p class="text-xs font-bold text-[#0F766E]">{{ $document['number'] }} @if($document['year']) · {{ $document['year'] }} @endif</p>
        <h3 class="mt-2 font-headline text-xl font-bold leading-snug text-[#171C21]">
            <a class="hover:text-[#005AB3] focus:outline-none focus:underline" href="{{ $document['detail_url'] }}">{{ $document['title'] }}</a>
        </h3>
        <p class="mt-3 line-clamp-4 text-xs leading-relaxed text-[#414754]">{{ $document['summary'] }}</p>
    </div>
    <div class="mt-5 flex flex-wrap items-center gap-2 border-t border-[#DEE3EA] pt-4">
        <span class="mr-auto rounded-lg bg-[#EFF4FB] px-2.5 py-1.5 text-[11px] font-bold text-[#414754]">{{ $document['topic'] }}</span>
        <a class="min-h-[40px] inline-flex items-center rounded-full border border-[#005AB3] px-3 text-xs font-bold text-[#005AB3] hover:bg-[#EFF4FB]" href="{{ $document['detail_url'] }}">Ringkasan</a>
        @if($document['has_pdf'])
            <a class="min-h-[40px] inline-flex items-center rounded-full bg-[#005AB3] px-3 text-xs font-bold text-white hover:bg-[#00468D]" href="{{ $document['read_url'] }}" target="_blank" rel="noopener">Baca PDF</a>
        @elseif(!empty($document['source_page_url']))
            <a class="min-h-[40px] inline-flex items-center rounded-full bg-[#0F766E] px-3 text-xs font-bold text-white hover:bg-[#115E59]" href="{{ $document['source_page_url'] }}" target="_blank" rel="noopener noreferrer">Sumber resmi</a>
        @endif
    </div>
</article>
