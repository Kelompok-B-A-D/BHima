<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\User;
use App\Services\AnnouncementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AnnouncementPublicInterfaceTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeAdmin(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'admin', 'is_active' => true])->save();

        return $user;
    }

    private function pdf(string $name = 'dokumen-resmi.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $name,
            "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF"
        );
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_replace([
            'title' => 'Pengumuman Resmi Publik',
            'reference_number' => '100/BHIMA/XII/2026',
            'category' => 'Pengumuman Umum',
            'summary' => 'Ringkasan pengumuman resmi untuk masyarakat.',
            'content' => "Paragraf pertama.\n\nParagraf kedua.",
            'issuer' => 'Sekretariat BHIMA',
            'status' => Announcement::STATUS_PUBLISHED,
            'is_pinned' => false,
            'published_at' => now()->subHour()->toIso8601String(),
            'expires_at' => null,
            'reference_url' => null,
        ], $overrides);
    }

    public function test_public_listing_shows_distinct_empty_states_for_no_data_and_no_filter_matches(): void
    {
        $this->get(route('announcements.index'))
            ->assertOk()
            ->assertSee('Belum ada pengumuman resmi')
            ->assertDontSee('Tidak ada pengumuman yang cocok');

        $this->get(route('announcements.index', ['q' => 'tidak-ada-hasil']))
            ->assertOk()
            ->assertSee('Tidak ada pengumuman yang cocok')
            ->assertSee('Reset Filter Pencarian')
            ->assertDontSee('Belum ada pengumuman resmi');
    }

    public function test_public_listing_enforces_visibility_ordering_filters_pagination_and_xss_safety(): void
    {
        Storage::fake('local');
        $now = Carbon::create(2026, 12, 28, 12, 0, 0);
        Carbon::setTestNow($now);
        $admin = $this->makeAdmin();
        $service = app(AnnouncementService::class);

        $pinned = $service->create($this->payload([
            'title' => '<script>alert(1)</script> Pengumuman Penting',
            'reference_number' => '001/BHIMA/XII/2026',
            'category' => 'Regulasi Baru',
            'is_pinned' => true,
            'published_at' => $now->copy()->subDays(5)->toIso8601String(),
        ]), $admin, $this->pdf('penting.pdf'));

        $scheduledDue = $service->create($this->payload([
            'title' => 'Pengumuman Terjadwal Aktif',
            'reference_number' => '002/BHIMA/XII/2026',
            'category' => 'Jadwal Layanan',
            'status' => Announcement::STATUS_SCHEDULED,
            'published_at' => $now->copy()->subMinute()->toIso8601String(),
        ]), $admin);

        // Hidden items
        $service->create($this->payload(['title' => 'Rahasia Draf', 'status' => Announcement::STATUS_DRAFT]), $admin);
        $service->create($this->payload(['title' => 'Rahasia Arsip', 'status' => Announcement::STATUS_ARCHIVED]), $admin);
        $service->create($this->payload([
            'title' => 'Belum Tayang Jadwal',
            'status' => Announcement::STATUS_SCHEDULED,
            'published_at' => $now->copy()->addHour()->toIso8601String(),
        ]), $admin);
        $service->create($this->payload([
            'title' => 'Sudah Kedaluwarsa',
            'published_at' => $now->copy()->subWeek()->toIso8601String(),
            'expires_at' => $now->copy()->subMinute()->toIso8601String(),
        ]), $admin);
        $deleted = $service->create($this->payload(['title' => 'Sudah Dihapus Lunak']), $admin);
        $service->softDelete($deleted, $admin);

        $this->get(route('announcements.index'))
            ->assertOk()
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt; Pengumuman Penting', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSeeInOrder(['Pengumuman Penting', 'Pengumuman Terjadwal Aktif'])
            ->assertSee('Penting')
            ->assertSee('PDF Tersedia')
            ->assertDontSee($pinned->attachment_path)
            ->assertDontSee('Rahasia Draf')
            ->assertDontSee('Rahasia Arsip')
            ->assertDontSee('Belum Tayang Jadwal')
            ->assertDontSee('Sudah Kedaluwarsa')
            ->assertDontSee('Sudah Dihapus Lunak');

        $this->get(route('announcements.index', ['category' => 'Regulasi Baru']))
            ->assertOk()
            ->assertSee('001/BHIMA/XII/2026')
            ->assertDontSee('002/BHIMA/XII/2026');

        $this->get(route('announcements.index', ['q' => '002/BHIMA']))
            ->assertOk()
            ->assertSee($scheduledDue->title)
            ->assertDontSee('001/BHIMA/XII/2026');

        // Pagination (12 per page)
        for ($i = 1; $i <= 12; $i++) {
            $service->create($this->payload([
                'title' => sprintf('Pengumuman Ekstra %02d', $i),
                'reference_number' => sprintf('E-%02d/BHIMA/XII/2026', $i),
            ]), $admin);
        }

        $this->get(route('announcements.index'))
            ->assertOk()
            ->assertViewHas('announcements', fn ($p) => $p->count() === 12 && $p->total() === 14)
            ->assertSee('page=2', false);

        $this->get(route('announcements.index', ['page' => 2]))
            ->assertOk()
            ->assertViewHas('announcements', fn ($p) => $p->count() === 2);
    }

    public function test_public_detail_handles_visibility_safe_urls_xss_and_secure_attachment_download(): void
    {
        Storage::fake('local');
        $now = Carbon::create(2026, 12, 28, 12, 0, 0);
        Carbon::setTestNow($now);
        $admin = $this->makeAdmin();
        $service = app(AnnouncementService::class);

        $active = $service->create($this->payload([
            'title' => 'Detail <script>xss()</script> Resmi',
            'reference_number' => '200/BHIMA/XII/2026',
            'summary' => 'Ringkasan <b>teks biasa</b>',
            'content' => "Baris 1\n<script>bad()</script>\nBaris 2",
            'reference_url' => 'https://jdih.bphn.go.id/peraturan',
            'expires_at' => $now->copy()->addDays(7)->toIso8601String(),
            'is_pinned' => true,
        ]), $admin, $this->pdf('pengumuman-200.pdf'));

        $this->get(route('announcements.show', $active->slug))
            ->assertOk()
            ->assertSee('&lt;script&gt;xss()&lt;/script&gt;', false)
            ->assertSee('&lt;b&gt;teks biasa&lt;/b&gt;', false)
            ->assertSee('&lt;script&gt;bad()&lt;/script&gt;', false)
            ->assertDontSee('<script>xss()</script>', false)
            ->assertDontSee('<script>bad()</script>', false)
            ->assertSee('whitespace-pre-wrap', false)
            ->assertSee('Pengumuman Penting')
            ->assertSee('200/BHIMA/XII/2026')
            ->assertSee('rel="noopener noreferrer"', false)
            ->assertSee('https://jdih.bphn.go.id/peraturan', false)
            ->assertSee('pengumuman-200.pdf')
            ->assertSee(route('announcements.download', $active->slug), false)
            ->assertSee(route('announcements.index'), false)
            ->assertDontSee($active->attachment_path)
            ->assertDontSee('storage/app/private');

        $download = $this->get(route('announcements.download', $active->slug))
            ->assertOk();
        $this->assertSame('application/pdf', $download->headers->get('Content-Type'));
        $this->assertSame('nosniff', $download->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('private', (string) $download->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', (string) $download->headers->get('Cache-Control'));

        // Internal relative reference_url works without target="_blank"
        $internalRef = $service->create($this->payload([
            'title' => 'Rujukan Internal',
            'reference_url' => '/rujukan/JDIH-001',
        ]), $admin);
        $this->get(route('announcements.show', $internalRef->slug))
            ->assertOk()
            ->assertSee('href="/rujukan/JDIH-001"', false)
            ->assertDontSee('rel="noopener noreferrer"', false);

        // Unsafe reference_url written directly to DB must NOT be rendered as an anchor href
        $unsafeRef = Announcement::create($this->payload([
            'title' => 'Rujukan Berbahaya',
            'reference_url' => 'javascript:alert(1)',
        ]));
        $this->get(route('announcements.show', $unsafeRef->slug))
            ->assertOk()
            ->assertDontSee('href="javascript:alert(1)"', false);

        // Hidden records return 404 without leaking title
        $draft = $service->create($this->payload([
            'title' => 'Rahasia Internal Draft',
            'status' => Announcement::STATUS_DRAFT,
        ]), $admin, $this->pdf('rahasia.pdf'));

        $this->get(route('announcements.show', $draft->slug))
            ->assertNotFound()
            ->assertDontSee('Rahasia Internal Draft');
        $this->get(route('announcements.download', $draft->slug))->assertNotFound();
    }

    public function test_homepage_integrates_dynamic_announcements_and_preserves_existing_sections_and_anchors(): void
    {
        $now = Carbon::create(2026, 12, 28, 12, 0, 0);
        Carbon::setTestNow($now);

        // Empty state on homepage
        $this->get(route('consultation.home'))
            ->assertOk()
            ->assertSee('id="pengumuman"', false)
            ->assertSee('id="anggaran"', false)
            ->assertSee('id="peraturan"', false)
            ->assertSee('scroll-mt-24', false)
            ->assertSee('scroll-mt-28', false)
            ->assertSee('Pengumuman Resmi Terbaru')
            ->assertSee('Rujukan Regulasi &amp; Pengumuman Resmi', false)
            ->assertSee('Belum ada pengumuman resmi yang sedang tayang')
            ->assertSee(route('announcements.index'), false)
            ->assertSee('Kawal Anggaran Kelurahan di Wilayah Anda')
            ->assertSee('Layanan Administrasi Populer');

        $admin = $this->makeAdmin();
        $service = app(AnnouncementService::class);

        $pinned = $service->create($this->payload([
            'title' => 'Prioritas Beranda',
            'is_pinned' => true,
            'published_at' => $now->copy()->subDays(10)->toIso8601String(),
        ]), $admin);

        $recent1 = $service->create($this->payload([
            'title' => 'Terbaru Satu',
            'published_at' => $now->copy()->subHours(1)->toIso8601String(),
        ]), $admin);

        $recent2 = $service->create($this->payload([
            'title' => 'Terbaru Dua',
            'published_at' => $now->copy()->subHours(2)->toIso8601String(),
        ]), $admin);

        $service->create($this->payload([
            'title' => 'Keempat Tidak Tampil',
            'published_at' => $now->copy()->subHours(3)->toIso8601String(),
        ]), $admin);

        $service->create($this->payload([
            'title' => 'Draf Beranda Tersembunyi',
            'status' => Announcement::STATUS_DRAFT,
        ]), $admin);

        $this->get(route('consultation.home'))
            ->assertOk()
            ->assertSeeInOrder(['Prioritas Beranda', 'Terbaru Satu', 'Terbaru Dua'])
            ->assertSee(route('announcements.show', $pinned->slug), false)
            ->assertSee(route('announcements.show', $recent1->slug), false)
            ->assertSee(route('announcements.show', $recent2->slug), false)
            ->assertDontSee('Keempat Tidak Tampil')
            ->assertDontSee('Draf Beranda Tersembunyi');
    }

    public function test_public_detail_does_not_render_data_scheme_reference_url_as_link(): void
    {
        $announcement = Announcement::create($this->payload([
            'title' => 'Pengumuman URL Data Scheme',
            'reference_url' => 'data:text/html,<script>alert(1)</script>',
        ]));

        $this->get(route('announcements.show', $announcement->slug))
            ->assertOk()
            ->assertDontSee('href="data:', false)
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_public_pagination_preserves_search_and_category_query_strings(): void
    {
        $admin = $this->makeAdmin();
        $service = app(AnnouncementService::class);

        for ($i = 1; $i <= 14; $i++) {
            $service->create($this->payload([
                'title' => sprintf('Info Warga %02d', $i),
                'category' => 'Layanan Publik',
            ]), $admin);
        }

        $service->create($this->payload([
            'title' => 'Info Warga Kategori Lain',
            'category' => 'Regulasi Baru',
        ]), $admin);
        $service->create($this->payload([
            'title' => 'Judul Tidak Cocok',
            'category' => 'Layanan Publik',
        ]), $admin);

        $response = $this->get(route('announcements.index', [
            'q' => 'Info Warga',
            'category' => 'Layanan Publik',
        ]))
            ->assertOk()
            ->assertViewHas('announcements', fn ($p) => $p->count() === 12 && $p->total() === 14);

        $nextPageUrl = $response->viewData('announcements')->nextPageUrl();
        $this->assertNotNull($nextPageUrl);
        $this->assertStringContainsString('q=Info%20Warga', $nextPageUrl);
        $this->assertStringContainsString('category=Layanan%20Publik', $nextPageUrl);
        $this->assertStringContainsString('page=2', $nextPageUrl);

        $this->get($nextPageUrl)
            ->assertOk()
            ->assertViewHas('announcements', fn ($p) => $p->count() === 2 && $p->total() === 14)
            ->assertDontSee('Info Warga Kategori Lain')
            ->assertDontSee('Judul Tidak Cocok');
    }
}
