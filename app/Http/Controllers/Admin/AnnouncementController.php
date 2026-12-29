<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\AnnouncementRequest;
use App\Http\Requests\AnnouncementStatusRequest;
use App\Models\Announcement;
use App\Services\AnnouncementService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class AnnouncementController extends Controller
{
    public function __construct(private readonly AnnouncementService $service) {}

    private function authorizeAdmin(Request $request): void
    {
        $user = $request->user();

        abort_unless($user?->is_active === true && $user?->role === 'admin', 403);
    }

    public function index(Request $request): View
    {
        $this->authorizeAdmin($request);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:200'],
            'category' => ['nullable', 'string', Rule::in(Announcement::CATEGORIES)],
            'status' => ['nullable', 'string', Rule::in(Announcement::STATUSES)],
            'trashed' => ['nullable', 'in:0,1'],
        ]);

        $showTrashed = ($filters['trashed'] ?? '0') === '1';

        $query = $showTrashed ? Announcement::onlyTrashed() : Announcement::query();

        $announcements = $query
            ->with(['creator:id,name', 'publisher:id,name'])
            ->search($filters['q'] ?? null)
            ->category($filters['category'] ?? null)
            ->status($filters['status'] ?? null)
            ->orderByDesc('is_pinned')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate(12)
            ->withQueryString();

        return view('admin.announcements.index', [
            'announcements' => $announcements,
            'filters' => $filters,
            'categories' => Announcement::CATEGORIES,
            'statuses' => Announcement::STATUS_LABELS,
            'showTrashed' => $showTrashed,
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorizeAdmin($request);

        return view('admin.announcements.form', [
            'announcement' => null,
            'categories' => Announcement::CATEGORIES,
            'statuses' => Announcement::STATUS_LABELS,
            'allowedTransitions' => Announcement::STATUSES,
        ]);
    }

    public function store(AnnouncementRequest $request): RedirectResponse
    {
        try {
            $this->service->create(
                $request->validated(),
                $request->user(),
                $request->file('attachment')
            );
        } catch (ValidationException|HttpExceptionInterface $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);

            return back()
                ->withInput($request->except('attachment'))
                ->withErrors(['save' => 'Pengumuman belum berhasil disimpan. Silakan coba kembali.']);
        }

        return redirect()
            ->route('admin.announcements.index')
            ->with('success', 'Pengumuman resmi berhasil disimpan.');
    }

    public function edit(Request $request, Announcement $announcement): View
    {
        $this->authorizeAdmin($request);

        return view('admin.announcements.form', [
            'announcement' => $announcement,
            'categories' => Announcement::CATEGORIES,
            'statuses' => Announcement::STATUS_LABELS,
            'allowedTransitions' => $announcement->allowedTransitions(),
        ]);
    }

    public function update(AnnouncementRequest $request, Announcement $announcement): RedirectResponse
    {
        try {
            $this->service->update(
                $announcement,
                $request->validated(),
                $request->user(),
                $request->file('attachment'),
                $request->boolean('remove_attachment')
            );
        } catch (ValidationException|HttpExceptionInterface $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);

            return back()
                ->withInput($request->except('attachment'))
                ->withErrors(['save' => 'Perubahan pengumuman belum berhasil disimpan. Silakan coba kembali.']);
        }

        return redirect()
            ->route('admin.announcements.index')
            ->with('success', 'Pengumuman resmi berhasil diperbarui.');
    }

    public function updateStatus(AnnouncementStatusRequest $request, Announcement $announcement): RedirectResponse
    {
        try {
            $this->service->updateStatus($announcement, $request->validated(), $request->user());
        } catch (ValidationException|AuthorizationException|ModelNotFoundException|HttpExceptionInterface $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['save' => 'Status pengumuman belum berhasil diperbarui. Silakan coba kembali.']);
        }

        return redirect()
            ->route('admin.announcements.index')
            ->with('success', 'Status pengumuman berhasil diperbarui.');
    }

    public function destroy(Request $request, Announcement $announcement): RedirectResponse
    {
        $this->authorizeAdmin($request);

        try {
            $this->service->softDelete($announcement, $request->user());
        } catch (ValidationException|AuthorizationException|ModelNotFoundException|HttpExceptionInterface $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['save' => 'Pengumuman belum berhasil dihapus. Silakan coba kembali.']);
        }

        return redirect()
            ->route('admin.announcements.index')
            ->with('success', 'Pengumuman dipindahkan ke arsip terhapus dan dapat dipulihkan.');
    }

    public function restore(Request $request, int $id): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $announcement = Announcement::onlyTrashed()->findOrFail($id);

        try {
            $this->service->restore($announcement, $request->user());
        } catch (ValidationException|AuthorizationException|ModelNotFoundException|HttpExceptionInterface $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['save' => 'Pengumuman belum berhasil dipulihkan. Silakan coba kembali.']);
        }

        return redirect()
            ->route('admin.announcements.index', ['trashed' => '1'])
            ->with('success', 'Pengumuman resmi berhasil dipulihkan.');
    }
}
