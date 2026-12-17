<?php

namespace App\Services\Analysis;

use App\Contracts\AnalysisProvider;

class MockProvider implements AnalysisProvider
{
    public function name(): string
    {
        return 'mock';
    }

    /**
     * Susun analisis pasal, rujukan, dan estimasi ancaman sanksi murni dari chunk hasil retrieval.
     *
     * @param  list<array<string, mixed>>  $chunks
     * @return array{
     *     rujukan: list<array{dokumen: string, nomor_tahun: string, tautan: string}>,
     *     pasal_relevan: list<array{pasal: string, dokumen: string, penjelasan_awam: string, alasan_terkait_kronologi: string}>,
     *     ancaman_sanksi: list<array{pasal: string, jenis: string, bunyi_sanksi_ringkas: string, dokumen: string}>,
     *     perlu_eskalasi: bool,
     *     catatan: string
     * }
     */
    public function analyze(string $chronology, array $chunks): array
    {
        $noSanctionText = (string) config(
            'legal_analysis.no_sanction_text',
            'Tidak tercantum dalam potongan pasal yang ditemukan'
        );

        if (empty($chunks)) {
            return [
                'rujukan' => [],
                'pasal_relevan' => [],
                'ancaman_sanksi' => [],
                'perlu_eskalasi' => true,
                'catatan' => 'Konteks pasal JDIH atau SOP layanan tidak ditemukan untuk kronologi ini. Silakan gunakan tombol Ajukan Pengaduan agar permasalahan Anda ditindaklanjuti langsung oleh petugas verifikator BHIMA.',
            ];
        }

        $state = [
            'no_sanction_text' => $noSanctionText,
            'rujukan' => [],
            'seen_docs' => [],
            'pasal_relevan' => [],
            'ancaman_sanksi' => [],
            'has_sanction' => false,
            'amended_notes' => [],
        ];

        foreach ($chunks as $chunk) {
            $this->processChunk($chunk, $chronology, $state);
        }

        $perluEskalasi = $this->shouldEscalate($chronology, $chunks, $state['has_sanction']);
        $catatan = 'Daftar pasal di atas merupakan pasal yang berpotensi terkait berdasarkan pencocokan kronologi terhadap dokumen JDIH dan SOP layanan, bukan putusan bahwa pelanggaran pasti terjadi. ';
        if (! empty($state['amended_notes'])) {
            $catatan .= 'Catatan status peraturan: '.implode('; ', array_values($state['amended_notes'])).'. ';
        }
        $catatan .= (string) config('legal_analysis.disclaimer');

        return [
            'rujukan' => $state['rujukan'],
            'pasal_relevan' => $state['pasal_relevan'],
            'ancaman_sanksi' => $state['ancaman_sanksi'],
            'perlu_eskalasi' => $perluEskalasi,
            'catatan' => $catatan,
        ];
    }

    /**
     * @param  array<string, mixed>  $chunk
     * @param  array<string, mixed>  $state
     */
    private function processChunk(array $chunk, string $chronology, array &$state): void
    {
        if (strtolower((string) ($chunk['status_berlaku'] ?? 'berlaku')) === 'dicabut') {
            return;
        }

        $fields = $this->extractChunkFields($chunk);
        if ($fields['document_name'] === '' || $fields['article_label'] === '' || $fields['content'] === '') {
            return;
        }

        $nomorTahun = $this->formatNomorTahun($fields['document_number'], $fields['document_year']);
        $docDedupKey = mb_strtolower($fields['document_name'].'|'.$nomorTahun, 'UTF-8');
        $this->appendRujukanEntry($fields, $nomorTahun, $docDedupKey, $state);

        $state['pasal_relevan'][] = [
            'pasal' => $fields['article_label'],
            'dokumen' => $fields['document_name'],
            'penjelasan_awam' => $this->buildPlainExplanation($fields['article_label'], $fields['document_name'], $fields['content']),
            'alasan_terkait_kronologi' => $this->buildRelevanceReason($fields),
        ];

        $extractedSanction = $fields['sanksi_teks'] !== ''
            ? [
                'jenis' => $fields['sanksi_jenis'],
                'bunyi_sanksi_ringkas' => $fields['sanksi_teks'],
            ]
            : self::extractSanctionFromChunkContent($fields['content'], $state['no_sanction_text']);

        if ($extractedSanction['bunyi_sanksi_ringkas'] !== $state['no_sanction_text']) {
            $state['has_sanction'] = true;
        }

        $state['ancaman_sanksi'][] = [
            'pasal' => $fields['article_label'],
            'jenis' => $extractedSanction['jenis'],
            'bunyi_sanksi_ringkas' => $extractedSanction['bunyi_sanksi_ringkas'],
            'dokumen' => $fields['document_name'],
        ];
    }

