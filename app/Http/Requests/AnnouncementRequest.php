<?php

namespace App\Http\Requests;

use App\Models\Announcement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class AnnouncementRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user?->is_active === true && $user?->role === 'admin';
    }

    protected function prepareForValidation(): void
    {
        $nullableFields = ['reference_number', 'published_at', 'expires_at', 'reference_url'];
        $trimmed = [];

        foreach (['title', 'summary', 'issuer', ...$nullableFields] as $field) {
            if (! $this->has($field) || is_array($this->input($field))) {
                continue;
            }

            $value = trim((string) $this->input($field));
            $trimmed[$field] = in_array($field, $nullableFields, true) && $value === '' ? null : $value;
        }

        $this->merge([
            ...$trimmed,
            'is_pinned' => $this->boolean('is_pinned'),
            'remove_attachment' => $this->boolean('remove_attachment'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'reference_number' => [
                'nullable',
                Rule::requiredIf(fn () => in_array($this->input('status'), [
                    Announcement::STATUS_SCHEDULED,
                    Announcement::STATUS_PUBLISHED,
                ], true)),
                'string',
                'max:100',
            ],
            'category' => ['required', 'string', Rule::in(Announcement::CATEGORIES)],
            'summary' => ['required', 'string', 'max:400'],
            'content' => ['required', 'string', 'max:50000'],
            'issuer' => ['required', 'string', 'max:160'],
            'status' => ['required', 'string', Rule::in(Announcement::STATUSES)],
            'is_pinned' => ['boolean'],
            'published_at' => [
                'nullable',
                Rule::requiredIf(fn () => $this->input('status') === Announcement::STATUS_SCHEDULED),
                'date',
            ],
            'expires_at' => ['nullable', 'date'],
            'reference_url' => [
                'nullable',
                'string',
                'max:500',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value === null || $value === '') {
                        return;
                    }

                    $url = (string) $value;
                    $isSafeRelative = str_starts_with($url, '/') && ! str_starts_with($url, '//');
                    $isSafeHttp = filter_var($url, FILTER_VALIDATE_URL) !== false
                        && in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true);

                    if (! $isSafeRelative && ! $isSafeHttp) {
                        $fail('Tautan rujukan harus berupa URL http/https yang valid atau path internal diawali /.');
                    }
                },
            ],
            'attachment' => ['nullable', 'file', 'extensions:pdf', 'mimes:pdf', 'mimetypes:application/pdf', 'max:10240'],
            'remove_attachment' => ['boolean'],
        ];
    }

    public function after(): array
    {
        return [
            fn (Validator $validator) => $this->validateScheduleAndTransition($validator),
        ];
    }

    private function validateScheduleAndTransition(Validator $validator): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        /** @var Announcement|null $existing */
        $existing = $this->route('announcement');
        $targetStatus = (string) $this->input('status');

        if ($existing instanceof Announcement && ! $existing->canTransitionTo($targetStatus)) {
            $validator->errors()->add('status', 'Perubahan status dari '.$existing->statusLabel().' ke '.(Announcement::STATUS_LABELS[$targetStatus] ?? $targetStatus).' tidak diizinkan.');

            return;
        }

        $publishedInput = $this->input('published_at');
        $publishedAt = $publishedInput !== null ? Carbon::parse((string) $publishedInput) : null;

        $this->validateScheduledPublishTime($validator, $existing, $targetStatus, $publishedAt);
        $this->validateExpirationWindow($validator, $targetStatus, $publishedAt);
    }

    private function validateScheduledPublishTime(
        Validator $validator,
        ?Announcement $existing,
        string $targetStatus,
        ?Carbon $publishedAt
    ): void {
        if ($targetStatus !== Announcement::STATUS_SCHEDULED || $publishedAt === null) {
            return;
        }

        $sameExistingSchedule = $existing instanceof Announcement
            && $existing->status === Announcement::STATUS_SCHEDULED
            && $existing->published_at !== null
            && $existing->published_at->equalTo($publishedAt);

        if (! $sameExistingSchedule && $publishedAt->lessThanOrEqualTo(now())) {
            $validator->errors()->add('published_at', 'Waktu publikasi untuk status Dijadwalkan harus di masa mendatang.');
        }
    }

    private function validateExpirationWindow(Validator $validator, string $targetStatus, ?Carbon $publishedAt): void
    {
        $expiresInput = $this->input('expires_at');
        if ($expiresInput === null) {
            return;
        }

        $expiresAt = Carbon::parse((string) $expiresInput);
        $effectivePublishedAt = $publishedAt ?? ($targetStatus === Announcement::STATUS_PUBLISHED ? now() : null);

        if ($effectivePublishedAt !== null && $expiresAt->lessThanOrEqualTo($effectivePublishedAt)) {
            $validator->errors()->add('expires_at', 'Waktu berakhir tayang harus lebih besar dari waktu publikasi.');
        }
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'required' => 'Kolom :attribute wajib diisi.',
            'string' => 'Kolom :attribute harus berupa teks.',
            'in' => 'Pilihan :attribute tidak valid.',
            'date' => 'Format tanggal :attribute tidak valid.',
            'max.string' => 'Kolom :attribute maksimal :max karakter.',
            'attachment.file' => 'Lampiran PDF gagal diunggah.',
            'attachment.max' => 'Ukuran lampiran PDF maksimal 10 MB.',
            'attachment.mimes' => 'Lampiran harus berupa dokumen PDF.',
            'attachment.mimetypes' => 'Lampiran harus berupa dokumen PDF.',
            'attachment.extensions' => 'Ekstensi lampiran harus .pdf.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title' => 'judul',
            'reference_number' => 'nomor surat/pengumuman',
            'category' => 'kategori',
            'summary' => 'ringkasan',
            'content' => 'isi pengumuman',
            'issuer' => 'instansi penerbit',
            'status' => 'status publikasi',
            'published_at' => 'waktu publikasi',
            'expires_at' => 'waktu berakhir tayang',
            'reference_url' => 'tautan rujukan',
            'attachment' => 'lampiran PDF',
        ];
    }
}
