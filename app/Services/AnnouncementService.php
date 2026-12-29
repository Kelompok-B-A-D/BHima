<?php

namespace App\Services;

use App\Exceptions\AnnouncementStorageException;
use App\Models\Announcement;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class AnnouncementService
{
    private const STORAGE_DISK = 'local';

    private const STORAGE_DIR = 'announcements';

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor, ?UploadedFile $attachment = null): Announcement
    {
        $newPath = $this->storeAttachment($attachment);

        try {
            return DB::transaction(function () use ($data, $actor, $attachment, $newPath): Announcement {
                $status = (string) $data['status'];
                $publishedAt = $this->resolvePublishedAt($status, $data['published_at'] ?? null, null);
                $publishedBy = $this->resolvePublisher($status, null, $actor, null);

                $announcement = Announcement::create([
                    'title' => (string) $data['title'],
                    'slug' => Announcement::generateUniqueSlug((string) $data['title']),
                    'reference_number' => $data['reference_number'] ?? null,
                    'category' => (string) $data['category'],
                    'summary' => (string) $data['summary'],
                    'content' => (string) $data['content'],
                    'issuer' => (string) $data['issuer'],
                    'status' => $status,
                    'is_pinned' => (bool) ($data['is_pinned'] ?? false),
                    'published_at' => $publishedAt,
                    'expires_at' => isset($data['expires_at']) ? Carbon::parse((string) $data['expires_at']) : null,
                    'reference_url' => $data['reference_url'] ?? null,
                    'attachment_path' => $newPath,
                    'attachment_name' => $newPath !== null && $attachment !== null ? $this->sanitizeAttachmentName($attachment) : null,
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                    'published_by' => $publishedBy,
                ]);

                $this->recordAudit($actor, 'Membuat pengumuman '.$announcement->id.' ('.$announcement->status.')');

                return $announcement;
            });
        } catch (Throwable $exception) {
            $this->deleteStoredFile($newPath);
            throw $exception;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(
        Announcement $announcement,
        array $data,
        User $actor,
        ?UploadedFile $attachment = null,
        bool $removeAttachment = false
    ): Announcement {
        $newPath = $this->storeAttachment($attachment);
        $oldPathToCleanup = null;

        try {
            $updated = DB::transaction(function () use ($announcement, $data, $actor, $attachment, $newPath, $removeAttachment, &$oldPathToCleanup): Announcement {
                /** @var Announcement $locked */
                $locked = Announcement::whereKey($announcement->id)->lockForUpdate()->firstOrFail();
                $previousStatus = $locked->status;
                $targetStatus = (string) $data['status'];

                if (! $locked->canTransitionTo($targetStatus)) {
                    throw ValidationException::withMessages([
                        'status' => 'Perubahan status tidak diizinkan.',
                    ]);
                }

                $attributes = $this->buildUpdatedAttributes($locked, $data, $actor);
                $oldPathToCleanup = $this->applyAttachmentUpdate($locked, $attributes, [
                    'newPath' => $newPath,
                    'attachment' => $attachment,
                    'removeAttachment' => $removeAttachment,
                ]);

                $locked->fill($attributes);
                $locked->save();

                $action = $previousStatus !== $targetStatus
                    ? 'Memperbarui pengumuman '.$locked->id.' ('.$previousStatus.' -> '.$targetStatus.')'
                    : 'Memperbarui pengumuman '.$locked->id;
                $this->recordAudit($actor, $action);

                return $locked;
            });
        } catch (Throwable $exception) {
            $this->deleteStoredFile($newPath);
            throw $exception;
        }

        $this->removeUnusedFile($oldPathToCleanup);

        return $updated;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateStatus(Announcement $announcement, array $data, User $actor): Announcement
    {
        return DB::transaction(function () use ($announcement, $data, $actor): Announcement {
            /** @var Announcement $locked */
            $locked = Announcement::whereKey($announcement->id)->lockForUpdate()->firstOrFail();
            $previousStatus = $locked->status;
            $targetStatus = (string) $data['status'];

            if (! $locked->canTransitionTo($targetStatus)) {
                throw ValidationException::withMessages([
                    'status' => 'Perubahan status tidak diizinkan.',
                ]);
            }

            if (array_key_exists('reference_number', $data)) {
                $locked->reference_number = $data['reference_number'];
            }

            if (in_array($targetStatus, [Announcement::STATUS_SCHEDULED, Announcement::STATUS_PUBLISHED], true) && blank($locked->reference_number)) {
                throw ValidationException::withMessages([
                    'reference_number' => 'Nomor surat/pengumuman wajib diisi untuk status Dijadwalkan atau Terbit.',
                ]);
            }

            $incomingPublishedAt = array_key_exists('published_at', $data) ? $data['published_at'] : null;
            $locked->published_at = $this->resolvePublishedAt($targetStatus, $incomingPublishedAt, $locked->published_at);

            if (array_key_exists('expires_at', $data)) {
                $locked->expires_at = $data['expires_at'] !== null
                    ? Carbon::parse((string) $data['expires_at'])
                    : null;
            }

            $locked->status = $targetStatus;
            $locked->updated_by = $actor->id;
            $locked->published_by = $this->resolvePublisher($targetStatus, $previousStatus, $actor, $locked->published_by);
            $locked->save();

            $this->recordAudit($actor, 'Mengubah status pengumuman '.$locked->id.' ('.$previousStatus.' -> '.$targetStatus.')');

            return $locked;
        });
    }

    public function softDelete(Announcement $announcement, User $actor): void
    {
        DB::transaction(function () use ($announcement, $actor): void {
            /** @var Announcement $locked */
            $locked = Announcement::whereKey($announcement->id)->lockForUpdate()->firstOrFail();
            $locked->updated_by = $actor->id;
            $locked->save();
            $locked->delete();

            $this->recordAudit($actor, 'Menghapus sementara pengumuman '.$locked->id);
        });
    }

    public function restore(Announcement $announcement, User $actor): Announcement
    {
        return DB::transaction(function () use ($announcement, $actor): Announcement {
            /** @var Announcement $locked */
            $locked = Announcement::onlyTrashed()->whereKey($announcement->id)->lockForUpdate()->firstOrFail();
            $locked->restore();
            $locked->updated_by = $actor->id;
            $locked->save();

            $this->recordAudit($actor, 'Memulihkan pengumuman '.$locked->id);

            return $locked;
        });
    }

    /**
     * Permanent deletion helper reserved for dedicated maintenance mechanisms (not standard CRUD UI).
     * Cleans up the private PDF attachment after the database transaction commits.
     */
    public function forceDeleteWithCleanup(Announcement $announcement, User $actor): void
    {
        $oldPath = DB::transaction(function () use ($announcement, $actor): ?string {
            /** @var Announcement $locked */
            $locked = Announcement::withTrashed()->whereKey($announcement->id)->lockForUpdate()->firstOrFail();
            $path = $locked->attachment_path;
            $id = $locked->id;
            $locked->forceDelete();

            $this->recordAudit($actor, 'Menghapus permanen pengumuman '.$id);

            return $path;
        });

        $this->removeUnusedFile($oldPath);
    }

    private function storeAttachment(?UploadedFile $attachment): ?string
    {
        if ($attachment === null) {
            return null;
        }

        $path = $attachment->store(self::STORAGE_DIR, self::STORAGE_DISK);
        if (! $path) {
            throw new AnnouncementStorageException('Unggah lampiran PDF gagal.');
        }

        return $path;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function buildUpdatedAttributes(Announcement $locked, array $data, User $actor): array
    {
        $previousStatus = $locked->status;
        $targetStatus = (string) $data['status'];

        return [
            'title' => (string) $data['title'],
            'reference_number' => array_key_exists('reference_number', $data) ? $data['reference_number'] : $locked->reference_number,
            'category' => (string) $data['category'],
            'summary' => (string) $data['summary'],
            'content' => (string) $data['content'],
            'issuer' => (string) $data['issuer'],
            'status' => $targetStatus,
            'is_pinned' => (bool) ($data['is_pinned'] ?? false),
            'published_at' => $this->resolvePublishedAt($targetStatus, $data['published_at'] ?? null, $locked->published_at),
            'expires_at' => $this->resolveUpdatedExpiresAt($data, $locked->expires_at),
            'reference_url' => array_key_exists('reference_url', $data) ? $data['reference_url'] : $locked->reference_url,
            'updated_by' => $actor->id,
            'published_by' => $this->resolvePublisher($targetStatus, $previousStatus, $actor, $locked->published_by),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveUpdatedExpiresAt(array $data, ?Carbon $existing): ?Carbon
    {
        if (! array_key_exists('expires_at', $data)) {
            return $existing;
        }

        return $data['expires_at'] !== null ? Carbon::parse((string) $data['expires_at']) : null;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array{newPath: ?string, attachment: ?UploadedFile, removeAttachment: bool}  $upload
     */
    private function applyAttachmentUpdate(Announcement $locked, array &$attributes, array $upload): ?string
    {
        if ($upload['newPath'] !== null && $upload['attachment'] !== null) {
            $attributes['attachment_path'] = $upload['newPath'];
            $attributes['attachment_name'] = $this->sanitizeAttachmentName($upload['attachment']);

            return $locked->attachment_path;
        }

        if ($upload['removeAttachment']) {
            $attributes['attachment_path'] = null;
            $attributes['attachment_name'] = null;

            return $locked->attachment_path;
        }

        return null;
    }

    private function sanitizeAttachmentName(UploadedFile $attachment): string
    {
        $name = basename(str_replace('\\', '/', $attachment->getClientOriginalName()));

        return Str::limit($name !== '' ? $name : 'lampiran.pdf', 255, '');
    }

    private function resolvePublishedAt(string $status, mixed $incoming, ?Carbon $existing): ?Carbon
    {
        if ($incoming !== null && $incoming !== '') {
            return Carbon::parse((string) $incoming);
        }

        if ($status === Announcement::STATUS_PUBLISHED && $existing === null) {
            return now();
        }

        return $existing;
    }

    private function resolvePublisher(string $newStatus, ?string $oldStatus, User $actor, ?int $existingPublisherId): ?int
    {
        $isPublishingState = in_array($newStatus, [Announcement::STATUS_PUBLISHED, Announcement::STATUS_SCHEDULED], true);
        if (! $isPublishingState) {
            return $existingPublisherId;
        }

        if ($oldStatus !== $newStatus || $existingPublisherId === null) {
            return $actor->id;
        }

        return $existingPublisherId;
    }

    private function removeUnusedFile(?string $path): void
    {
        if (! $path) {
            return;
        }

        $stillReferenced = Announcement::withTrashed()
            ->where('attachment_path', $path)
            ->exists();

        if (! $stillReferenced) {
            $this->deleteStoredFile($path);
        }
    }

    private function deleteStoredFile(?string $path): void
    {
        if (! $path) {
            return;
        }

        if (Storage::disk(self::STORAGE_DISK)->exists($path) && ! Storage::disk(self::STORAGE_DISK)->delete($path)) {
            report(new RuntimeException('Pembersihan lampiran pengumuman tertunda.'));
        }
    }

    private function recordAudit(User $actor, string $text): void
    {
        DB::table('dashboard_activities')->insert([
            'user_id' => $actor->id,
            'text' => Str::limit($text, 255, ''),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
