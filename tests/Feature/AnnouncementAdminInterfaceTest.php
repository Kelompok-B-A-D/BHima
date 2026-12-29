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

class AnnouncementAdminInterfaceTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeUser(string $role = 'admin', bool $active = true): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'is_active' => $active])->save();

        return $user;
    }

    private function pdf(string $name = 'lampiran-resmi.pdf'): UploadedFile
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
            'title' => 'Pengumuman Resmi Uji UI',
            'reference_number' => '001/BHIMA/XII/2026',
            'category' => 'Pengumuman Umum',
            'summary' => 'Ringkasan pengumuman uji antarmuka.',
            'content' => "Baris pertama.\nBaris kedua.",
            'issuer' => 'Sekretariat BHIMA',
            'status' => Announcement::STATUS_DRAFT,
            'is_pinned' => false,
            'published_at' => null,
            'expires_at' => null,
            'reference_url' => null,
        ], $overrides);
    }

    public function test_admin_index_renders_empty_state_navigation_and_no_force_delete(): void
    {
        $admin = $this->makeUser('admin');
        $this->actingAs($admin);

        $this->get(route('admin.announcements.index'))
            ->assertOk()
            ->assertSee('Kelola pengumuman resmi')
            ->assertSee('Pengumuman Resmi')
            ->assertSee('Belum ada pengumuman yang cocok')
            ->assertSee(route('admin.announcements.create'), false)
            ->assertDontSee('force-delete')
            ->assertDontSee('Hapus permanen');

        // Existing /admin/konten also shows Pengumuman Resmi link for admin and keeps active state on Transparansi Layanan.
        $this->get(route('services.manage'))
            ->assertOk()
            ->assertSee(route('admin.announcements.index'), false)
            ->assertSee('Pengumuman Resmi');
    }

    public function test_guest_and_verifier_cannot_access_admin_announcement_views(): void
    {
        $this->get(route('admin.announcements.index'))->assertRedirect('/login');
        $this->get(route('admin.announcements.create'))->assertRedirect('/login');

        $verifier = $this->makeUser('verifikator');
        $this->actingAs($verifier);

        $this->get(route('admin.announcements.index'))->assertForbidden();
        $this->get(route('admin.announcements.create'))->assertForbidden();
    }

    public function test_admin_index_shows_real_visibility_state_escapes_xss_and_hides_private_path(): void
    {
        Storage::fake('local');
        $now = Carbon::create(2026, 12, 20, 12, 0, 0);
        Carbon::setTestNow($now);
        $admin = $this->makeUser('admin');
        $service = app(AnnouncementService::class);

        $scheduledDue = $service->create($this->payload([
            'title' => '<script>alert(1)</script> Pengumuman Terjadwal',
            'reference_number' => '010/BHIMA/XII/2026',
            'category' => 'Regulasi Baru',
            'status' => Announcement::STATUS_SCHEDULED,
            'is_pinned' => true,
            'published_at' => $now->copy()->subMinute()->toIso8601String(),
        ]), $admin, $this->pdf('dokumen-resmi.pdf'));

        $expired = $service->create($this->payload([
            'title' => 'Pengumuman Kedaluwarsa',
            'reference_number' => '011/BHIMA/XII/2026',
            'category' => 'Jadwal Layanan',
            'status' => Announcement::STATUS_PUBLISHED,
            'published_at' => $now->copy()->subWeek()->toIso8601String(),
            'expires_at' => $now->copy()->subMinute()->toIso8601String(),
        ]), $admin);

        $this->actingAs($admin);

        $this->get(route('admin.announcements.index'))
            ->assertOk()
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt; Pengumuman Terjadwal', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('Disematkan')
            ->assertSee('Dijadwalkan')
            ->assertSee('Tayang publik otomatis (jadwal tercapai)')
            ->assertSee('Kedaluwarsa (tidak tampil publik)')
            ->assertSee('dokumen-resmi.pdf')
            ->assertSee(route('announcements.download', $scheduledDue->slug), false)
            ->assertDontSee($scheduledDue->attachment_path)
            ->assertDontSee('storage/app/private');

        // Filters supported by backend
        $this->get(route('admin.announcements.index', ['category' => 'Regulasi Baru']))
            ->assertOk()
            ->assertSee('010/BHIMA/XII/2026')
            ->assertDontSee('011/BHIMA/XII/2026');

        $this->get(route('admin.announcements.index', ['status' => Announcement::STATUS_PUBLISHED]))
            ->assertOk()
            ->assertSee('011/BHIMA/XII/2026')
            ->assertDontSee('010/BHIMA/XII/2026');

        $this->get(route('admin.announcements.index', ['q' => '011/BHIMA']))
            ->assertOk()
            ->assertSee($expired->title)
            ->assertDontSee('010/BHIMA/XII/2026');
    }

    public function test_admin_create_edit_validation_soft_delete_and_restore_views(): void
    {
        Storage::fake('local');
        $admin = $this->makeUser('admin');
        $this->actingAs($admin);

        // Create view renders all 6 official categories and 4 statuses
        $createResponse = $this->get(route('admin.announcements.create'))->assertOk();
        foreach (Announcement::CATEGORIES as $category) {
            $createResponse->assertSee($category);
        }
        foreach (Announcement::STATUS_LABELS as $label) {
            $createResponse->assertSee($label);
        }

        // Invalid submission keeps old input and shows validation errors
        $this->from(route('admin.announcements.create'))
            ->post(route('admin.announcements.store'), $this->payload([
                'title' => 'Judul Uji Gagal Validasi',
                'status' => Announcement::STATUS_PUBLISHED,
                'reference_number' => '',
            ]))
            ->assertRedirect(route('admin.announcements.create'))
            ->assertSessionHasErrors('reference_number');

        $this->get(route('admin.announcements.create'))
            ->assertOk()
            ->assertSee('Judul Uji Gagal Validasi')
            ->assertSee('Kolom nomor surat/pengumuman wajib diisi.');

        // Valid creation redirects to index and renders flash message
        $this->post(route('admin.announcements.store'), $this->payload([
            'title' => 'Pengumuman Baru Valid',
            'status' => Announcement::STATUS_DRAFT,
            'attachment' => $this->pdf('awal.pdf'),
        ]))->assertRedirect(route('admin.announcements.index'));

        $announcement = Announcement::firstOrFail();

        $this->get(route('admin.announcements.index'))
            ->assertOk()
            ->assertSee('Pengumuman Resmi', false)
            ->assertSee('Pengumuman Baru Valid');

        // Edit view shows slug, attachment name (no path), remove checkbox
        $this->get(route('admin.announcements.edit', $announcement))
            ->assertOk()
            ->assertSee($announcement->slug)
            ->assertSee('awal.pdf')
            ->assertSee('remove_attachment')
            ->assertDontSee($announcement->attachment_path);

        // Archived edit view restricts transition options (cannot jump directly to published/scheduled)
        app(AnnouncementService::class)->updateStatus($announcement, ['status' => Announcement::STATUS_ARCHIVED], $admin);
        $this->get(route('admin.announcements.edit', $announcement->fresh()))
            ->assertOk()
            ->assertSee('<option value="archived"', false)
            ->assertSee('<option value="draft"', false)
            ->assertDontSee('<option value="published"', false)
            ->assertDontSee('<option value="scheduled"', false);

        // Soft delete & trashed tab & restore
        $this->delete(route('admin.announcements.destroy', $announcement))
            ->assertRedirect(route('admin.announcements.index'));

        $this->get(route('admin.announcements.index'))
            ->assertOk()
            ->assertDontSee('Pengumuman Baru Valid');

        $this->get(route('admin.announcements.index', ['trashed' => '1']))
            ->assertOk()
            ->assertSee('Pengumuman Baru Valid')
            ->assertSee('Pulihkan');

        $this->patch(route('admin.announcements.restore', $announcement->id))
            ->assertRedirect(route('admin.announcements.index', ['trashed' => '1']));

        $this->get(route('admin.announcements.index'))
            ->assertOk()
            ->assertSee('Pengumuman Baru Valid');
    }

    public function test_admin_index_paginates_twelve_records_per_page(): void
    {
        $admin = $this->makeUser('admin');
        $service = app(AnnouncementService::class);

        for ($i = 1; $i <= 14; $i++) {
            $service->create($this->payload([
                'title' => sprintf('Pengumuman Pagination %02d', $i),
            ]), $admin);
        }

        $this->actingAs($admin);

        $this->get(route('admin.announcements.index'))
            ->assertOk()
            ->assertViewHas('announcements', fn ($p) => $p->count() === 12 && $p->total() === 14)
            ->assertSee('page=2', false);

        $this->get(route('admin.announcements.index', ['page' => 2]))
            ->assertOk()
            ->assertViewHas('announcements', fn ($p) => $p->count() === 2);
    }

    public function test_admin_pagination_preserves_search_and_category_query_strings(): void
    {
        $admin = $this->makeUser('admin');
        $service = app(AnnouncementService::class);

        for ($i = 1; $i <= 14; $i++) {
            $service->create($this->payload([
                'title' => sprintf('Surat Target %02d', $i),
                'category' => 'Regulasi Baru',
            ]), $admin);
        }

        // Distractor rows that must remain excluded across pages
        $service->create($this->payload([
            'title' => 'Surat Target Lain Kategori',
            'category' => 'Layanan Publik',
        ]), $admin);
        $service->create($this->payload([
            'title' => 'Pemberitahuan Berbeda',
            'category' => 'Regulasi Baru',
        ]), $admin);

        $this->actingAs($admin);

        $response = $this->get(route('admin.announcements.index', [
            'q' => 'Surat Target',
            'category' => 'Regulasi Baru',
        ]))
            ->assertOk()
            ->assertViewHas('announcements', fn ($p) => $p->count() === 12 && $p->total() === 14);

        $nextPageUrl = $response->viewData('announcements')->nextPageUrl();
        $this->assertNotNull($nextPageUrl);
        $this->assertStringContainsString('q=Surat%20Target', $nextPageUrl);
        $this->assertStringContainsString('category=Regulasi%20Baru', $nextPageUrl);
        $this->assertStringContainsString('page=2', $nextPageUrl);

        $this->get($nextPageUrl)
            ->assertOk()
            ->assertViewHas('announcements', fn ($p) => $p->count() === 2 && $p->total() === 14)
            ->assertDontSee('Surat Target Lain Kategori')
            ->assertDontSee('Pemberitahuan Berbeda');
    }

    public function test_admin_trashed_filter_isolates_deleted_items_and_exposes_only_restore_action(): void
    {
        $admin = $this->makeUser('admin');
        $service = app(AnnouncementService::class);

        $active = $service->create($this->payload([
            'title' => 'Arsip Aktif Cocok',
            'category' => 'Regulasi Baru',
        ]), $admin);

        $matchingTrashed = $service->create($this->payload([
            'title' => 'Arsip Terhapus Cocok',
            'category' => 'Regulasi Baru',
        ]), $admin);
        $service->softDelete($matchingTrashed, $admin);

        $otherTrashed = $service->create($this->payload([
            'title' => 'Arsip Terhapus Beda Kategori',
            'category' => 'Layanan Publik',
        ]), $admin);
        $service->softDelete($otherTrashed, $admin);

        $this->actingAs($admin);

        $response = $this->get(route('admin.announcements.index', [
            'trashed' => '1',
            'q' => 'Arsip',
            'category' => 'Regulasi Baru',
        ]))
            ->assertOk()
            ->assertSee($matchingTrashed->title)
            ->assertDontSee($active->title)
            ->assertDontSee($otherTrashed->title);

        $html = $response->getContent();
        $this->assertMatchesRegularExpression('/<tbody>(.*?)<\/tbody>/s', $html);
        preg_match('/<tbody>(.*?)<\/tbody>/s', $html, $matches);
        $tbody = $matches[1];

        $this->assertStringContainsString('Pulihkan', $tbody);
        $this->assertStringNotContainsString(route('admin.announcements.edit', $matchingTrashed), $tbody);
        $this->assertStringNotContainsString('data-open-status', $tbody);
        $this->assertStringNotContainsString('data-open-delete', $tbody);
    }

    public function test_admin_search_escapes_sql_like_wildcards_literally(): void
    {
        $admin = $this->makeUser('admin');
        $service = app(AnnouncementService::class);

        $percentMatch = $service->create($this->payload(['title' => 'Capaian 100% Transparan']), $admin);
        $percentDistractor = $service->create($this->payload(['title' => 'Capaian 1000 Transparan']), $admin);
        $underscoreMatch = $service->create($this->payload(['title' => 'Lampiran kode_01']), $admin);
        $underscoreDistractor = $service->create($this->payload(['title' => 'Lampiran kodeA01']), $admin);

        $this->actingAs($admin);

        $this->get(route('admin.announcements.index', ['q' => '100%']))
            ->assertOk()
            ->assertSee($percentMatch->title)
            ->assertDontSee($percentDistractor->title);

        $this->get(route('admin.announcements.index', ['q' => 'kode_01']))
            ->assertOk()
            ->assertSee($underscoreMatch->title)
            ->assertDontSee($underscoreDistractor->title);
    }
}
