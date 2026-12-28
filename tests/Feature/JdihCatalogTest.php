<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class JdihCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_catalog_only_lists_indexed_jdih_documents_and_renders_states(): void
    {
        $this->createDocument('JDIH-901', 'UU No. 14 Tahun 2008', 'Keterbukaan Informasi', 'Informasi publik wajib tersedia.');
        $this->createRecord('JDIH-902', 'Dokumen belum terindeks', null);

        $this->get(route('jdih.index'))
            ->assertOk()
            ->assertSee('Katalog peraturan')
            ->assertSee('UU No. 14 Tahun 2008')
            ->assertDontSee('Dokumen belum terindeks')
            ->assertSee('data-catalog-loading', false)
            ->assertSee('data-catalog-empty', false)
            ->assertSee('data-catalog-error', false);
    }

    public function test_api_searches_and_filters_without_exposing_private_storage_path(): void
    {
        $this->createDocument('JDIH-901', 'UU No. 14 Tahun 2008', 'Keterbukaan Informasi', 'Informasi publik wajib tersedia.');
        $this->createDocument('JDIH-903', 'UU No. 25 Tahun 2009', 'Pelayanan Publik', 'Standar pelayanan dan pengaduan.');

        $response = $this->getJson(route('jdih.search', [
            'q' => 'informasi publik',
            'category' => 'Keterbukaan Informasi',
            'number' => '14',
        ]));

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.key', 'JDIH-901')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonMissingPath('data.0.file_path')
            ->assertJsonStructure(['data' => [['detail_url', 'read_url', 'download_url']], 'meta', 'filters']);

        $this->getJson(route('jdih.search', ['q' => str_repeat('a', 101)]))->assertUnprocessable();
    }

    public function test_detail_legacy_reference_read_and_download_use_indexed_private_pdf(): void
    {
        $this->createDocument('JDIH-901', 'UU No. 14 Tahun 2008', 'Keterbukaan Informasi', 'Informasi publik wajib tersedia.', true);

        $this->get(route('jdih.show', ['key' => 'JDIH-901']))
            ->assertOk()
            ->assertSee('Informasi publik wajib tersedia.')
            ->assertSee(route('jdih.read', ['key' => 'JDIH-901']))
            ->assertSee(route('jdih.download', ['key' => 'JDIH-901']));

        $this->get(route('consultation.reference', ['key' => 'JDIH-901']))
            ->assertOk()
            ->assertSee('Kembali ke Katalog JDIH');

        $this->get(route('jdih.read', ['key' => 'JDIH-901']))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'inline; filename=uu-no-14-tahun-2008.pdf');

        $this->get(route('jdih.download', ['key' => 'JDIH-901']))
            ->assertOk()
            ->assertDownload('uu-no-14-tahun-2008.pdf');
    }

    public function test_api_paginates_documents_without_duplicates(): void
    {
        foreach (range(1, 13) as $index) {
            $this->createDocument(
                'JDIH-'.str_pad((string) (900 + $index), 3, '0', STR_PAD_LEFT),
                'UU No. '.$index.' Tahun 2020',
                'Pelayanan Publik',
                'Isi peraturan nomor '.$index,
            );
        }

        $firstPage = $this->getJson(route('jdih.search'))->assertOk();
        $secondPage = $this->getJson(route('jdih.search', ['page' => 2]))->assertOk();

        $this->assertCount(12, $firstPage->json('data'));
        $this->assertCount(1, $secondPage->json('data'));
        $this->assertSame(13, $firstPage->json('meta.total'));
        $this->assertEmpty(array_intersect(
            array_column($firstPage->json('data'), 'key'),
            array_column($secondPage->json('data'), 'key'),
        ));
    }

    public function test_unavailable_or_unindexed_documents_cannot_be_read_publicly(): void
    {
        $this->createDocument('JDIH-901', 'UU No. 14 Tahun 2008', 'Keterbukaan Informasi', 'Informasi publik wajib tersedia.');
        $this->createRecord('JDIH-902', 'Dokumen belum terindeks', 'jdih/JDIH-902.pdf');
        Storage::disk('local')->put('jdih/JDIH-902.pdf', '%PDF-private');

        $this->get(route('jdih.read', ['key' => 'JDIH-901']))->assertNotFound();
        $this->get(route('jdih.download', ['key' => 'JDIH-902']))->assertNotFound();
        $this->get(route('jdih.show', ['key' => '../.env']))->assertNotFound();
    }

    public function test_catalog_uses_indexed_chunks_when_dashboard_record_is_missing(): void
    {
        $this->createDocument('JDIH-901', 'UU No. 14 Tahun 2008', 'Keterbukaan Informasi', 'Isi chunk pertama.');

        $secondChunk = (array) DB::table('knowledge_chunks')->where('document_key', 'JDIH-901')->first();
        unset($secondChunk['id']);
        $secondChunk['chunk_index'] = 1;
        $secondChunk['chunk_hash'] = hash('sha256', 'JDIH-901-second');
        $secondChunk['content'] = 'Frasa unik pada chunk kedua.';
        DB::table('knowledge_chunks')->insert($secondChunk);
        DB::table('dashboard_records')->where('record_key', 'JDIH-901')->delete();

        $this->getJson(route('jdih.search', ['q' => 'frasa unik pada chunk kedua']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.key', 'JDIH-901')
            ->assertJsonPath('data.0.title', 'Peraturan tentang Keterbukaan Informasi')
            ->assertJsonPath('data.0.number', 'UU No. 14 Tahun 2008')
            ->assertJsonPath('data.0.summary', 'Isi chunk pertama.')
            ->assertJsonPath('data.0.chunk_count', 2)
            ->assertJsonMissingPath('data.0.searchable_content');
    }

    private function createDocument(string $key, string $number, string $topic, string $content, bool $withPdf = false): void
    {
        $path = $withPdf ? 'jdih/'.$key.'.pdf' : null;
        $recordId = $this->createRecord($key, $number, $path, $topic, $content);
        if ($path) {
            Storage::disk('local')->put($path, '%PDF-1.4 test document');
        }

        DB::table('knowledge_chunks')->insert([
            'record_id' => $recordId,
            'document_key' => $key,
            'chunk_index' => 0,
            'chunk_hash' => hash('sha256', $key.$content),
            'document_name' => 'Peraturan tentang '.$topic,
            'document_type' => 'Undang-Undang',
            'document_number' => $number,
            'document_year' => (int) substr($number, -4),
            'article_label' => 'Pasal 1',
            'source_url' => '/rujukan/'.$key.'#pasal-1',
            'category' => 'JDIH',
            'topic' => $topic,
            'content' => $content,
            'keywords' => strtolower($topic),
            'embedding' => json_encode([0.1, 0.2]),
            'status_berlaku' => 'berlaku',
            'source_page_url' => 'https://peraturan.bpk.go.id/',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createRecord(string $key, string $title, ?string $path, string $topic = 'Umum', string $summary = 'Ringkasan'): int
    {
        return (int) DB::table('dashboard_records')->insertGetId([
            'collection' => 'documents',
            'record_key' => $key,
            'payload' => json_encode([
                'id' => $key,
                'title' => $title,
                'type' => 'Undang-Undang',
                'number' => $title,
                'year' => (int) substr($title, -4),
                'category' => $topic,
                'summary' => $summary,
                'status' => 'Terindeks',
                'source_page_url' => 'https://peraturan.bpk.go.id/',
            ]),
            'file_path' => $path,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
