<?php

namespace App\Http\Requests;

use App\Models\Announcement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class AnnouncementStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user?->is_active === true && $user?->role === 'admin';
    }

    protected function prepareForValidation(): void
    {
        $nullableFields = ['reference_number', 'published_at', 'expires_at'];
        $trimmed = [];

        foreach ($nullableFields as $field) {
            if (! $this->has($field) || is_array($this->input($field))) {
                continue;
            }

            $value = trim((string) $this->input($field));
            $trimmed[$field] = $value === '' ? null : $value;
        }

        $this->merge($trimmed);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in(Announcement::STATUSES)],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'published_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date'],
        ];
    }

    public function after(): array
    {
        return [
            fn (Validator $validator) => $this->validateStatusChange($validator),
        ];
    }

    private function validateStatusChange(Validator $validator): void
    {
        /** @var Announcement|null $announcement */
        $announcement = $this->route('announcement');
        if ($validator->errors()->isNotEmpty() || ! $announcement instanceof Announcement) {
            return;
        }

        $targetStatus = (string) $this->input('status');
        if (! $announcement->canTransitionTo($targetStatus)) {
            $validator->errors()->add('status', 'Perubahan status dari '.$announcement->statusLabel().' ke '.(Announcement::STATUS_LABELS[$targetStatus] ?? $targetStatus).' tidak diizinkan.');

            return;
        }

        $this->validateRequiredReference($validator, $announcement, $targetStatus);
        $publishedAt = $this->resolveEffectivePublishedAt($announcement);
        $this->validateScheduledStatus($validator, $announcement, $targetStatus, $publishedAt);
        $this->validateExpiryWindow($validator, $announcement, $targetStatus, $publishedAt);
    }

    private function validateRequiredReference(Validator $validator, Announcement $announcement, string $targetStatus): void
    {
        $effectiveReference = $this->has('reference_number')
            ? $this->input('reference_number')
            : $announcement->reference_number;

        if (in_array($targetStatus, [Announcement::STATUS_SCHEDULED, Announcement::STATUS_PUBLISHED], true) && blank($effectiveReference)) {
            $validator->errors()->add('reference_number', 'Nomor surat/pengumuman wajib diisi untuk status Dijadwalkan atau Terbit.');
        }
    }

    private function resolveEffectivePublishedAt(Announcement $announcement): ?Carbon
    {
        $publishedInput = $this->has('published_at') ? $this->input('published_at') : null;

        return $publishedInput !== null
            ? Carbon::parse((string) $publishedInput)
            : $announcement->published_at;
    }

    private function validateScheduledStatus(
        Validator $validator,
        Announcement $announcement,
        string $targetStatus,
        ?Carbon $publishedAt
    ): void {
        if ($targetStatus !== Announcement::STATUS_SCHEDULED) {
            return;
        }

        if ($publishedAt === null) {
            $validator->errors()->add('published_at', 'Waktu publikasi wajib diisi untuk status Dijadwalkan.');

            return;
        }

        if ($publishedAt->lessThanOrEqualTo(now()) && $announcement->status !== Announcement::STATUS_SCHEDULED) {
            $validator->errors()->add('published_at', 'Waktu publikasi untuk status Dijadwalkan harus di masa mendatang.');
        }
    }

    private function validateExpiryWindow(
        Validator $validator,
        Announcement $announcement,
        string $targetStatus,
        ?Carbon $publishedAt
    ): void {
        $expiresAt = $this->resolveEffectiveExpiresAt($announcement);
        $effectivePublishedAt = $publishedAt ?? ($targetStatus === Announcement::STATUS_PUBLISHED ? now() : null);

        if ($expiresAt !== null && $effectivePublishedAt !== null && $expiresAt->lessThanOrEqualTo($effectivePublishedAt)) {
            $validator->errors()->add('expires_at', 'Waktu berakhir tayang harus lebih besar dari waktu publikasi.');
        }
    }

    private function resolveEffectiveExpiresAt(Announcement $announcement): ?Carbon
    {
        if (! $this->has('expires_at')) {
            return $announcement->expires_at;
        }

        $input = $this->input('expires_at');

        return $input !== null ? Carbon::parse((string) $input) : null;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.required' => 'Status publikasi wajib dipilih.',
            'status.in' => 'Pilihan status publikasi tidak valid.',
            'date' => 'Format tanggal :attribute tidak valid.',
            'reference_number.max' => 'Nomor surat/pengumuman maksimal 100 karakter.',
        ];
    }
}
