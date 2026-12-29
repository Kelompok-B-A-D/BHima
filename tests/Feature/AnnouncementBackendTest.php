<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\User;
use App\Services\AnnouncementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class AnnouncementBackendTest extends TestCase
{
    use RefreshDatabase;

    private string $stubViewPath;

    protected function setUp(): void
    {
        parent::setUp();

        // Temporary stub views allow testing full GET routing & view data before PHASE 4 Blade UI exists.
        $this->stubViewPath = sys_get_temp_dir().'/bhima-announcement-stubs-'.uniqid('', true);
        File::makeDirectory($this->stubViewPath.'/announcements', 0755, true);
        File::makeDirectory($this->stubViewPath.'/admin/announcements', 0755, true);
        File::put($this->stubViewPath.'/announcements/index.blade.php', '{{ $announcements->total() }}');
        File::put($this->stubViewPath.'/announcements/show.blade.php', '{{ $announcement->title }}');
        File::put($this->stubViewPath.'/admin/announcements/index.blade.php', '{{ $announcements->total() }}');
        File::put($this->stubViewPath.'/admin/announcements/form.blade.php', '{{ $announcement?->title ?? "NEW" }}');

        view()->getFinder()->prependLocation($this->stubViewPath);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        if (isset($this->stubViewPath) && File::isDirectory($this->stubViewPath)) {
            File::deleteDirectory($this->stubViewPath);
        }
        parent::tearDown();
    }

    private function makeUser(string $role = 'admin', bool $active = true): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'is_active' => $active])->save();

        return $user;
    }

    private function pdf(string $name = 'surat-resmi.pdf'): UploadedFile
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
            'title' => 'Pengumuman Jadwal Pelayanan',
            'reference_number' => null,
            'category' => 'Jadwal Layanan',
            'summary' => 'Ringkasan jadwal pelayanan masyarakat.',
            'content' => "Pelayanan dibuka Senin sampai Jumat.\n\nTidak dipungut biaya.",
            'issuer' => 'Sekretariat BHIMA',
            'status' => Announcement::STATUS_DRAFT,
            'is_pinned' => false,
            'published_at' => null,
            'expires_at' => null,
            'reference_url' => null,
        ], $overrides);
    }

    public function test_routes_are_registered_without_force_delete_or_catch_all_conflict(): void
    {
        $this->assertTrue(Route::has('announcements.index'));
        $this->assertTrue(Route::has('announcements.show'));
        $this->assertTrue(Route::has('announcements.download'));
        $this->assertTrue(Route::has('admin.announcements.index'));
        $this->assertTrue(Route::has('admin.announcements.create'));
        $this->assertTrue(Route::has('admin.announcements.store'));
        $this->assertTrue(Route::has('admin.announcements.edit'));
        $this->assertTrue(Route::has('admin.announcements.update'));
        $this->assertTrue(Route::has('admin.announcements.status'));
        $this->assertTrue(Route::has('admin.announcements.destroy'));
        $this->assertTrue(Route::has('admin.announcements.restore'));
        $this->assertFalse(Route::has('admin.announcements.force-delete'));

        $this->actingAs($this->makeUser('admin'));
        $this->get('/admin/pengumuman')->assertOk();
        $this->get('/admin/pengumuman/tambah')->assertOk()->assertSee('NEW');
    }

    public function test_guests_verifiers_and_inactive_admins_cannot_manage_announcements(): void
    {
        Storage::fake('local');
        $admin = $this->makeUser('admin');
        $service = app(AnnouncementService::class);
        $draft = $service->create($this->payload(['status' => Announcement::STATUS_DRAFT]), $admin, $this->pdf());

        $this->get('/admin/pengumuman')->assertRedirect('/login');
        $this->post('/admin/pengumuman', $this->payload())->assertRedirect('/login');
        $this->get('/pengumuman/'.$draft->slug.'/lampiran')->assertNotFound();

        foreach ([['verifikator', true], ['admin', false]] as [$role, $active]) {
            $user = $this->makeUser($role, $active);
            $this->actingAs($user);

            $this->get('/admin/pengumuman')->assertForbidden();
            $this->get('/admin/pengumuman/tambah')->assertForbidden();
            $this->get('/admin/pengumuman/'.$draft->id.'/edit')->assertForbidden();
            $this->post('/admin/pengumuman', $this->payload())->assertForbidden();
            $this->put('/admin/pengumuman/'.$draft->id, $this->payload())->assertForbidden();
            $this->patch('/admin/pengumuman/'.$draft->id.'/status', ['status' => Announcement::STATUS_ARCHIVED])->assertForbidden();
            $this->delete('/admin/pengumuman/'.$draft->id)->assertForbidden();
            $this->patch('/admin/pengumuman/'.$draft->id.'/pulihkan')->assertForbidden();
            $this->get('/pengumuman/'.$draft->slug.'/lampiran')->assertNotFound();
        }

        $this->assertDatabaseCount('announcements', 1);
    }

    public function test_reference_number_is_optional_for_draft_and_archived_but_required_for_scheduled_and_published(): void
    {
        $this->actingAs($this->makeUser('admin'));

        $this->post('/admin/pengumuman', $this->payload(['status' => Announcement::STATUS_DRAFT, 'reference_number' => '']))
            ->assertRedirect(route('admin.announcements.index'));
        $draft = Announcement::firstOrFail();
        $this->assertNull($draft->reference_number);

        $this->post('/admin/pengumuman', $this->payload(['status' => Announcement::STATUS_ARCHIVED, 'reference_number' => '']))
            ->assertRedirect(route('admin.announcements.index'));

        $this->postJson('/admin/pengumuman', $this->payload([
            'status' => Announcement::STATUS_PUBLISHED,
            'reference_number' => '',
        ]))->assertUnprocessable()->assertJsonValidationErrors('reference_number');

        $this->postJson('/admin/pengumuman', $this->payload([
            'status' => Announcement::STATUS_SCHEDULED,
            'reference_number' => '   ',
            'published_at' => now()->addDay()->toIso8601String(),
        ]))->assertUnprocessable()->assertJsonValidationErrors('reference_number');

        $this->patchJson('/admin/pengumuman/'.$draft->id.'/status', [
            'status' => Announcement::STATUS_PUBLISHED,
        ])->assertUnprocessable()->assertJsonValidationErrors('reference_number');

        $this->patch('/admin/pengumuman/'.$draft->id.'/status', [
            'status' => Announcement::STATUS_PUBLISHED,
            'reference_number' => '100/BHIMA/XII/2026',
        ])->assertRedirect(route('admin.announcements.index'));

        $this->assertSame(Announcement::STATUS_PUBLISHED, $draft->fresh()->status);
        $this->assertSame('100/BHIMA/XII/2026', $draft->fresh()->reference_number);
    }

    public function test_admin_crud_attachment_lifecycle_soft_delete_restore_and_audit_log(): void
    {
        Storage::fake('local');
        $admin = $this->makeUser('admin');
        $this->actingAs($admin);

        // Create draft with PDF
        $this->post('/admin/pengumuman', $this->payload([
            'reference_url' => '/rujukan/JDIH-001',
            'attachment' => $this->pdf('..\\evil\\surat-awal.pdf'),
        ]))->assertRedirect(route('admin.announcements.index'));

        $announcement = Announcement::firstOrFail();
        $firstPath = $announcement->attachment_path;
        $this->assertNotNull($firstPath);
        $this->assertSame('surat-awal.pdf', $announcement->attachment_name);
        $this->assertSame($admin->id, $announcement->created_by);
        $this->assertSame($admin->id, $announcement->updated_by);
        $this->assertNull($announcement->published_by);
        Storage::disk('local')->assertExists($firstPath);

        // Admin can download draft PDF; slugged filename + security headers
        $adminDownload = $this->get('/pengumuman/'.$announcement->slug.'/lampiran')
            ->assertOk()
            ->assertDownload('pengumuman-jadwal-pelayanan.pdf');
        $this->assertSame('nosniff', $adminDownload->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('private', (string) $adminDownload->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', (string) $adminDownload->headers->get('Cache-Control'));

        // Update without upload keeps attachment and keeps existing slug stable
        $originalSlug = $announcement->slug;
        $this->put('/admin/pengumuman/'.$announcement->id, $this->payload([
            'title' => 'Judul Pengumuman Diperbarui',
            'reference_number' => '002/BHIMA/XII/2026',
            'status' => Announcement::STATUS_PUBLISHED,
            'is_pinned' => '1',
        ]))->assertRedirect(route('admin.announcements.index'));

        $announcement->refresh();
        $this->assertSame($originalSlug, $announcement->slug);
        $this->assertSame($firstPath, $announcement->attachment_path);
        $this->assertSame($admin->id, $announcement->published_by);
        $this->assertTrue($announcement->is_pinned);
        $this->assertNotNull($announcement->published_at);

        // Replace attachment cleans old file
        $this->put('/admin/pengumuman/'.$announcement->id, $this->payload([
            'title' => 'Judul Pengumuman Diperbarui',
            'reference_number' => '002/BHIMA/XII/2026',
            'status' => Announcement::STATUS_PUBLISHED,
            'attachment' => $this->pdf('revisi.pdf'),
        ]))->assertRedirect(route('admin.announcements.index'));

        $announcement->refresh();
        $secondPath = $announcement->attachment_path;
        $this->assertNotSame($firstPath, $secondPath);
        Storage::disk('local')->assertMissing($firstPath);
        Storage::disk('local')->assertExists($secondPath);

        // Soft delete keeps PDF for restore
        $this->delete('/admin/pengumuman/'.$announcement->id)->assertRedirect(route('admin.announcements.index'));
        $this->assertSoftDeleted('announcements', ['id' => $announcement->id]);
        Storage::disk('local')->assertExists($secondPath);

        // Trashed admin listing sees it & restores it
        $this->get('/admin/pengumuman?trashed=1')
            ->assertOk()
            ->assertViewHas('announcements', fn ($paginator) => $paginator->total() === 1);

        $this->patch('/admin/pengumuman/'.$announcement->id.'/pulihkan')
            ->assertRedirect(route('admin.announcements.index', ['trashed' => '1']));
        $this->assertNotSoftDeleted('announcements', ['id' => $announcement->id]);

        // Removing attachment explicitly deletes physical file
        $this->put('/admin/pengumuman/'.$announcement->id, $this->payload([
            'title' => 'Judul Pengumuman Diperbarui',
            'reference_number' => '002/BHIMA/XII/2026',
            'status' => Announcement::STATUS_PUBLISHED,
            'remove_attachment' => '1',
        ]))->assertRedirect(route('admin.announcements.index'));
        $announcement->refresh();
        $this->assertNull($announcement->attachment_path);
        $this->assertNull($announcement->attachment_name);
        Storage::disk('local')->assertMissing($secondPath);

        // Dedicated service forceDelete cleans up attachment outside CRUD routes
        $withPdf = app(AnnouncementService::class)->create($this->payload([
            'title' => 'Akan Dihapus Permanen',
        ]), $admin, $this->pdf('permanen.pdf'));
        $permanentPath = $withPdf->attachment_path;
        Storage::disk('local')->assertExists($permanentPath);

        app(AnnouncementService::class)->forceDeleteWithCleanup($withPdf, $admin);
        $this->assertDatabaseMissing('announcements', ['id' => $withPdf->id]);
        Storage::disk('local')->assertMissing($permanentPath);

        // Verify audit trail & zero pollution into existing tables
        $this->assertDatabaseCount('dashboard_activities', 8);
        $this->assertDatabaseCount('dashboard_records', 0);
    }

    public function test_validation_rejects_bad_files_urls_dates_categories_and_transitions(): void
    {
        Storage::fake('local');
        Carbon::setTestNow(Carbon::create(2026, 12, 20, 10, 0, 0));
        $admin = $this->makeUser('admin');
        $this->actingAs($admin);

        // Invalid PDF MIME, oversize, bad extension
        foreach ([
            UploadedFile::fake()->createWithContent('fake.pdf', 'not a pdf')->mimeType('text/plain'),
            UploadedFile::fake()->create('big.pdf', 10241, 'application/pdf'),
            UploadedFile::fake()->createWithContent('script.txt', "%PDF-1.4\n%%EOF"),
        ] as $badFile) {
            $this->postJson('/admin/pengumuman', $this->payload(['attachment' => $badFile]))
                ->assertUnprocessable()
                ->assertJsonValidationErrors('attachment');
        }

        // Unsafe URLs, invalid category, past scheduled date, expiry before publish
        $this->postJson('/admin/pengumuman', $this->payload(['reference_url' => 'javascript:alert(1)']))
            ->assertUnprocessable()->assertJsonValidationErrors('reference_url');
        $this->postJson('/admin/pengumuman', $this->payload(['reference_url' => '//evil.example/a']))
            ->assertUnprocessable()->assertJsonValidationErrors('reference_url');
        $this->postJson('/admin/pengumuman', $this->payload(['category' => 'Kategori Liar']))
            ->assertUnprocessable()->assertJsonValidationErrors('category');
        $this->postJson('/admin/pengumuman', $this->payload([
            'status' => Announcement::STATUS_SCHEDULED,
            'reference_number' => '003/BHIMA/XII/2026',
            'published_at' => now()->subMinute()->toIso8601String(),
        ]))->assertUnprocessable()->assertJsonValidationErrors('published_at');
        $this->postJson('/admin/pengumuman', $this->payload([
            'status' => Announcement::STATUS_PUBLISHED,
            'reference_number' => '004/BHIMA/XII/2026',
            'published_at' => now()->toIso8601String(),
            'expires_at' => now()->subHour()->toIso8601String(),
        ]))->assertUnprocessable()->assertJsonValidationErrors('expires_at');

        // Transition guard: archived -> published rejected
        $archived = app(AnnouncementService::class)->create($this->payload([
            'status' => Announcement::STATUS_ARCHIVED,
        ]), $admin);

        $this->patchJson('/admin/pengumuman/'.$archived->id.'/status', [
            'status' => Announcement::STATUS_PUBLISHED,
            'reference_number' => '005/BHIMA/XII/2026',
        ])->assertUnprocessable()->assertJsonValidationErrors('status');

        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_failed_save_rolls_back_and_cleans_up_new_upload(): void
    {
        Storage::fake('local');
        $this->actingAs($this->makeUser('admin'));

        Announcement::saving(function (Announcement $announcement): void {
            if ($announcement->title === 'Simulasi Gagal') {
                throw new RuntimeException('Simulated DB error');
            }
        });

        $this->from(route('admin.announcements.create'))
            ->post('/admin/pengumuman', $this->payload([
                'title' => 'Simulasi Gagal',
                'attachment' => $this->pdf(),
            ]))
            ->assertRedirect(route('admin.announcements.create'))
            ->assertSessionHasErrors('save');

        $this->assertDatabaseCount('announcements', 0);
        $this->assertDatabaseCount('dashboard_activities', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_public_listing_detail_and_download_enforce_visibility_filters_and_ordering(): void
    {
        Storage::fake('local');
        $now = Carbon::create(2026, 12, 20, 12, 0, 0);
        Carbon::setTestNow($now);
        $admin = $this->makeUser('admin');
        $service = app(AnnouncementService::class);

        $pinned = $service->create($this->payload([
            'title' => 'Pengumuman Penting',
            'reference_number' => '010/BHIMA/XII/2026',
            'category' => 'Regulasi Baru',
            'status' => Announcement::STATUS_PUBLISHED,
            'is_pinned' => true,
            'published_at' => $now->copy()->subDays(5)->toIso8601String(),
        ]), $admin, $this->pdf('penting.pdf'));

        $latest = $service->create($this->payload([
            'title' => 'Pengumuman Terbaru',
            'reference_number' => '011/BHIMA/XII/2026',
            'category' => 'Layanan Publik',
            'status' => Announcement::STATUS_SCHEDULED,
            'published_at' => $now->copy()->subMinute()->toIso8601String(),
        ]), $admin);

        $draft = $service->create($this->payload(['title' => 'Rahasia Draf']), $admin, $this->pdf('draf.pdf'));
        $archived = $service->create($this->payload(['title' => 'Rahasia Arsip', 'status' => Announcement::STATUS_ARCHIVED]), $admin);
        $future = $service->create($this->payload([
            'title' => 'Belum Waktunya',
            'reference_number' => '012/BHIMA/XII/2026',
            'status' => Announcement::STATUS_SCHEDULED,
            'published_at' => $now->copy()->addHour()->toIso8601String(),
        ]), $admin);
        $expired = $service->create($this->payload([
            'title' => 'Sudah Kedaluwarsa',
            'reference_number' => '013/BHIMA/XII/2026',
            'status' => Announcement::STATUS_PUBLISHED,
            'published_at' => $now->copy()->subWeek()->toIso8601String(),
            'expires_at' => $now->copy()->subMinute()->toIso8601String(),
        ]), $admin);

        $this->get('/pengumuman')
            ->assertOk()
            ->assertViewHas('announcements', function ($paginator) use ($pinned, $latest) {
                return $paginator->pluck('id')->all() === [$pinned->id, $latest->id];
            });

        $this->get('/pengumuman?category=Regulasi+Baru')
            ->assertOk()
            ->assertViewHas('announcements', fn ($p) => $p->pluck('id')->all() === [$pinned->id]);

        $this->get('/pengumuman?q=011%2FBHIMA')
            ->assertOk()
            ->assertViewHas('announcements', fn ($p) => $p->pluck('id')->all() === [$latest->id]);

        $this->get('/pengumuman?q='.urlencode("' OR 1=1--"))
            ->assertOk()
            ->assertViewHas('announcements', fn ($p) => $p->total() === 0);

        $this->get('/pengumuman/'.$pinned->slug)->assertOk()->assertSee($pinned->title);
        $this->get('/pengumuman/'.$pinned->slug.'/lampiran')->assertOk()->assertDownload('pengumuman-penting.pdf');

        foreach ([$draft, $archived, $future, $expired] as $hidden) {
            $this->get('/pengumuman/'.$hidden->slug)->assertNotFound();
            $this->get('/pengumuman/'.$hidden->slug.'/lampiran')->assertNotFound();
        }
    }

    public function test_update_rejects_emptied_reference_number_for_published_and_scheduled_without_fallback(): void
    {
        $now = Carbon::create(2026, 12, 28, 12, 0, 0);
        Carbon::setTestNow($now);
        $admin = $this->makeUser('admin');
        $service = app(AnnouncementService::class);

        $published = $service->create($this->payload([
            'reference_number' => '777/BHIMA/XII/2026',
            'status' => Announcement::STATUS_PUBLISHED,
        ]), $admin);

        $scheduled = $service->create($this->payload([
            'reference_number' => '778/BHIMA/XII/2026',
            'status' => Announcement::STATUS_SCHEDULED,
            'published_at' => $now->copy()->addDay()->toIso8601String(),
        ]), $admin);

        $this->actingAs($admin);

        foreach (['', '   '] as $blankValue) {
            $this->putJson(route('admin.announcements.update', $published), $this->payload([
                'reference_number' => $blankValue,
                'status' => Announcement::STATUS_PUBLISHED,
            ]))->assertUnprocessable()->assertJsonValidationErrors('reference_number');

            $this->putJson(route('admin.announcements.update', $scheduled), $this->payload([
                'reference_number' => $blankValue,
                'status' => Announcement::STATUS_SCHEDULED,
                'published_at' => $now->copy()->addDay()->toIso8601String(),
            ]))->assertUnprocessable()->assertJsonValidationErrors('reference_number');
        }

        $this->assertSame('777/BHIMA/XII/2026', $published->fresh()->reference_number);
        $this->assertSame('778/BHIMA/XII/2026', $scheduled->fresh()->reference_number);
    }

    public function test_patch_status_rejects_illegal_published_to_scheduled_and_past_schedule(): void
    {
        $now = Carbon::create(2026, 12, 28, 12, 0, 0);
        Carbon::setTestNow($now);
        $admin = $this->makeUser('admin');
        $service = app(AnnouncementService::class);

        $published = $service->create($this->payload([
            'reference_number' => '801/BHIMA/XII/2026',
            'status' => Announcement::STATUS_PUBLISHED,
        ]), $admin);

        $draft = $service->create($this->payload([
            'reference_number' => '802/BHIMA/XII/2026',
            'status' => Announcement::STATUS_DRAFT,
        ]), $admin);

        $this->actingAs($admin);

        $this->patchJson(route('admin.announcements.status', $published), [
            'status' => Announcement::STATUS_SCHEDULED,
            'published_at' => $now->copy()->addDay()->toIso8601String(),
        ])->assertUnprocessable()->assertJsonValidationErrors('status');

        $this->assertSame(Announcement::STATUS_PUBLISHED, $published->fresh()->status);

        $this->patchJson(route('admin.announcements.status', $draft), [
            'status' => Announcement::STATUS_SCHEDULED,
            'published_at' => $now->copy()->subMinute()->toIso8601String(),
        ])->assertUnprocessable()->assertJsonValidationErrors('published_at');

        $this->assertSame(Announcement::STATUS_DRAFT, $draft->fresh()->status);
    }

    public function test_failed_update_rolls_back_cleans_new_upload_and_preserves_old_attachment(): void
    {
        Storage::fake('local');
        $admin = $this->makeUser('admin');
        $service = app(AnnouncementService::class);

        $announcement = $service->create($this->payload([
            'title' => 'Judul Awal Stabil',
            'reference_number' => '810/BHIMA/XII/2026',
            'status' => Announcement::STATUS_PUBLISHED,
        ]), $admin, $this->pdf('lama.pdf'));

        $oldPath = $announcement->attachment_path;
        $oldName = $announcement->attachment_name;

        Announcement::saving(function (Announcement $record): void {
            if ($record->title === 'Simulasi Gagal Update') {
                throw new RuntimeException('Simulated DB update error');
            }
        });

        $this->actingAs($admin)
            ->from(route('admin.announcements.edit', $announcement))
            ->put(route('admin.announcements.update', $announcement), $this->payload([
                'title' => 'Simulasi Gagal Update',
                'reference_number' => '810/BHIMA/XII/2026',
                'status' => Announcement::STATUS_PUBLISHED,
                'attachment' => $this->pdf('baru-gagal.pdf'),
            ]))
            ->assertRedirect(route('admin.announcements.edit', $announcement))
            ->assertSessionHasErrors('save');

        $announcement->refresh();
        $this->assertSame('Judul Awal Stabil', $announcement->title);
        $this->assertSame($oldPath, $announcement->attachment_path);
        $this->assertSame($oldName, $announcement->attachment_name);
        $this->assertSame([$oldPath], Storage::disk('local')->allFiles());
    }

    public function test_store_and_update_reject_data_scheme_reference_url(): void
    {
        $admin = $this->makeUser('admin');
        $existing = app(AnnouncementService::class)->create($this->payload([
            'reference_url' => '/rujukan/JDIH-001',
        ]), $admin);

        $this->actingAs($admin);

        $this->postJson(route('admin.announcements.store'), $this->payload([
            'reference_url' => 'data:text/html,<script>alert(1)</script>',
        ]))->assertUnprocessable()->assertJsonValidationErrors('reference_url');

        $this->putJson(route('admin.announcements.update', $existing), $this->payload([
            'reference_url' => 'data:text/html,<script>alert(1)</script>',
        ]))->assertUnprocessable()->assertJsonValidationErrors('reference_url');

        $this->assertSame('/rujukan/JDIH-001', $existing->fresh()->reference_url);
    }

    public function test_unexpected_service_failures_return_friendly_error_on_status_destroy_and_restore(): void
    {
        $admin = $this->makeUser('admin');
        $active = app(AnnouncementService::class)->create($this->payload([
            'reference_number' => '820/BHIMA/XII/2026',
            'status' => Announcement::STATUS_DRAFT,
        ]), $admin);
        $trashed = app(AnnouncementService::class)->create($this->payload([
            'title' => 'Untuk Gagal Restore',
        ]), $admin);
        app(AnnouncementService::class)->softDelete($trashed, $admin);

        $this->actingAs($admin);

        // Bind mock before hitting the restore route for the first time (Laravel caches controller per Route instance).
        $mock = Mockery::mock(AnnouncementService::class);
        $mock->shouldReceive('updateStatus')->once()->andThrow(new RuntimeException('DB offline'));
        $mock->shouldReceive('softDelete')->once()->andThrow(new RuntimeException('DB offline'));
        $mock->shouldReceive('restore')->once()->andThrow(new RuntimeException('DB offline'));
        $this->app->instance(AnnouncementService::class, $mock);

        $this->from(route('admin.announcements.index'))
            ->patch(route('admin.announcements.status', $active), [
                'status' => Announcement::STATUS_ARCHIVED,
            ])
            ->assertRedirect(route('admin.announcements.index'))
            ->assertSessionHasErrors('save');

        $this->from(route('admin.announcements.index'))
            ->delete(route('admin.announcements.destroy', $active))
            ->assertRedirect(route('admin.announcements.index'))
            ->assertSessionHasErrors('save');

        $this->from(route('admin.announcements.index', ['trashed' => '1']))
            ->patch(route('admin.announcements.restore', $trashed->id))
            ->assertRedirect(route('admin.announcements.index', ['trashed' => '1']))
            ->assertSessionHasErrors('save');

        // Missing ID on restore still returns 404 (ModelNotFoundException is not swallowed).
        $this->patch(route('admin.announcements.restore', 999999))->assertNotFound();
    }
}
