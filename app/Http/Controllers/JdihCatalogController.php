<?php

namespace App\Http\Controllers;

use App\Services\JdihCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class JdihCatalogController extends Controller
{
    public function __construct(private readonly JdihCatalogService $catalog) {}

    public function index(Request $request)
    {
        $filters = $this->validatedFilters($request);

        return view('jdih.index', [
            'catalog' => $this->catalog->search($filters),
            'query' => $filters,
        ]);
    }

    public function search(Request $request): JsonResponse
    {
        $filters = $this->validatedFilters($request);

        try {
            return response()->json($this->catalog->search($filters));
        } catch (Throwable $exception) {
            Log::error('JDIH catalog search failed.', ['exception' => $exception]);

            return response()->json(['message' => 'Katalog JDIH belum dapat dimuat. Silakan coba lagi.'], 503);
        }
    }

    public function show(string $key)
    {
        $detail = $this->catalog->detail($key);
        abort_if($detail === null, 404);

        return view('consultation.reference', $detail);
    }

    public function read(string $key): StreamedResponse|Response
    {
        return $this->fileResponse($key, 'inline');
    }

    public function download(string $key): StreamedResponse|Response
    {
        return $this->fileResponse($key, 'attachment');
    }

    /** @return array{q?: string, category?: string, number?: string, page?: int, per_page?: int} */
    private function validatedFilters(Request $request): array
    {
        return $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:100'],
            'number' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'in:12,24'],
        ]);
    }

    private function fileResponse(string $key, string $disposition): StreamedResponse|Response
    {
        $file = $this->catalog->downloadable($key);
        abort_if($file === null, 404);

        return Storage::disk('local')->response(
            $file['path'],
            $file['filename'],
            ['Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff'],
            $disposition,
        );
    }
}
