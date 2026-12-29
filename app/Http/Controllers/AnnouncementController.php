<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnnouncementController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:200'],
            'category' => ['nullable', 'string', Rule::in(Announcement::CATEGORIES)],
        ]);

        $announcements = Announcement::published()
            ->search($filters['q'] ?? null)
            ->category($filters['category'] ?? null)
            ->pinnedFirst()
            ->paginate(12)
            ->withQueryString();

        return view('announcements.index', [
            'announcements' => $announcements,
            'filters' => $filters,
            'categories' => Announcement::CATEGORIES,
        ]);
    }

    public function show(string $slug): View
    {
        $announcement = Announcement::published()
            ->where('slug', $slug)
            ->firstOrFail();

        return view('announcements.show', [
            'announcement' => $announcement,
        ]);
    }

    public function download(Request $request, string $slug): StreamedResponse
    {
        $announcement = Announcement::withTrashed()
            ->where('slug', $slug)
            ->firstOrFail();

        $user = $request->user();
        $isActiveAdmin = $user?->is_active === true && $user?->role === 'admin';

        abort_unless($announcement->isPubliclyVisible() || $isActiveAdmin, 404);
        abort_unless(
            $announcement->attachment_path !== null && Storage::disk('local')->exists($announcement->attachment_path),
            404
        );

        $downloadName = (Str::slug($announcement->title) ?: 'pengumuman').'.pdf';

        return Storage::disk('local')->download(
            $announcement->attachment_path,
            $downloadName,
            [
                'Content-Type' => 'application/pdf',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ]
        );
    }
}
