<?php

use App\Http\Controllers\Admin\AnnouncementController as AdminAnnouncementController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\ComplaintController;
use App\Http\Controllers\ConsultationController;
use App\Http\Controllers\DashboardDataController;
use App\Http\Controllers\InternalAuthController;
use App\Http\Controllers\JdihCatalogController;
use App\Http\Controllers\PublicComplaintController;
<<<<<<< HEAD
use App\Http\Controllers\PublicBudgetController; 
=======
use App\Http\Controllers\ServiceContentController;
>>>>>>> origin/main
use App\Http\Middleware\DashboardAccess;
use Illuminate\Support\Facades\Route;

Route::get('/', [ConsultationController::class, 'home'])->name('consultation.home');
Route::get('/beranda', [ConsultationController::class, 'home'])->name('consultation.beranda');
Route::get('/api/beranda/cari', [ConsultationController::class, 'searchPortal'])->middleware('throttle:30,1')->name('consultation.search');
Route::get('/api/beranda/lacak', [ConsultationController::class, 'trackTicketQuick'])->middleware('throttle:30,1')->name('consultation.track.quick');
Route::get('/konsultasi', [ConsultationController::class, 'index'])->name('consultation.index');
Route::get('/jdih', [JdihCatalogController::class, 'index'])->name('jdih.index');
Route::get('/api/jdih', [JdihCatalogController::class, 'search'])->middleware('throttle:60,1')->name('jdih.search');
Route::get('/jdih/{key}/baca', [JdihCatalogController::class, 'read'])->where('key', '[A-Za-z0-9_-]+')->name('jdih.read');
Route::get('/jdih/{key}/unduh', [JdihCatalogController::class, 'download'])->where('key', '[A-Za-z0-9_-]+')->name('jdih.download');
Route::get('/jdih/{key}', [JdihCatalogController::class, 'show'])->where('key', '[A-Za-z0-9_-]+')->name('jdih.show');
Route::get('/api/konsultasi/riwayat', [ConsultationController::class, 'history'])->name('consultation.history');
Route::post('/api/konsultasi/pesan', [ConsultationController::class, 'send'])->name('consultation.send');
Route::post('/api/konsultasi/analisis', [ConsultationController::class, 'analyze'])->name('consultation.analyze');
Route::post('/api/konsultasi/reset', [ConsultationController::class, 'reset'])->name('consultation.reset');
Route::get('/rujukan/{key}', [ConsultationController::class, 'reference'])
    ->where('key', '[A-Za-z0-9_-]+')
    ->name('consultation.reference');

Route::get('/pengaduan', [ComplaintController::class, 'create'])->name('complaint.index');
Route::get('/pengaduan/buat', [ComplaintController::class, 'create'])->name('complaint.create');
Route::post('/pengaduan', [ComplaintController::class, 'store'])->middleware('throttle:15,1')->name('complaint.store');
Route::post('/api/pengaduan', [PublicComplaintController::class, 'store'])->middleware('throttle:15,1')->name('complaint.api.store');

// Fitur 5 (KF-14): lacak tiket
Route::get('/lacak', [ComplaintController::class, 'trackForm'])->name('complaint.track');
Route::post('/lacak', [ComplaintController::class, 'track'])->middleware('throttle:20,1')->name('complaint.track.submit');
Route::post('/lacak/{tiket}/lengkapi', [ComplaintController::class, 'submitCompleteness'])
    ->middleware('throttle:10,1')
    ->where('tiket', 'BHM-[0-9]{4}-[A-Z0-9]{4,}')
    ->name('complaint.completeness');
Route::post('/lacak/evaluasi', [ComplaintController::class, 'evaluate'])->middleware('throttle:10,1')->name('complaint.evaluate');

// Service catalog uses the existing contents collection.
Route::get('/layanan', [ServiceContentController::class, 'index'])->name('services.index');
Route::get('/layanan/{key}/dokumen', [ServiceContentController::class, 'download'])->name('services.download');
Route::get('/layanan/{key}', [ServiceContentController::class, 'show'])->name('services.show');
Route::middleware(DashboardAccess::class)->group(function () {
    Route::get('/admin/konten', [ServiceContentController::class, 'manage'])->name('services.manage');
    Route::get('/admin/konten/tambah', [ServiceContentController::class, 'create'])->name('services.create');
    Route::post('/admin/konten', [ServiceContentController::class, 'store'])->name('services.store');
    Route::get('/admin/konten/{key}/edit', [ServiceContentController::class, 'edit'])->name('services.edit');
    Route::put('/admin/konten/{key}', [ServiceContentController::class, 'store'])->name('services.update');
    Route::delete('/admin/konten/{key}', [ServiceContentController::class, 'destroy'])->name('services.destroy');
});

