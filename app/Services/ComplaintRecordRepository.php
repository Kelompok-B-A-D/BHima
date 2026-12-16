<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

// Tempat semua akses ke tabel dashboard_records (collection 'complaints').
class ComplaintRecordRepository
{
    private const COLLECTION = 'complaints';

    public function find(string $ticket): ?object
    {
        return $this->query($ticket)->first();
    }

    // Dipakai di dalam DB::transaction supaya baris terkunci saat diubah.
    public function findForUpdate(string $ticket): ?object
    {
        return $this->query($ticket)->lockForUpdate()->first();
    }

    public function updatePayload(string $ticket, array $payload): void
    {
        $this->query($ticket)->update([
            'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
    }

    // Ubah JSON (string) jadi array. Kalau kosong/rusak hasilnya array kosong.
    public function decode(mixed $raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }

        if (! is_string($raw) || $raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    private function query(string $ticket)
    {
        return DB::table('dashboard_records')
            ->where('collection', self::COLLECTION)
            ->where('record_key', $ticket);
    }
}