    /**
     * @param  array<string, mixed>  $chunk
     * @return array<string, string>
     */
    private function extractChunkFields(array $chunk): array
    {
        return [
            'document_name' => trim((string) ($chunk['document_name'] ?? '')),
            'document_number' => trim((string) ($chunk['document_number'] ?? '')),
            'document_year' => trim((string) ($chunk['document_year'] ?? '')),
            'article_label' => trim((string) ($chunk['article_label'] ?? '')),
            'source_url' => trim((string) ($chunk['source_url'] ?? '')),
            'source_page_url' => trim((string) ($chunk['source_page_url'] ?? '')),
            'status_berlaku' => strtolower(trim((string) ($chunk['status_berlaku'] ?? 'berlaku'))),
            'diubah_oleh' => trim((string) ($chunk['diubah_oleh'] ?? '')),
            'content' => trim((string) ($chunk['content'] ?? '')),
            'topic' => trim((string) ($chunk['topic'] ?? 'Layanan Publik')),
            'sanksi_teks' => trim((string) ($chunk['sanksi_teks'] ?? '')),
            'sanksi_jenis' => strtolower(trim((string) ($chunk['sanksi_jenis'] ?? 'lainnya'))) ?: 'lainnya',
        ];
    }

    /**
     * @param  array<string, string>  $fields
     * @param  array<string, mixed>  $state
     */
    private function appendRujukanEntry(array $fields, string $nomorTahun, string $docDedupKey, array &$state): void
    {
        if (isset($state['seen_docs'][$docDedupKey])) {
            return;
        }

        $state['seen_docs'][$docDedupKey] = true;
        $entry = [
            'dokumen' => $fields['document_name'],
            'nomor_tahun' => $nomorTahun,
            'tautan' => $fields['source_url'],
            'status_berlaku' => $fields['status_berlaku'],
        ];
        if ($fields['source_page_url'] !== '') {
            $entry['tautan_resmi'] = $fields['source_page_url'];
        }
        if ($fields['diubah_oleh'] !== '') {
            $entry['diubah_oleh'] = $fields['diubah_oleh'];
            if ($fields['status_berlaku'] === 'diubah') {
                $state['amended_notes'][$docDedupKey] = "{$fields['document_name']} ({$nomorTahun}) diubah oleh {$fields['diubah_oleh']}";
            }
        }
        $state['rujukan'][] = $entry;
    }

    /**
     * Ekstrak bunyi sanksi eksplisit HANYA dari teks chunk.
     * Bila tidak terdapat rumusan sanksi eksplisit di dalam teks chunk, kembalikan teks default.
     *
     * @return array{jenis: string, bunyi_sanksi_ringkas: string}
     */
    public static function extractSanctionFromChunkContent(string $content, string $noSanctionText = 'Tidak tercantum dalam potongan pasal yang ditemukan'): array
    {
        $normalized = trim(preg_replace('/\s+/u', ' ', $content) ?? '');
        if ($normalized === '') {
            return [
                'jenis' => 'lainnya',
                'bunyi_sanksi_ringkas' => $noSanctionText,
            ];
        }

        $sentences = preg_split('/\.(?!\d)/u', $normalized) ?: [$normalized];
        $matchers = [
            'pidana' => [
                '/dipidana\s+dengan\s+/iu',
                '/(?:pidana\s+penjara|penjara\s+paling\s+lama|pidana\s+denda)/iu',
            ],
            'administratif' => [
                '/(?:dijatuhi\s+hukuman\s+disiplin|dikenakan\s+sanksi\s+administratif|sanksi\s+administratif\s+berupa|dikenakan\s+denda\s+sesuai)/iu',
            ],
            'perdata' => [
                '/(?:berhak\s+menggugat\s+dan\s+menerima\s+ganti\s+rugi|bertanggung\s+jawab\s+memberikan\s+ganti\s+rugi|pemberian\s+ganti\s+rugi\s+berupa)/iu',
            ],
        ];

        foreach ($matchers as $jenis => $patterns) {
            $excerpt = self::matchSanctionExcerpt($sentences, $patterns);
            if ($excerpt !== null) {
                return [
                    'jenis' => $jenis,
                    'bunyi_sanksi_ringkas' => $excerpt,
                ];
            }
        }

        return [
            'jenis' => 'lainnya',
            'bunyi_sanksi_ringkas' => $noSanctionText,
        ];
    }