// Official announcements module (uses dedicated announcements table).
Route::get('/pengumuman', [AnnouncementController::class, 'index'])->name('announcements.index');
Route::get('/pengumuman/{slug}/lampiran', [AnnouncementController::class, 'download'])
    ->where('slug', '[A-Za-z0-9-]+')
    ->name('announcements.download');
Route::get('/pengumuman/{slug}', [AnnouncementController::class, 'show'])
    ->where('slug', '[A-Za-z0-9-]+')
    ->name('announcements.show');

Route::middleware(DashboardAccess::class)->prefix('admin/pengumuman')->name('admin.announcements.')->group(function () {
    Route::get('/', [AdminAnnouncementController::class, 'index'])->name('index');
    Route::get('/tambah', [AdminAnnouncementController::class, 'create'])->name('create');
    Route::post('/', [AdminAnnouncementController::class, 'store'])->name('store');
    Route::get('/{announcement}/edit', [AdminAnnouncementController::class, 'edit'])->whereNumber('announcement')->name('edit');
    Route::put('/{announcement}', [AdminAnnouncementController::class, 'update'])->whereNumber('announcement')->name('update');
    Route::patch('/{announcement}/status', [AdminAnnouncementController::class, 'updateStatus'])->whereNumber('announcement')->name('status');
    Route::delete('/{announcement}', [AdminAnnouncementController::class, 'destroy'])->whereNumber('announcement')->name('destroy');
    Route::patch('/{id}/pulihkan', [AdminAnnouncementController::class, 'restore'])->whereNumber('id')->name('restore');
});


// Transparansi anggaran publik
Route::get('/transparansi-anggaran', [PublicBudgetController::class, 'index'])
    ->name('budget.public');
~

// Explicitly isolated demonstration. No operational records or authentication bypass.
Route::get('/demo/{role}/{page?}', function (string $role, ?string $page = null) {
    abort_unless(app()->environment('local', 'testing'), 404);
    abort_unless(in_array($role, ['admin', 'verifikator'], true), 404);
    $allowed = $role === 'admin'
        ? ['dashboard', 'pengaduan', 'konten', 'jdih', 'basis-ai', 'anggaran', 'analitik', 'pencarian', 'akun', 'peran', 'aktivitas', 'pengaturan']
        : ['dashboard', 'pengaduan', 'aktivitas'];
    abort_unless(in_array($page ?? 'dashboard', $allowed, true), 403);

    return view('dashboard.index', ['role' => $role, 'demo' => true]);
})->name('dashboard.demo');

Route::view('/login', 'dashboard.login')->name('login');
Route::post('/login', [InternalAuthController::class, 'login'])->middleware('throttle:10,1')->name('login.submit');
Route::post('/logout', [InternalAuthController::class, 'logout'])->name('logout');
Route::middleware(DashboardAccess::class)->group(function () {
    Route::get('/internal/data', [DashboardDataController::class, 'index']);
    Route::post('/internal/data/{collection}', [DashboardDataController::class, 'save']);
    Route::delete('/internal/data/{collection}/{key}', [DashboardDataController::class, 'destroy']);
    Route::get('/internal/files/{key}', [DashboardDataController::class, 'download']);
    Route::get('/internal/complaints/{key}/lampiran/{index}', [DashboardDataController::class, 'complaintAttachment'])->whereNumber('index');
    Route::get('/internal/complaints/{key}/tindak-lanjut', [DashboardDataController::class, 'complaintFollowUp']);
    Route::post('/internal/documents/{key}/process', [DashboardDataController::class, 'processDocument']);
    Route::get('/{role}/{page?}', function (string $role, ?string $page = null) {
        abort_unless(in_array($page ?? 'dashboard', ['dashboard', 'pengaduan', 'konten', 'jdih', 'basis-ai', 'anggaran', 'analitik', 'pencarian', 'akun', 'peran', 'aktivitas', 'pengaturan'], true), 404);

        return view('dashboard.index', ['role' => $role, 'demo' => false]);
    })->where('role', 'admin|verifikator');
});
