<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'admin', bool $active = true): User
    {
        $user = User::factory()->create();
        $user->role = $role;
        $user->is_active = $active;
        $user->save();

        return $user;
    }

    private function complaint(string $key, int $assigned): void
    {
        DB::table('dashboard_records')->insert([
            'collection' => 'complaints', 'record_key' => $key, 'assigned_to' => $assigned,
            'payload' => json_encode(['id' => $key, 'status' => 'Baru', 'notes' => [], 'history' => []]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_guests_and_inactive_users_cannot_access_internal_data(): void
    {
        $this->get('/admin/dashboard')->assertRedirect('/login');
        $this->getJson('/internal/data')->assertUnauthorized();
        $this->actingAs($this->user('admin', false))->getJson('/internal/data')->assertForbidden();
    }

    public function test_verifier_cannot_access_admin_pages_or_management_endpoints(): void
    {
        $this->actingAs($this->user('verifikator'));
        $this->get('/admin/dashboard')->assertForbidden();
        $this->get('/verifikator/akun')->assertForbidden();
        $this->postJson('/internal/data/contents', [])->assertForbidden();
        $this->postJson('/internal/data/budgets', [])->assertForbidden();
        $this->deleteJson('/internal/data/documents/D1')->assertForbidden();
        $this->get('/internal/files/D1')->assertForbidden();
    }

    public function test_verifier_only_reads_and_changes_assigned_complaints(): void
    {
        $user = $this->user('verifikator');
        $other = $this->user('verifikator');
        $this->complaint('OWN', $user->id);
        $this->complaint('OTHER', $other->id);
        $this->actingAs($user)->getJson('/internal/data')->assertOk()->assertJsonCount(1, 'complaints')->assertJsonPath('complaints.0.id', 'OWN')->assertJsonCount(0, 'accounts');
        $this->postJson('/internal/data/complaints', ['id' => 'OTHER', 'action' => 'verify', 'note' => 'Sudah lengkap'])->assertForbidden();
        $this->postJson('/internal/data/complaints', ['id' => 'OWN', 'action' => 'verify', 'note' => 'Sudah lengkap'])->assertOk();
        $this->assertDatabaseCount('dashboard_activities', 1);
    }

    public function test_disposition_requires_verification_and_destination(): void
    {
        $user = $this->user('verifikator');
        $this->complaint('TEST', $user->id);
        $this->actingAs($user);
        $this->postJson('/internal/data/complaints', ['id' => 'TEST', 'action' => 'dispatch', 'note' => 'Disposisi laporan', 'agency' => 'Instansi tujuan'])->assertUnprocessable();
        $this->postJson('/internal/data/complaints', ['id' => 'TEST', 'action' => 'verify', 'note' => 'Dokumen lengkap'])->assertOk();
        $this->postJson('/internal/data/complaints', ['id' => 'TEST', 'action' => 'dispatch', 'note' => 'Disposisi laporan'])->assertUnprocessable();
        $this->postJson('/internal/data/complaints', ['id' => 'TEST', 'action' => 'dispatch', 'note' => 'Disposisi laporan', 'agency' => 'Instansi tujuan'])->assertOk();
        $this->postJson('/internal/data/complaints', ['id' => 'TEST', 'action' => 'status', 'note' => 'Hasil tindak lanjut diterima', 'status' => 'Selesai', 'follow_up_summary' => 'Instansi telah menindaklanjuti laporan dan menyampaikan hasil resmi.'])->assertOk();
        $this->postJson('/internal/data/complaints', ['id' => 'TEST', 'action' => 'verify', 'note' => 'Verifikasi ulang'])->assertUnprocessable();
    }

    public function test_content_crud_persists_and_audits_changes(): void
    {
        $this->actingAs($this->user());
        $input = ['id' => 'C1', 'title' => 'SOP layanan', 'category' => 'SOP', 'body' => 'Isi layanan', 'status' => 'Draf'];
        $this->postJson('/internal/data/contents', $input)->assertOk();
        $this->postJson('/internal/data/contents', [...$input, 'status' => 'Terbit'])->assertOk();
        $this->getJson('/internal/data')->assertJsonPath('contents.0.status', 'Terbit');
        $this->deleteJson('/internal/data/contents/C1')->assertOk();
        $this->assertDatabaseCount('dashboard_records', 0);
        $this->assertDatabaseCount('dashboard_activities', 3);
    }

    public function test_invalid_budget_and_self_revocation_are_rejected(): void
    {
        $admin = $this->user();
        $this->actingAs($admin)->postJson('/internal/data/budgets', ['id' => 'B1', 'title' => 'Layanan', 'year' => 2026, 'allocation' => 10, 'realized' => 11])->assertUnprocessable();
        $this->postJson('/internal/data/budgets', ['id' => 'B2', 'title' => 'Layanan', 'year' => 2026, 'allocation' => 10.5, 'realized' => 8])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('allocation');
        $this->postJson('/internal/data/budgets', ['id' => 'B3', 'title' => 'Layanan', 'year' => 2026, 'allocation' => 10, 'realized' => 8.5])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('realized');
        $this->postJson('/internal/data/accounts', ['id' => (string) $admin->id, 'name' => $admin->name, 'email' => $admin->email, 'role' => 'verifikator', 'status' => 'Aktif'])->assertUnprocessable();
    }

    public function test_budget_crud_persists_and_audits_changes(): void
    {
        $this->actingAs($this->user());
        $budget = ['id' => 'B1', 'title' => 'Infrastruktur Desa', 'year' => 2026, 'allocation' => 100, 'realized' => 50];

        $this->postJson('/internal/data/budgets', $budget)->assertOk();
        $this->getJson('/internal/data')
            ->assertJsonPath('budgets.0.id', 'B1')
            ->assertJsonPath('budgets.0.allocation', 100)
            ->assertJsonPath('budgets.0.realized', 50);

        $this->postJson('/internal/data/budgets', [...$budget, 'realized' => 75])->assertOk();
        $this->assertDatabaseHas('dashboard_budgets', ['record_key' => 'B1', 'realized' => 75]);
        $this->assertDatabaseCount('dashboard_activities', 2);

        $this->deleteJson('/internal/data/budgets/B1')->assertOk();
        $this->assertDatabaseCount('dashboard_budgets', 0);
        $this->assertDatabaseCount('dashboard_activities', 3);
    }

    public function test_budget_activity_cannot_be_duplicated_in_the_same_year(): void
    {
        $this->actingAs($this->user());
        $budget = ['title' => 'Infrastruktur Desa', 'year' => 2026, 'allocation' => 100, 'realized' => 50];

        $this->postJson('/internal/data/budgets', [...$budget, 'id' => 'B1'])->assertOk();
        $this->postJson('/internal/data/budgets', [...$budget, 'id' => 'B2', 'title' => '  infrastruktur   desa  '])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('title');
        $this->postJson('/internal/data/budgets', [...$budget, 'id' => 'B3', 'year' => 2027])->assertOk();

        $this->assertDatabaseCount('dashboard_budgets', 2);
    }

    public function test_pdf_upload_is_private_and_capacity_is_enforced(): void
    {
        Storage::fake('local');
        $this->actingAs($this->user());
        $metadata = ['id' => 'D1', 'title' => 'Peraturan', 'number' => '1', 'year' => 2026, 'category' => 'Umum', 'summary' => 'Ringkasan dokumen'];
        $this->postJson('/internal/data/documents', $metadata)->assertUnprocessable();
        $this->post('/internal/data/documents', [...$metadata, 'file' => UploadedFile::fake()->createWithContent('aturan.pdf', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF")], ['Accept' => 'application/json'])->assertOk();
        $this->getJson('/internal/data')->assertJsonPath('documents.0.status', 'Menunggu');
        $this->get('/internal/files/D1')->assertDownload('aturan.pdf');
        for ($i = 2; $i <= 100; $i++) {
            DB::table('dashboard_records')->insert(['collection' => 'documents', 'record_key' => 'D'.$i, 'payload' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->post('/internal/data/documents', [...$metadata, 'id' => 'D101', 'file' => UploadedFile::fake()->createWithContent('aturan.pdf', "%PDF-1.4\n%%EOF")], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->assertDatabaseCount('dashboard_records', 100);
    }

    public function test_document_update_and_deletion_invalidate_knowledge_chunks(): void
    {
        $admin = $this->user();
        $now = now();
        $payload = [
            'id' => 'D1',
            'title' => 'Peraturan lama',
            'number' => '1',
            'year' => 2026,
            'category' => 'Umum',
            'summary' => 'Ringkasan lama',
            'status' => 'Terindeks',
            'extraction' => 'Berhasil',
        ];
        $recordId = DB::table('dashboard_records')->insertGetId([
            'collection' => 'documents',
            'record_key' => 'D1',
            'payload' => json_encode($payload),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $chunk = [
            'record_id' => $recordId,
            'document_key' => 'D1',
            'chunk_index' => 0,
            'chunk_hash' => hash('sha256', 'D1-0'),
            'document_name' => 'Peraturan lama',
            'document_type' => 'Peraturan',
            'document_number' => '1',
            'document_year' => 2026,
            'article_label' => 'Pasal 1',
            'source_url' => '/rujukan/D1#pasal-1',
            'category' => 'JDIH',
            'topic' => 'Umum',
            'content' => 'Isi lama',
            'keywords' => 'isi lama',
            'embedding' => json_encode([0.1]),
            'embedding_model' => 'test',
            'created_at' => $now,
            'updated_at' => $now,
        ];
        DB::table('knowledge_chunks')->insert($chunk);

        $this->actingAs($admin)
            ->postJson('/internal/data/documents', [
                ...$payload,
                'title' => 'Peraturan diperbarui',
                'summary' => 'Ringkasan diperbarui',
            ])
            ->assertOk();
        $this->assertDatabaseMissing('knowledge_chunks', ['document_key' => 'D1']);
        $this->getJson('/internal/data')
            ->assertJsonPath('documents.0.status', 'Menunggu')
            ->assertJsonPath('documents.0.extraction', 'Menunggu');

        DB::table('knowledge_chunks')->insert([...$chunk, 'chunk_hash' => hash('sha256', 'D1-1')]);
        $this->deleteJson('/internal/data/documents/D1')->assertOk();
        $this->assertDatabaseMissing('dashboard_records', ['collection' => 'documents', 'record_key' => 'D1']);
        $this->assertDatabaseMissing('knowledge_chunks', ['document_key' => 'D1']);
    }

    public function test_admin_can_process_one_text_pdf_document_without_duplicate_chunks(): void
    {
        Storage::fake('local');
        $admin = $this->user();
        $metadata = [
            'id' => 'D1',
            'title' => 'Peraturan Uji Indeks',
            'number' => 'UU No. 99 Tahun 2026',
            'year' => 2026,
            'category' => 'Pelayanan Publik',
            'summary' => 'Ringkasan hanya dipakai bila teks PDF tidak tersedia.',
        ];
        $pdf = "%PDF-1.4\n"
            ."1 0 obj << /Length 120 >> stream\n"
            ."BT (Pasal 10 Ayat (1)) Tj (Setiap petugas wajib memberikan layanan tanpa biaya tidak resmi.) Tj ET\n"
            ."endstream endobj\n"
            ."2 0 obj << /Length 160 >> stream\n"
            ."BT (Pasal 88) Tj (Setiap orang yang melanggar ketentuan sebagaimana dimaksud dalam Pasal 10 ayat (1) dipidana dengan pidana penjara paling lama 3 tahun dan denda paling banyak Rp50.000.000,00.) Tj ET\n"
            ."endstream endobj\n%%EOF";

        $this->actingAs($admin)
            ->post('/internal/data/documents', [
                ...$metadata,
                'file' => UploadedFile::fake()->createWithContent('peraturan.pdf', $pdf),
            ], ['Accept' => 'application/json'])
            ->assertOk();

        $this->postJson('/internal/documents/D1/process')
            ->assertOk()
            ->assertJsonPath('status', 'indexed')
            ->assertJsonPath('chunks_indexed', 2);

        $this->assertDatabaseHas('knowledge_chunks', [
            'document_key' => 'D1',
            'pasal_nomor' => '10',
            'ayat' => '1',
        ]);
        $this->assertDatabaseHas('knowledge_chunks', [
            'document_key' => 'D1',
            'pasal_nomor' => '88',
            'is_ketentuan_pidana' => true,
        ]);

        $this->postJson('/internal/documents/D1/process')->assertOk();
        $this->assertDatabaseCount('knowledge_chunks', 2);
        $this->getJson('/internal/data')
            ->assertJsonPath('documents.0.status', 'Terindeks')
            ->assertJsonPath('documents.0.extraction', 'Berhasil');

        $this->actingAs($this->user('verifikator'))
            ->postJson('/internal/documents/D1/process')
            ->assertForbidden();
    }

    public function test_processing_document_without_text_marks_it_failed(): void
    {
        $admin = $this->user();
        DB::table('dashboard_records')->insert([
            'collection' => 'documents',
            'record_key' => 'D1',
            'payload' => json_encode([
                'id' => 'D1',
                'title' => 'Dokumen tanpa teks',
                'number' => '1',
                'year' => 2026,
                'category' => 'Umum',
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)
            ->postJson('/internal/documents/D1/process')
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Dokumen belum dapat diproses. Periksa PDF, metadata, dan coba kembali.');

        $payload = json_decode((string) DB::table('dashboard_records')->where('record_key', 'D1')->value('payload'), true);
        $this->assertSame('Gagal', $payload['status']);
        $this->assertSame('Gagal', $payload['extraction']);
        $this->assertArrayHasKey('processing_error', $payload);
        $this->assertDatabaseMissing('knowledge_chunks', ['document_key' => 'D1']);
    }

    public function test_login_logout_and_disabled_accounts(): void
    {
        $user = $this->user();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/admin/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $user->is_active = false;
        $user->save();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_demo_is_local_only_and_verifier_routes_are_restricted(): void
    {
        $this->get('/demo/admin/dashboard')->assertOk();
        $this->get('/demo/verifikator/akun')->assertForbidden();
        $this->app->instance('env', 'production');
        $this->get('/demo/admin/dashboard')->assertNotFound();
    }
}
