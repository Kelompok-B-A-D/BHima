<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AnnouncementDomainTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeUser(string $role = 'admin'): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'is_active' => true])->save();

        return $user;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeAnnouncement(array $overrides = []): Announcement
    {
        return Announcement::create(array_replace([
            'title' => 'Pengumuman Resmi Layanan Publik',
            'reference_number' => '001/BHIMA/XII/2026',
            'category' => 'Pengumuman Umum',
            'summary' => 'Ringkasan pengumuman resmi untuk warga.',
            'content' => "Paragraf pertama.\n\nParagraf kedua.",
            'issuer' => 'Sekretariat BHIMA',
            'status' => Announcement::STATUS_DRAFT,
            'is_pinned' => false,
            'published_at' => null,
            'expires_at' => null,
        ], $overrides));
    }

    public function test_announcements_table_schema_and_indexes_exist(): void
    {
        $this->assertTrue(Schema::hasTable('announcements'));
        $this->assertTrue(Schema::hasColumns('announcements', [
            'id',
            'title',
            'slug',
            'reference_number',
            'category',
            'summary',
            'content',
            'issuer',
            'attachment_path',
            'attachment_name',
            'status',
            'is_pinned',
            'published_at',
            'expires_at',
            'reference_url',
            'created_by',
            'updated_by',
            'published_by',
            'created_at',
            'updated_at',
            'deleted_at',
        ]));

        $indexColumns = collect(Schema::getIndexes('announcements'))
            ->mapWithKeys(fn (array $index) => [$index['name'] => $index['columns']]);

        $this->assertContains(['slug'], $indexColumns->values()->all());
        $this->assertContains(
            ['status', 'is_pinned', 'published_at'],
            $indexColumns->values()->all()
        );
        $this->assertTrue($indexColumns->has('announcements_status_pinned_published_idx'));

        foreach (['reference_number', 'category', 'status', 'is_pinned', 'published_at', 'expires_at', 'deleted_at'] as $column) {
            $this->assertContains([$column], $indexColumns->values()->all(), "Expected index on column {$column}.");
        }
    }

    public function test_migration_down_drops_table_and_up_recreates_it(): void
    {
        $migration = require database_path('migrations/2026_12_20_000001_create_announcements_table.php');

        $migration->down();
        $this->assertFalse(Schema::hasTable('announcements'));

        $migration->up();
        $this->assertTrue(Schema::hasTable('announcements'));
    }

    public function test_unique_slug_generation_respects_soft_deleted_records_and_database_constraint(): void
    {
        $first = $this->makeAnnouncement(['title' => 'Jadwal Layanan Akhir Tahun']);
        $this->assertSame('jadwal-layanan-akhir-tahun', $first->slug);

        $first->delete();

        $second = $this->makeAnnouncement(['title' => 'Jadwal Layanan Akhir Tahun']);
        $this->assertSame('jadwal-layanan-akhir-tahun-2', $second->slug);

        $fallback = $this->makeAnnouncement(['title' => '!!! ???']);
        $this->assertSame('pengumuman', $fallback->slug);

        $this->assertSame(
            $second->slug,
            Announcement::generateUniqueSlug('Jadwal Layanan Akhir Tahun', $second->id)
        );

        $this->expectException(QueryException::class);
        $this->makeAnnouncement(['slug' => $second->slug]);
    }

    public function test_user_relationships_and_null_on_delete(): void
    {
        $creator = $this->makeUser('admin');
        $updater = $this->makeUser('admin');
        $publisher = $this->makeUser('admin');

        $announcement = $this->makeAnnouncement([
            'created_by' => $creator->id,
            'updated_by' => $updater->id,
            'published_by' => $publisher->id,
        ]);

        $this->assertTrue($announcement->creator->is($creator));
        $this->assertTrue($announcement->updater->is($updater));
        $this->assertTrue($announcement->publisher->is($publisher));

        $creator->delete();
        $announcement->refresh();

        $this->assertNull($announcement->created_by);
        $this->assertSame($updater->id, $announcement->updated_by);
        $this->assertSame($publisher->id, $announcement->published_by);
    }

    public function test_publication_scheduling_expiry_and_soft_delete_visibility(): void
    {
        $now = Carbon::create(2026, 12, 20, 10, 0, 0);
        Carbon::setTestNow($now);

        $draft = $this->makeAnnouncement([
            'title' => 'Draf',
            'status' => Announcement::STATUS_DRAFT,
            'published_at' => $now->copy()->subHour(),
        ]);
        $archived = $this->makeAnnouncement([
            'title' => 'Arsip',
            'status' => Announcement::STATUS_ARCHIVED,
            'published_at' => $now->copy()->subHour(),
        ]);
        $publishedNoDate = $this->makeAnnouncement([
            'title' => 'Terbit tanpa tanggal',
            'status' => Announcement::STATUS_PUBLISHED,
            'published_at' => null,
        ]);
        $publishedFuture = $this->makeAnnouncement([
            'title' => 'Terbit masa depan',
            'status' => Announcement::STATUS_PUBLISHED,
            'published_at' => $now->copy()->addHour(),
        ]);
        $publishedActive = $this->makeAnnouncement([
            'title' => 'Terbit aktif',
            'status' => Announcement::STATUS_PUBLISHED,
            'published_at' => $now->copy()->subDay(),
            'expires_at' => $now->copy()->addDay(),
        ]);
        $scheduledFuture = $this->makeAnnouncement([
            'title' => 'Terjadwal belum tayang',
            'status' => Announcement::STATUS_SCHEDULED,
            'published_at' => $now->copy()->addHour(),
        ]);
        $scheduledDue = $this->makeAnnouncement([
            'title' => 'Terjadwal sudah tayang',
            'status' => Announcement::STATUS_SCHEDULED,
            'published_at' => $now->copy()->subMinute(),
        ]);
        $expired = $this->makeAnnouncement([
            'title' => 'Kedaluwarsa',
            'status' => Announcement::STATUS_PUBLISHED,
            'published_at' => $now->copy()->subWeek(),
            'expires_at' => $now->copy()->subSecond(),
        ]);
        $deleted = $this->makeAnnouncement([
            'title' => 'Terhapus',
            'status' => Announcement::STATUS_PUBLISHED,
            'published_at' => $now->copy()->subHour(),
        ]);
        $deleted->delete();

        $visibleIds = Announcement::published()->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$publishedActive->id, $scheduledDue->id], $visibleIds);

        $scheduledIds = Announcement::scheduled()->pluck('id')->all();
        $this->assertSame([$scheduledFuture->id], $scheduledIds);

        $expiredIds = Announcement::expired()->pluck('id')->all();
        $this->assertSame([$expired->id], $expiredIds);

        $this->assertFalse($draft->isPubliclyVisible());
        $this->assertFalse($archived->isPubliclyVisible());
        $this->assertFalse($publishedNoDate->isPubliclyVisible());
        $this->assertFalse($publishedFuture->isPubliclyVisible());
        $this->assertTrue($publishedActive->isPubliclyVisible());
        $this->assertFalse($scheduledFuture->isPubliclyVisible());
        $this->assertTrue($scheduledDue->isPubliclyVisible());
        $this->assertSame(Announcement::STATUS_SCHEDULED, $scheduledDue->fresh()->status);
        $this->assertFalse($expired->isPubliclyVisible());
        $this->assertTrue($expired->isExpired());
        $this->assertSame(Announcement::STATUS_PUBLISHED, $expired->fresh()->status);
        $this->assertFalse($deleted->isPubliclyVisible());

        Carbon::setTestNow($now->copy()->addHours(2));
        $laterVisibleIds = Announcement::published()->pluck('id')->all();
        $this->assertEqualsCanonicalizing(
            [$publishedActive->id, $publishedFuture->id, $scheduledFuture->id, $scheduledDue->id],
            $laterVisibleIds
        );

        Carbon::setTestNow($now->copy()->addDays(2));
        $this->assertFalse(Announcement::published()->where('id', $publishedActive->id)->exists());
    }

    public function test_pinned_first_ordering_and_search_escaping(): void
    {
        $olderPinned = $this->makeAnnouncement([
            'title' => 'Pinned lama',
            'status' => Announcement::STATUS_PUBLISHED,
            'is_pinned' => true,
            'published_at' => '2026-12-01 08:00:00',
        ]);
        $newerPinned = $this->makeAnnouncement([
            'title' => 'Pinned baru',
            'status' => Announcement::STATUS_PUBLISHED,
            'is_pinned' => true,
            'published_at' => '2026-12-10 08:00:00',
        ]);
        $latestRegular = $this->makeAnnouncement([
            'title' => 'Reguler terbaru',
            'reference_number' => 'REG_100%_KHUSUS',
            'category' => 'Regulasi Baru',
            'status' => Announcement::STATUS_PUBLISHED,
            'is_pinned' => false,
            'published_at' => '2026-12-19 08:00:00',
        ]);
        $olderRegular = $this->makeAnnouncement([
            'title' => 'Reguler lama',
            'status' => Announcement::STATUS_PUBLISHED,
            'is_pinned' => false,
            'published_at' => '2026-12-05 08:00:00',
        ]);

        $ordered = Announcement::pinnedFirst()->pluck('id')->all();
        $this->assertSame([$newerPinned->id, $olderPinned->id, $latestRegular->id, $olderRegular->id], $ordered);

        $this->assertSame([$latestRegular->id], Announcement::search('100%_KHUSUS')->pluck('id')->all());
        $this->assertSame([], Announcement::search('100XKHUSUS')->pluck('id')->all());
        $this->assertSame([], Announcement::search("' OR 1=1--")->pluck('id')->all());
        $this->assertSame(4, Announcement::search('   ')->count());

        $this->assertSame([$latestRegular->id], Announcement::category('Regulasi Baru')->pluck('id')->all());
        $this->assertSame(4, Announcement::category('Kategori Tidak Valid')->count());
        $this->assertSame(4, Announcement::status('invalid_status')->count());
    }

    public function test_controlled_categories_statuses_and_transitions(): void
    {
        $this->assertSame([
            'Pengumuman Umum',
            'Regulasi Baru',
            'Transparansi Anggaran',
            'Layanan Publik',
            'Penyuluhan Hukum',
            'Jadwal Layanan',
        ], Announcement::CATEGORIES);

        $this->assertSame([
            Announcement::STATUS_DRAFT,
            Announcement::STATUS_SCHEDULED,
            Announcement::STATUS_PUBLISHED,
            Announcement::STATUS_ARCHIVED,
        ], Announcement::STATUSES);

        $draft = $this->makeAnnouncement(['status' => Announcement::STATUS_DRAFT]);
        $this->assertTrue($draft->canTransitionTo(Announcement::STATUS_SCHEDULED));
        $this->assertTrue($draft->canTransitionTo(Announcement::STATUS_PUBLISHED));
        $this->assertTrue($draft->canTransitionTo(Announcement::STATUS_ARCHIVED));

        $published = $this->makeAnnouncement(['status' => Announcement::STATUS_PUBLISHED]);
        $this->assertTrue($published->canTransitionTo(Announcement::STATUS_DRAFT));
        $this->assertTrue($published->canTransitionTo(Announcement::STATUS_ARCHIVED));
        $this->assertFalse($published->canTransitionTo(Announcement::STATUS_SCHEDULED));

        $archived = $this->makeAnnouncement(['status' => Announcement::STATUS_ARCHIVED]);
        $this->assertTrue($archived->canTransitionTo(Announcement::STATUS_DRAFT));
        $this->assertFalse($archived->canTransitionTo(Announcement::STATUS_PUBLISHED));
        $this->assertFalse($archived->canTransitionTo(Announcement::STATUS_SCHEDULED));
        $this->assertSame('Diarsipkan', $archived->statusLabel());
    }

    public function test_soft_delete_and_restore_lifecycle(): void
    {
        $announcement = $this->makeAnnouncement();
        $id = $announcement->id;

        $announcement->delete();
        $this->assertSoftDeleted('announcements', ['id' => $id]);
        $this->assertNull(Announcement::find($id));
        $this->assertNotNull(Announcement::withTrashed()->find($id));
        $this->assertSame([$id], Announcement::onlyTrashed()->pluck('id')->all());

        $announcement->restore();
        $this->assertNotSoftDeleted('announcements', ['id' => $id]);
        $this->assertNotNull(Announcement::find($id));

        $announcement->forceDelete();
        $this->assertDatabaseMissing('announcements', ['id' => $id]);
    }
}