    /**
     * @param  list<string>  $sentences
     * @param  list<string>  $patterns
     */
    private static function matchSanctionExcerpt(array $sentences, array $patterns): ?string
    {
        foreach ($patterns as $pattern) {
            foreach ($sentences as $sentence) {
                if (preg_match($pattern, $sentence, $match, PREG_OFFSET_CAPTURE) === 1) {
                    return trim(substr($sentence, $match[0][1]), ' .;,');
                }
            }
        }

        return null;
    }

    private function formatNomorTahun(string $docNumber, string $docYear): string
    {
        if ($docNumber === '' && $docYear === '') {
            return '-';
        }
        if ($docYear === '' || str_contains(mb_strtolower($docNumber, 'UTF-8'), mb_strtolower($docYear, 'UTF-8'))) {
            return $docNumber;
        }

        return trim($docNumber.' Tahun '.$docYear);
    }

    private function buildPlainExplanation(string $articleLabel, string $docName, string $content): string
    {
        $glossary = $this->buildSimpleTermNote($content);

        return sprintf(
            'Pasal yang berpotensi terkait (%s pada %s): %s%s',
            $articleLabel,
            $docName,
            $content,
            $glossary !== '' ? ' '.$glossary : ''
        );
    }

    private function buildSimpleTermNote(string $content): string
    {
        $lower = mb_strtolower($content, 'UTF-8');
        $notes = [
            'bipartit' => '(Istilah bipartit berarti perundingan musyawarah langsung antara pekerja dan pengusaha).',
            'gawat darurat' => '(Gawat darurat berarti kondisi medis mengancam nyawa yang wajib ditangani segera tanpa syarat uang muka).',
            'gratifikasi' => '(Pungutan di luar ketentuan resmi dilarang dalam pelayanan masyarakat).',
            'pungutan' => '(Pungutan di luar ketentuan resmi dilarang dalam pelayanan masyarakat).',
            'litigasi' => '(Litigasi adalah penanganan di pengadilan, sedangkan nonlitigasi di luar pengadilan seperti mediasi/konsultasi).',
            'nonlitigasi' => '(Litigasi adalah penanganan di pengadilan, sedangkan nonlitigasi di luar pengadilan seperti mediasi/konsultasi).',
        ];

        foreach ($notes as $keyword => $note) {
            if (str_contains($lower, $keyword)) {
                return $note;
            }
        }

        return '';
    }

    /**
     * @param  array<string, string>  $fields
     */
    private function buildRelevanceReason(array $fields): string
    {
        $content = $fields['content'];
        $snippet = mb_strlen($content) > 140 ? mb_substr($content, 0, 137).'...' : $content;
        $topic = $fields['topic'];

        return sprintf(
            'Ketentuan %s dalam %s berpotensi terkait dengan kronologi warga pada kategori %s karena memuat aturan: "%s"',
            $fields['article_label'],
            $fields['document_name'],
            $topic !== '' ? $topic : 'Layanan Hukum',
            $snippet
        );
    }

    /**
     * @param  list<array<string, mixed>>  $chunks
     */
    private function shouldEscalate(string $chronology, array $chunks, bool $hasSanctionInContext): bool
    {
        if (empty($chunks) || $hasSanctionInContext) {
            return true;
        }

        $lower = mb_strtolower($chronology, 'UTF-8');
        $escalationTriggers = [
            'pungli', 'uang rokok', 'uang pelicin', 'dimintai biaya', 'dimintai uang',
            'ditolak', 'uang muka', 'deposit', 'dipecat', 'phk', 'gaji belum dibayar',
            'ijazah ditahan', 'serobot', 'patok', 'rusak', 'berlubang', 'kecelakaan',
            'kdrt', 'kekerasan', 'dipukul', 'ancaman', 'sebar data', 'pinjol', 'lapor',
        ];

        foreach ($escalationTriggers as $keyword) {
            if (str_contains($lower, $keyword)) {
                return true;
            }
        }

        $topScore = (float) ($chunks[0]['score'] ?? 0.0);

        return $topScore < 0.45;
    }
}
