<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class JdihCatalogService
{
    public function __construct(private readonly JdihManifestService $manifestService) {}

    /**
     * @param  array{q?: string, category?: string, number?: string, page?: int, per_page?: int}  $filters
     * @return array{data: array<int, array<string, mixed>>, meta: array<string, int>, filters: array<string, array<int, string>>}
     */
    public function search(array $filters = []): array
    {
        $documents = $this->documents();
        $q = Str::lower(trim((string) ($filters['q'] ?? '')));
        $category = trim((string) ($filters['category'] ?? ''));
        $number = Str::lower(trim((string) ($filters['number'] ?? '')));

        $categories = $documents->pluck('topic')->filter()->unique()->sort()->values()->all();

        $filtered = $documents->filter(function (array $document) use ($q, $category, $number): bool {
            if ($category !== '' && $document['topic'] !== $category) {
                return false;
            }

            if ($number !== '' && ! Str::contains(Str::lower($document['number']), $number)) {
                return false;
            }

            if ($q === '') {
                return true;
            }

            return Str::contains(Str::lower(implode(' ', [
                $document['key'],
                $document['title'],
                $document['type'],
                $document['number'],
                $document['year'],
                $document['topic'],
                $document['summary'],
                $document['searchable_content'],
            ])), $q);
        })->values();

        $perPage = in_array((int) ($filters['per_page'] ?? 12), [12, 24], true)
            ? (int) ($filters['per_page'] ?? 12)
            : 12;
        $lastPage = max(1, (int) ceil($filtered->count() / $perPage));
        $page = min(max(1, (int) ($filters['page'] ?? 1)), $lastPage);

        return [
            'data' => $filtered->forPage($page, $perPage)->map(fn (array $document) => $this->publicDocument($document))->values()->all(),
            'meta' => [
                'current_page' => $page,
                'last_page' => $lastPage,
                'per_page' => $perPage,
                'total' => $filtered->count(),
                'catalog_total' => $documents->count(),
            ],
            'filters' => ['categories' => $categories],
        ];
    }

    /**
     * @return array{document: array<string, mixed>, chunks: Collection<int, object>}|null
     */
    public function detail(string $key): ?array
    {
        $document = $this->documents()->firstWhere('key', strtoupper(trim($key)));
        if (! $document) {
            return null;
        }

        $chunks = DB::table('knowledge_chunks')
            ->where('document_key', $document['key'])
            ->where('category', 'JDIH')
            ->orderBy('chunk_index')
            ->get();

        return ['document' => $this->publicDocument($document), 'chunks' => $chunks];
    }

    /**
     * @return array{path: string, filename: string}|null
     */
    public function downloadable(string $key): ?array
    {
        $document = $this->documents()->firstWhere('key', strtoupper(trim($key)));
        if (! $document || ! $document['has_pdf']) {
            return null;
        }

        return [
            'path' => $document['file_path'],
            'filename' => Str::slug($document['number'] !== '-' ? $document['number'] : $document['title']).'.pdf',
        ];
    }

    /** @return Collection<int, array<string, mixed>> */
    private function documents(): Collection
    {
        $manifest = $this->manifestService->loadAll();
        $records = $this->dashboardRecordsByKey();

        return $this->jdihChunksByDocument()
            ->map(fn (Collection $chunks, string $key): array => $this->catalogDocument(
                $key,
                $chunks,
                $records->get($key),
                $manifest[$key] ?? [],
            ))
            ->sort(fn (array $a, array $b): int => $this->compareDocuments($a, $b))
            ->values();
    }

    /** @return Collection<string, object> */
    private function dashboardRecordsByKey(): Collection
    {
        return DB::table('dashboard_records')
            ->where('collection', 'documents')
            ->get()
            ->keyBy(fn (object $record) => strtoupper((string) $record->record_key));
    }

    /** @return Collection<string, Collection<int, object>> */
    private function jdihChunksByDocument(): Collection
    {
        return DB::table('knowledge_chunks')
            ->where('category', 'JDIH')
            ->orderBy('chunk_index')
            ->get()
            ->groupBy(fn (object $chunk) => strtoupper((string) $chunk->document_key));
    }

    /**
     * @param  Collection<int, object>  $chunks
     * @param  array<string, mixed>  $entry
     * @return array<string, mixed>
     */
    private function catalogDocument(string $key, Collection $chunks, ?object $record, array $entry): array
    {
        $payload = $record ? (json_decode((string) $record->payload, true) ?: []) : [];
        $first = $chunks->first();
        $filePath = $this->availablePdfPath($record);

        return [
            'key' => $key,
            'title' => $payload['title'] ?? $entry['judul'] ?? $first?->document_name ?? $key,
            'type' => $payload['type'] ?? $entry['jenis'] ?? $first?->document_type ?? 'Peraturan',
            'number' => $this->documentNumber($payload, $first, $entry),
            'year' => (int) ($payload['year'] ?? $entry['tahun'] ?? $first?->document_year ?? 0),
            'category' => 'JDIH',
            'topic' => $payload['topic'] ?? $payload['category'] ?? $entry['kategori'] ?? $first?->topic ?? 'Umum',
            'summary' => $payload['summary'] ?? Str::limit((string) $first?->content, 280),
            'updated' => $payload['updated'] ?? $entry['tanggal_verifikasi'] ?? null,
            'status_berlaku' => $payload['status_berlaku'] ?? $entry['status'] ?? $first?->status_berlaku ?? 'berlaku',
            'diubah_oleh' => $payload['diubah_oleh'] ?? $entry['diubah_oleh'] ?? $first?->diubah_oleh ?? null,
            'dicabut_oleh' => $payload['dicabut_oleh'] ?? $entry['dicabut_oleh'] ?? $first?->dicabut_oleh ?? null,
            'source_page_url' => $this->safeExternalUrl($payload['source_page_url'] ?? $entry['url_halaman'] ?? $first?->source_page_url ?? null),
            'chunk_count' => $chunks->count(),
            'has_pdf' => $filePath !== null,
            'file_path' => $filePath,
            'searchable_content' => $chunks->pluck('content')->implode(' '),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $entry
     */
    private function documentNumber(array $payload, ?object $first, array $entry): mixed
    {
        $number = $payload['number'] ?? $first?->document_number ?? '-';
        if (($number === '-' || trim((string) $number) === '') && $entry !== []) {
            return $this->manifestService->formatDocumentNumber($entry);
        }

        return $number;
    }

    private function availablePdfPath(?object $record): ?string
    {
        $filePath = trim((string) ($record?->file_path ?? ''));
        if ($filePath === ''
            || Str::contains($filePath, ['..', '\\'])
            || ! Str::startsWith($filePath, 'jdih/')
            || ! Storage::disk('local')->exists($filePath)) {
            return null;
        }

        return $filePath;
    }

    /**
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     */
    private function compareDocuments(array $a, array $b): int
    {
        return [$a['status_berlaku'] === 'dicabut' ? 1 : 0, -$a['year'], $a['title']]
            <=> [$b['status_berlaku'] === 'dicabut' ? 1 : 0, -$b['year'], $b['title']];
    }

    /** @param array<string, mixed> $document */
    private function publicDocument(array $document): array
    {
        unset($document['file_path'], $document['searchable_content']);
        $document['detail_url'] = route('jdih.show', ['key' => $document['key']]);
        $document['read_url'] = $document['has_pdf'] ? route('jdih.read', ['key' => $document['key']]) : null;
        $document['download_url'] = $document['has_pdf'] ? route('jdih.download', ['key' => $document['key']]) : null;

        return $document;
    }

    private function safeExternalUrl(mixed $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '' || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        return in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)
            ? $url
            : null;
    }
}
