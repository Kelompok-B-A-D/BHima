<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class LegalRetrievalService
{
    /**
     * Kamus ekspansi ungkapan bahasa awam warga ke terminologi hukum & SOP layanan.
     *
     * @var array<string, string>
     */
    private const COLLOQUIAL_EXPANSIONS = [
        'uang rokok' => 'pungutan liar biaya tidak resmi gratis saber pungli',
        'uang pelicin' => 'pungutan liar biaya tidak resmi suap saber pungli',
        'uang kopi' => 'pungutan liar biaya tidak resmi gratis',
        'biaya tambahan' => 'pungutan liar biaya tidak resmi gratis',
        'minta uang' => 'pungutan liar biaya tidak resmi pemerasan',
        'dimintai uang' => 'pungutan liar biaya tidak resmi pemerasan',
        'dimintai biaya' => 'pungutan liar biaya tidak resmi gratis',
        'dimintain duit' => 'pungutan liar biaya tidak resmi gratis tidak dipungut biaya',
        'minta duit' => 'pungutan liar biaya tidak resmi gratis tidak dipungut biaya',
        'dimintai duit' => 'pungutan liar biaya tidak resmi gratis tidak dipungut biaya',
        'calo' => 'pungutan liar perantara tidak resmi pelayanan publik',
        'buat ktp' => 'penerbitan ktp elektronik administrasi kependudukan disdukcapil gratis',
        'bikin ktp' => 'penerbitan ktp elektronik administrasi kependudukan disdukcapil gratis',
        'urus ktp' => 'penerbitan ktp elektronik administrasi kependudukan disdukcapil gratis',
        'ktp hilang' => 'penerbitan ktp elektronik hilang surat kehilangan kepolisian gratis',
        'ktp ilang' => 'penerbitan ktp elektronik hilang surat kehilangan kepolisian gratis',
        'ktp saya ilang' => 'penerbitan ktp elektronik hilang surat kehilangan kepolisian gratis',
        'ktp rusak' => 'penerbitan ktp elektronik rusak penggantian disdukcapil',
        'pindah domisili' => 'pendaftaran penduduk perpindahan domisili administrasi kependudukan disdukcapil gratis',
        'kartu keluarga' => 'penerbitan kartu keluarga kk administrasi kependudukan',
        'akta lahir' => 'penerbitan akta kelahiran pencatatan sipil disdukcapil',
        'ditolak rumah sakit' => 'gawat darurat fasilitas pelayanan kesehatan dilarang menolak pasien igd',
        'ditolak igd' => 'gawat darurat fasilitas pelayanan kesehatan dilarang menolak pasien igd',
        'ugd' => 'igd gawat darurat fasilitas pelayanan kesehatan rumah sakit pertolongan pertama',
        'serangan jantung' => 'gawat darurat igd penyelamatan nyawa pasien rumah sakit pertolongan pertama',
        'bayar dp' => 'gawat darurat dilarang meminta uang muka deposit pasien igd rumah sakit',
        'minta dp' => 'gawat darurat dilarang meminta uang muka deposit pasien igd rumah sakit',
        'uang muka' => 'gawat darurat dilarang meminta uang muka deposit pasien rumah sakit',
        'deposit rumah sakit' => 'gawat darurat dilarang meminta uang muka deposit pasien rumah sakit',
        'salah memberikan obat' => 'kelalaian tenaga medis kesalahan pemberian obat malapraktik kerugian pasien majelis disiplin profesi',
        'salah kasih obat' => 'kelalaian tenaga medis kesalahan pemberian obat malapraktik kerugian pasien majelis disiplin profesi',
        'malapraktik' => 'kelalaian tenaga medis kealpaan kerugian pasien rumah sakit majelis disiplin profesi',
        'bpjs mati' => 'jaminan kesehatan bpjs pbi nonaktif reaktivasi darurat sktm',
        'bpjs nonaktif' => 'jaminan kesehatan bpjs pbi nonaktif reaktivasi darurat sktm',
        'menunggak iuran' => 'peserta pbpu mandiri tidak membayar iuran diberhentikan sementara menunggak iuran rehab bpjs',
        'jalan rusak' => 'perbaikan jalan rusak berlubang kecelakaan lalu lintas rambu pupr',
        'jalan berlubang' => 'perbaikan jalan rusak berlubang kecelakaan lalu lintas rambu pupr',
        'bolong' => 'perbaikan jalan rusak berlubang kecelakaan lalu lintas penyelenggara jalan pupr',
        'jatoh motor' => 'kecelakaan lalu lintas jalan rusak berlubang korban luka',
        'tabrak lari' => 'kecelakaan lalu lintas pengemudi kendaraan bermotor tidak menghentikan kendaraan tidak memberikan pertolongan tidak melaporkan kepolisian',
        'banjir' => 'drainase jalan tersumbat genangan pemeliharaan pupr lingkungan',
        'dipecat' => 'pemutusan hubungan kerja phk pesangon bipartit mediasi disnaker',
        'phk sepihak' => 'pemutusan hubungan kerja phk pesangon bipartit mediasi disnaker',
        'gaji belum dibayar' => 'keterlambatan pembayaran upah gaji denda pengupahan disnaker',
        'upah belum dibayar' => 'keterlambatan pembayaran upah gaji denda pengupahan disnaker',
        'tidak bayar gaji' => 'keterlambatan pembayaran upah gaji wajib membayar upah tepat waktu pengupahan disnaker',
        'ga bayar gaji' => 'keterlambatan pembayaran upah gaji wajib membayar upah tepat waktu pengupahan disnaker',
        'gaji di bawah umr' => 'dilarang membayar upah lebih rendah dari upah minimum ump umk pengupahan disnaker',
        'di bawah umr' => 'dilarang membayar upah lebih rendah dari upah minimum ump umk pengupahan disnaker',
        'di bawah umk' => 'dilarang membayar upah lebih rendah dari upah minimum ump umk pengupahan disnaker',
        'lembur' => 'melebihi waktu kerja wajib membayar upah kerja lembur pengupahan disnaker',
        'thr' => 'tunjangan hari raya keagamaan wajib dibayarkan pengusaha denda keterlambatan pengupahan',
        'gaji ditahan' => 'keterlambatan pembayaran upah gaji pengupahan disnaker',
        'ijazah ditahan' => 'larangan menahan dokumen asli ijazah pekerja ketenagakerjaan disnaker',
        'tahan ijazah' => 'larangan menahan dokumen asli ijazah pekerja ketenagakerjaan disnaker',
        'asisten rumah tangga' => 'orang yang bekerja membantu rumah tangga menetap lingkup rumah tangga kdrt penelantaran upah',
        'tanah diserobot' => 'sengketa batas bidang tanah penyerobotan patok mediasi pertanahan bpn',
        'serobot tanah' => 'sengketa batas bidang tanah penyerobotan patok mediasi pertanahan bpn',
        'patok tanah' => 'sengketa batas bidang tanah penetapan batas mediasi pertanahan bpn',
        'batas tanah' => 'sengketa batas bidang tanah penetapan batas mediasi pertanahan bpn',
        'melebihi batas' => 'sengketa batas bidang tanah penetapan batas mediasi pertanahan bpn',
        'developer' => 'peralihan hak atas tanah jual beli kavling akta ppat pendaftaran tanah kantor pertanahan tidak menepati pesanan',
        'membagi warisan' => 'ahli waris perselisihan pembagian harta warisan musyawarah kekeluargaan surat keterangan waris',
        'rumah warisan' => 'ahli waris perselisihan pembagian harta warisan musyawarah kekeluargaan surat keterangan waris',
        'sertifikat hilang' => 'sertipikat pengganti hilang pendaftaran tanah kantor pertanahan',
        'sertifikat' => 'sertipikat pendaftaran tanah',
        'pinjol' => 'pinjaman online penagihan ancaman sebar data pribadi ojk',
        'debt collector' => 'penagihan ancaman kekerasan mempermalukan konsumen ojk data pribadi',
        'jam berapa' => 'pukul waktu jadwal',
        'sarana komunikasi' => 'pukul senin sabtu penagihan komunikasi',
        'sebar data' => 'mengungkapkan menyebarkan data pribadi tanpa persetujuan pidana pdp',
        'sebar foto' => 'mengungkapkan menyebarkan data pribadi tanpa persetujuan pidana pdp',
        'menyebarkan foto pribadi' => 'mengungkapkan menyebarkan data pribadi tanpa persetujuan pidana pdp',
        'bantuan hukum' => 'bantuan hukum cuma-cuma gratis masyarakat miskin sktm posbakum obh',
        'tidak mampu bayar pengacara' => 'bantuan hukum cuma-cuma gratis masyarakat miskin sktm posbakum obh',
        'pengacara gratis' => 'bantuan hukum cuma-cuma gratis masyarakat miskin sktm posbakum obh',
        'kdrt' => 'kekerasan dalam rumah tangga fisik psikis perlindungan korban uptd ppa',
        'dipukul suami' => 'kekerasan dalam rumah tangga fisik perlindungan sementara kepolisian uptd ppa',
        'mukulin' => 'kekerasan dalam rumah tangga kdrt fisik perlindungan sementara kepolisian uptd ppa',
        'dibully' => 'kekerasan terhadap anak perundungan bullying sekolah pendampingan psikologis visum uptd ppa',
        'pencabulan' => 'kekerasan seksual perlindungan anak korban uptd ppa',
        'pelecehan seksual' => 'kekerasan seksual perlindungan korban uptd ppa',
        'dana desa' => 'keterbukaan informasi publik transparansi anggaran apbdes pemerintah desa ppid',
        'korupsi dana desa' => 'tindak pidana korupsi menyalahgunakan kewenangan jabatan merugikan keuangan negara dana desa apbdes',
        'kades' => 'kepala desa pemerintah desa transparansi apbdes dana desa',
        'apbdes' => 'keterbukaan informasi publik transparansi anggaran apbdes pemerintah desa ppid',
        'memotong uang bantuan' => 'pungutan liar menyalahgunakan kekuasaan menerima pembayaran dengan potongan bantuan sosial blt',
        'potong bantuan' => 'pungutan liar menyalahgunakan kekuasaan menerima pembayaran dengan potongan bantuan sosial blt',
        'belanja hp' => 'menawarkan barang melalui pesanan marketplace tidak menepati pesanan perlindungan konsumen ganti rugi bpsk',
        'marketplace' => 'menawarkan barang melalui pesanan marketplace tidak menepati pesanan perlindungan konsumen ganti rugi bpsk',
        'barang tidak dikirim' => 'menawarkan barang melalui pesanan tidak menepati pesanan perlindungan konsumen ganti rugi',
        'barang rusak' => 'perlindungan konsumen ganti rugi barang cacat bpsk',
        'barang cacat' => 'perlindungan konsumen ganti rugi barang cacat bpsk',
    ];

    public function __construct(
        private readonly EmbeddingService $embeddingService
    ) {}

    /**
     * Ringkas dan ubah kronologi warga menjadi kueri pencarian terstruktur.
     *
     * @return array{rewritten_query: string, original_tokens: list<string>, expanded_tokens: list<string>, topic_hint: ?string}
     */
    public function summarizeToSearchQuery(string $chronology): array
    {
        $lower = mb_strtolower(trim($chronology), 'UTF-8');
        $expansions = [];

        foreach (self::COLLOQUIAL_EXPANSIONS as $phrase => $mappedTerms) {
            if (str_contains($lower, $phrase)) {
                $expansions[] = $mappedTerms;
            }
        }

        $originalTokens = array_values(array_unique($this->embeddingService->tokenize($chronology)));
        $expansionText = implode(' ', $expansions);
        $expandedTokens = array_values(array_unique(array_merge(
            $originalTokens,
            $this->embeddingService->tokenize($expansionText)
        )));

        $coreTerms = array_slice($originalTokens, 0, 18);
        $extraTerms = array_diff($expandedTokens, $coreTerms);
        $queryParts = array_merge($coreTerms, array_slice($extraTerms, 0, 12));

        $rewrittenQuery = trim(implode(' ', $queryParts));
        if ($rewrittenQuery === '') {
            $rewrittenQuery = mb_substr(trim(preg_replace('/\s+/u', ' ', $chronology) ?? ''), 0, 200);
        }

        return [
            'rewritten_query' => $rewrittenQuery,
            'original_tokens' => $originalTokens,
            'expanded_tokens' => $expandedTokens,
            'topic_hint' => $this->detectTopicHint($lower, $expandedTokens),
        ];
    }

    /**
     * Pola kata kunci yang menunjukkan warga menanyakan pasal atau ancaman sanksi.
     *
     * @var list<string>
     */
    private const SANCTION_QUERY_KEYWORDS = [
        'sanksi', 'sanksinya', 'hukuman', 'hukumannya', 'dipidana', 'pidana',
        'denda', 'penjara', 'kurungan', 'ancaman', 'pasal berapa', 'pasal apa',
        'terancam', 'dihukum', 'jerat', 'dijerat', 'kena pasal',
    ];

    /**
     * Token meta-pertanyaan sanksi/pidana yang tidak boleh menaikkan skor kecocokan substantif lintas topik (BUG-03).
     *
     * @var list<string>
     */
    private const META_SANCTION_TOKENS = [
        'sanksi', 'hukuman', 'hukum', 'pidana', 'dipidana', 'denda', 'penjara',
        'kurungan', 'ancaman', 'terancam', 'dihukum', 'jerat', 'dijerat',
    ];

    /**
     * Token berfrekuensi tinggi lintas domain yang tidak boleh meloloskan dokumen sendirian tanpa kata kunci topik inti (BUG-06).
     *
     * @var list<string>
     */
    private const LOW_SIGNAL_TOKENS = [
        'uang', 'biaya', 'bayar', 'membayar', 'dibayar', 'pembayaran',
        'rumah', 'kantor', 'desa', 'kelurahan', 'kecamatan', 'dinas', 'instansi',
        'rt', 'rw', 'tetangga', 'warga', 'masyarakat', 'penduduk',
        'oknum', 'petugas', 'pejabat', 'pegawai', 'pelaku', 'korban',
        'anak', 'suami', 'istri', 'teman', 'kakak', 'adik', 'pacar',
        'izin', 'surat', 'dokumen', 'kartu', 'data', 'foto', 'pesan',
        'sengketa', 'masalah', 'kasus', 'perkara', 'perjanjian', 'kontrak',
        'batas', 'waktu', 'masa', 'kerja', 'usaha', 'barang', 'bantuan',
        'tolak', 'menolak', 'ditolak', 'lapor', 'melapor', 'melaporkan', 'laporan', 'pengaduan',
        'hilang', 'rusak', 'palsu', 'sepihak', 'online', 'whatsapp', 'grup',
        'hak', 'ajukan', 'mengajukan', 'diajukan', 'gugat', 'menggugat', 'gugatan', 'pengadilan', 'agama', 'telepon',
    ];

    /**
     * Lakukan pencarian hibrida (semantik cosine similarity + kata kunci IDF) terhadap indeks JDIH dan SOP.
     * Menerapkan aturan Bagian 7 panduan JDIH BHIMA:
     * - Dokumen berstatus `dicabut` dikecualikan dari rujukan utama (arsip saja).
     * - Pertanyaan sanksi/pasal memprioritaskan `is_ketentuan_pidana = true`.
     * - Pasal norma yang ditemukan otomatis menarik pasal sanksinya melalui `rujuk_pasal`.
     *
     * @return array{
     *     rewritten_query: string,
     *     topic_hint: ?string,
     *     sanction_query: bool,
     *     revoked_notices: list<string>,
     *     top_k: int,
     *     threshold: float,
     *     top_score: float,
     *     has_context: bool,
     *     chunks: list<array<string, mixed>>
     * }
     */
    public function retrieve(string $chronology, ?int $topK = null, ?float $minSimilarity = null): array
    {
        $k = max(1, min(15, $topK ?? (int) config('rag.retrieval.top_k', 5)));
        $threshold = $minSimilarity ?? (float) config('rag.retrieval.min_similarity', 0.26);
        $semanticWeight = (float) config('rag.retrieval.semantic_weight', 0.60);
        $keywordWeight = (float) config('rag.retrieval.keyword_weight', 0.40);

        $lowerChronology = mb_strtolower(trim($chronology), 'UTF-8');
        $sanctionQuery = $this->isSanctionQuery($lowerChronology);
        $queryData = $this->summarizeToSearchQuery($chronology);
        $domainSignal = $this->embeddingService->domainSignalScore($queryData['rewritten_query']);

        // Jika sama sekali tidak ada token bermakna
        if (empty($queryData['expanded_tokens'])) {
            return $this->buildEmptyRetrievalResult($queryData['rewritten_query'], [
                'sanction_query' => $sanctionQuery,
                'top_k' => $k,
                'threshold' => $threshold,
            ]);
        }

        $queryVector = $this->embeddingService->embed($queryData['rewritten_query']);
        $rows = $this->partitionKnowledgeRows(DB::table('knowledge_chunks')->get());

        $revokedNotices = $this->detectMentionedRevokedRegulations($lowerChronology, $rows['revoked_docs']);
        $index = $this->buildDocumentFrequencyIndex($rows['active_rows']);
        $context = [
            'query_vector' => $queryVector,
            'query_data' => $queryData,
            'lower_chronology' => $lowerChronology,
            'sanction_query' => $sanctionQuery,
            'domain_signal' => $domainSignal,
            'semantic_weight' => $semanticWeight,
            'keyword_weight' => $keywordWeight,
            'doc_freq' => $index['doc_freq'],
            'row_word_sets' => $index['row_word_sets'],
            'total_chunks' => $index['total_chunks'],
            'threshold' => $threshold,
        ];

        $scoredChunks = $this->sortScoredChunks(
            $this->scoreActiveChunks($rows['active_rows'], $context),
            $sanctionQuery
        );
        $relativeFloor = $this->computeRelativeFloor($scoredChunks, $threshold);
        $selected = $this->selectDiverseChunks($scoredChunks, $k, $relativeFloor);

        // Aturan 7.2: setiap pasal norma otomatis menarik pasal sanksinya via rujuk_pasal (dan sebaliknya)
        $selected = $this->attachLinkedSanctionAndNormChunks($selected, $rows['active_rows'], [
            'k' => $k,
            'sanction_query' => $sanctionQuery,
            'lower_chronology' => $lowerChronology,
        ]);
        $selected = $this->ensureSopChunk($selected, $scoredChunks, [
            'query_data' => $queryData,
            'relative_floor' => $relativeFloor,
            'sanction_query' => $sanctionQuery,
        ]);
        $selected = $this->stripInternalChunkKeys($selected);
        $topScore = ! empty($selected) ? (float) $selected[0]['score'] : 0.0;

        if (! empty($selected) && $queryData['topic_hint'] !== null) {
            $this->recordPublicSearchTerm($queryData['topic_hint']);
        }

        return [
            'rewritten_query' => $queryData['rewritten_query'],
            'topic_hint' => $queryData['topic_hint'],
            'sanction_query' => $sanctionQuery,
            'revoked_notices' => $revokedNotices,
            'top_k' => $k,
            'threshold' => $threshold,
            'top_score' => $topScore,
            'has_context' => ! empty($selected),
            'chunks' => array_values($selected),
        ];
    }

    /**
     * @param  array{sanction_query: bool, top_k: int, threshold: float}  $options
     */
    private function buildEmptyRetrievalResult(string $rewrittenQuery, array $options): array
    {
        return [
            'rewritten_query' => $rewrittenQuery,
            'topic_hint' => null,
            'sanction_query' => $options['sanction_query'],
            'revoked_notices' => [],
            'top_k' => $options['top_k'],
            'threshold' => $options['threshold'],
            'top_score' => 0.0,
            'has_context' => false,
            'chunks' => [],
        ];
    }

    /**
     * @return array{active_rows: list<object>, revoked_docs: array<string, array{document_key: string, document_name: string, document_number: string, dicabut_oleh: string}>}
     */
    private function partitionKnowledgeRows(iterable $allRows): array
    {
        $activeRows = [];
        $revokedDocs = [];
        foreach ($allRows as $row) {
            $statusBerlaku = strtolower(trim((string) ($row->status_berlaku ?? 'berlaku')));
            if ($statusBerlaku === 'dicabut') {
                $dKey = (string) $row->document_key;
                if (! isset($revokedDocs[$dKey])) {
                    $revokedDocs[$dKey] = [
                        'document_key' => $dKey,
                        'document_name' => (string) $row->document_name,
                        'document_number' => (string) $row->document_number,
                        'dicabut_oleh' => trim((string) ($row->dicabut_oleh ?? '')),
                    ];
                }

                continue;
            }
            $activeRows[] = $row;
        }

        return ['active_rows' => $activeRows, 'revoked_docs' => $revokedDocs];
    }

    /**
     * @param  list<object>  $activeRows
     * @return array{doc_freq: array<string, int>, row_word_sets: array<int, array<string, int>>, total_chunks: int}
     */
    private function buildDocumentFrequencyIndex(array $activeRows): array
    {
        $totalChunks = max(1, count($activeRows));
        $docFreq = [];
        $rowWordSets = [];

        foreach ($activeRows as $idx => $row) {
            $chunkTokens = array_filter(explode(' ', (string) $row->keywords), fn (string $t) => $t !== '');
            $contentLower = mb_strtolower(
                $row->document_name.' '.($row->topic ?? '').' '.$row->article_label.' '.$row->content,
                'UTF-8'
            );
            $rawWords = preg_split('/[^a-z0-9]+/u', $contentLower, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $combinedSet = array_flip(array_merge($chunkTokens, $rawWords));
            $rowWordSets[$idx] = $combinedSet;

            foreach (array_keys($combinedSet) as $tok) {
                $docFreq[$tok] = ($docFreq[$tok] ?? 0) + 1;
            }
        }

        return ['doc_freq' => $docFreq, 'row_word_sets' => $rowWordSets, 'total_chunks' => $totalChunks];
    }

    /**
     * @param  list<object>  $activeRows
     * @param  array<string, mixed>  $context
     * @return list<array<string, mixed>>
     */
    private function scoreActiveChunks(array $activeRows, array $context): array
    {
        $scoredChunks = [];
        foreach ($activeRows as $idx => $row) {
            $candidate = $this->scoreRetrievalRow($row, $idx, $context);
            if ($candidate !== null) {
                $scoredChunks[] = $candidate;
            }
        }

        return $scoredChunks;
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>|null
     */
    private function scoreRetrievalRow(object $row, int $idx, array $context): ?array
    {
        if (! $this->isChunkCompatibleWithChronology($row, $context['lower_chronology'], $context['sanction_query'])) {
            return null;
        }

        $chunkVector = json_decode((string) $row->embedding, true) ?: [];
        $semanticScore = $this->embeddingService->cosineSimilarity($context['query_vector'], $chunkVector);
        $keywordScore = $this->computeKeywordScore($idx, $context);

        $hybridScore = $this->computeHybridScore($semanticScore, $keywordScore, $context);
        $hybridScore = $this->applyRetrievalBonuses($row, [
            'keyword_score' => $keywordScore,
            'hybrid_score' => $hybridScore,
        ], $context);
        $hybridScore = min(1.0, round($hybridScore, 4));

        if ($hybridScore < $context['threshold']) {
            return null;
        }

        return $this->buildChunkArray($row, [
            'score' => $hybridScore,
            'semantic_score' => round($semanticScore, 4),
            'keyword_score' => round($keywordScore, 4),
            'is_primary' => $this->isPrimaryReference((string) $row->document_key),
        ]);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function computeHybridScore(float $semanticScore, float $keywordScore, array $context): float
    {
        return match (true) {
            $keywordScore <= 0.0 => min(0.20, $semanticScore * 0.20),
            $keywordScore < 0.05 && $context['domain_signal'] < 0.25 => $semanticScore * 0.20,
            $keywordScore < 0.05 => $semanticScore * 0.35,
            default => ($context['semantic_weight'] * $semanticScore) + ($context['keyword_weight'] * $keywordScore),
        };
    }

    /**
     * @param  array{keyword_score: float, hybrid_score: float}  $scores
     * @param  array<string, mixed>  $context
     */
    private function applyRetrievalBonuses(object $row, array $scores, array $context): float
    {
        $keywordScore = $scores['keyword_score'];
        $hybridScore = $scores['hybrid_score'];
        $topicHint = $context['query_data']['topic_hint'];
        $isCorruptionOrPungliQuery = $this->containsAny(
            $context['lower_chronology'],
            ['korupsi', 'pungli', 'pungutan liar', 'suap', 'gratifikasi']
        );
        $topicMatchesHint = $topicHint === null
            || strcasecmp((string) $row->topic, $topicHint) === 0
            || ($isCorruptionOrPungliQuery && strcasecmp((string) $row->topic, 'Dugaan Pungutan Liar') === 0);

        // Boost jika topik dokumen selaras dengan topik kronologi
        if ($topicMatchesHint && $topicHint !== null && $keywordScore >= 0.14) {
            $hybridScore += 0.08;
        }
        // Aturan 7.1: prioritaskan ketentuan pidana bila kata kunci substantif juga cocok (BUG-03)
        if ((bool) ($row->is_ketentuan_pidana ?? false)
            && $context['sanction_query']
            && $keywordScore >= 0.18
            && $hybridScore >= 0.25
            && $topicMatchesHint
        ) {
            $hybridScore += 0.12;
        }
        // Boost regulasi utama hanya bila sudah benar-benar relevan
        if ($keywordScore >= 0.20 && $hybridScore >= 0.24 && $this->isPrimaryReference((string) $row->document_key)) {
            $hybridScore += 0.14;
        }

        return $hybridScore;
    }

    /**
     * @param  list<array<string, mixed>>  $scoredChunks
     * @return list<array<string, mixed>>
     */
    private function sortScoredChunks(array $scoredChunks, bool $sanctionQuery): array
    {
        return $this->sortChunksByScore($scoredChunks, $sanctionQuery);
    }

    /**
     * @param  list<array<string, mixed>>  $scoredChunks
     */
    private function computeRelativeFloor(array $scoredChunks, float $threshold): float
    {
        $topRawScore = ! empty($scoredChunks) ? (float) $scoredChunks[0]['score'] : 0.0;

        return $topRawScore >= 0.60
            ? max($threshold, round($topRawScore * 0.58, 4))
            : $threshold;
    }

    /**
     * @param  list<array<string, mixed>>  $scoredChunks
     * @return list<array<string, mixed>>
     */
    private function selectDiverseChunks(array $scoredChunks, int $k, float $relativeFloor): array
    {
        $selected = [];
        $perDocCount = [];
        $seenArticleKeys = [];
        $seenContentHashes = [];

        foreach ($scoredChunks as $candidate) {
            if ($candidate['score'] < $relativeFloor) {
                break;
            }
            $articleDedup = $candidate['document_key'].'|'.mb_strtolower($candidate['article_label'], 'UTF-8');
            $contentDedup = sha1(mb_strtolower(preg_replace('/\s+/u', ' ', trim($candidate['content'])) ?? '', 'UTF-8'));
            if (isset($seenArticleKeys[$articleDedup]) || isset($seenContentHashes[$contentDedup])) {
                continue;
            }
            $dKey = $candidate['document_key'];
            $perDocCount[$dKey] = ($perDocCount[$dKey] ?? 0) + 1;
            if ($perDocCount[$dKey] > 2) {
                continue;
            }
            $seenArticleKeys[$articleDedup] = true;
            $seenContentHashes[$contentDedup] = true;
            $selected[] = $candidate;
            if (count($selected) >= $k) {
                break;
            }
        }

        return $selected;
    }

    /**
     * @param  list<array<string, mixed>>  $selected
     * @param  list<array<string, mixed>>  $scoredChunks
     * @param  array<string, mixed>  $context
     * @return list<array<string, mixed>>
     */
    private function ensureSopChunk(array $selected, array $scoredChunks, array $context): array
    {
        if ($this->containsSopChunk($selected) || count($selected) < 2) {
            return $selected;
        }

        $bestSop = $this->findBestSopChunk($scoredChunks, $selected, $context);
        if ($bestSop === null) {
            return $selected;
        }

        $replaceIdx = $this->resolveSopReplaceIndex($selected, $context['sanction_query']);
        // Jangan menimpa pasal sanksi tertaut jika slot sudah penuh
        if (empty($selected[$replaceIdx]['_linked_via_rujuk_pasal'])) {
            $selected[$replaceIdx] = $bestSop;
            usort(
                $selected,
                fn (array $a, array $b) => ($b['score'] <=> $a['score']) ?: ($b['_is_primary'] <=> $a['_is_primary'])
            );
        }

        return $selected;
    }

    /**
     * @param  list<array<string, mixed>>  $selected
     */
    private function containsSopChunk(array $selected): bool
    {
        foreach ($selected as $item) {
            if (($item['category'] ?? null) === 'SOP') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array<string, mixed>>  $scoredChunks
     * @param  list<array<string, mixed>>  $selected
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>|null
     */
    private function findBestSopChunk(array $scoredChunks, array $selected, array $context): ?array
    {
        $primaryTopic = $selected[0]['topic'] ?? null;
        $sopMinScore = max($context['relative_floor'], 0.35);
        $topicHint = $context['query_data']['topic_hint'] ?? null;

        return collect($scoredChunks)->first(
            fn (array $c) => $c['category'] === 'SOP'
                && $c['score'] >= $sopMinScore
                && $c['keyword_score'] >= 0.15
                && (
                    $primaryTopic === null
                    || strcasecmp($c['topic'], $primaryTopic) === 0
                    || ($topicHint !== null && strcasecmp($c['topic'], $topicHint) === 0)
                )
        );
    }

    /**
     * @param  list<array<string, mixed>>  $selected
     */
    private function resolveSopReplaceIndex(array $selected, bool $sanctionQuery): int
    {
        for ($i = count($selected) - 1; $i >= 1; $i--) {
            if (empty($selected[$i]['_linked_via_rujuk_pasal'])
                && ! ($sanctionQuery && $selected[$i]['is_ketentuan_pidana'])
            ) {
                return $i;
            }
        }

        return count($selected) - 1;
    }

    /**
     * @param  list<array<string, mixed>>  $selected
     * @return list<array<string, mixed>>
     */
    private function stripInternalChunkKeys(array $selected): array
    {
        return array_map(static function (array $item): array {
            unset($item['_is_primary'], $item['_linked_via_rujuk_pasal']);

            return $item;
        }, $selected);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function computeKeywordScore(int $idx, array $context): float
    {
        $originalTokens = $context['query_data']['original_tokens'];
        $expandedTokens = $context['query_data']['expanded_tokens'];
        if (empty($expandedTokens)) {
            return 0.0;
        }

        $keywordContext = [
            'chunk_word_set' => $context['row_word_sets'][$idx],
            'doc_freq' => $context['doc_freq'],
            'total_chunks' => $context['total_chunks'],
            'meta_set' => array_flip(self::META_SANCTION_TOKENS),
            'low_signal_set' => array_flip(self::LOW_SIGNAL_TOKENS),
        ];
        $original = $this->scoreKeywordTokens($originalTokens, ['general' => 1.65, 'low' => 0.45, 'meta' => 0.15], $keywordContext);
        $expansion = $this->scoreKeywordTokens(
            array_diff($expandedTokens, $originalTokens),
            ['general' => 1.15, 'low' => 0.30, 'meta' => 0.10],
            $keywordContext
        );

        return $this->finalizeKeywordScore([
            'matched' => $original['matched'] + $expansion['matched'],
            'max' => $original['max'] + $expansion['max'],
            'exact' => $original['exact'] + $expansion['exact'],
            'high' => $original['high'] + $expansion['high'],
            'low' => $original['low'] + $expansion['low'],
        ]);
    }

    /**
     * @param  list<string>  $tokens
     * @param  array{general: float, low: float, meta: float}  $weights
     * @param  array<string, mixed>  $context
     * @return array{matched: float, max: float, exact: int, high: int, low: int}
     */
    private function scoreKeywordTokens(array $tokens, array $weights, array $context): array
    {
        $stats = ['matched' => 0.0, 'max' => 0.0, 'exact' => 0, 'high' => 0, 'low' => 0];

        foreach ($tokens as $token) {
            $df = $context['doc_freq'][$token] ?? 0;
            $idfFactor = max(0.35, min(2.0, log(($context['total_chunks'] + 1) / ($df + 1)) / 2.5));

            if (isset($context['meta_set'][$token])) {
                $weight = $weights['meta'] * $idfFactor;
            } elseif (isset($context['low_signal_set'][$token])) {
                $weight = $weights['low'] * $idfFactor;
            } else {
                $weight = $weights['general'] * $idfFactor;
            }

            $stats['max'] += $weight;
            if (! isset($context['chunk_word_set'][$token])) {
                continue;
            }
            $stats['matched'] += $weight;
            $stats['exact']++;
            if (isset($context['meta_set'][$token])) {
                continue;
            }
            if (isset($context['low_signal_set'][$token])) {
                $stats['low']++;
            } else {
                $stats['high']++;
            }
        }

        return $stats;
    }

    /**
     * @param  array{matched: float, max: float, exact: int, high: int, low: int}  $stats
     */
    private function finalizeKeywordScore(array $stats): float
    {
        if ($stats['exact'] === 0 || $stats['max'] <= 0.0 || ($stats['high'] === 0 && $stats['low'] < 3)) {
            return 0.0;
        }

        // Normalisasi agar kronologi panjang tidak menurunkan skor secara tidak proporsional
        $ratio = min(1.0, $stats['matched'] / min($stats['max'], 10.0));
        $bonus = match (true) {
            $stats['high'] >= 3 && $stats['exact'] >= 4 => 0.15,
            $stats['high'] >= 2 && $stats['exact'] >= 2 => 0.07,
            default => 0.0,
        };

        return round(min(1.0, $ratio + $bonus), 4);
    }

    /**
     * Filter kompatibilitas domain & sub-topik agar pasal spesifik tidak bocor ke konteks kasus yang salah (BUG-03, BUG-05, BUG-06, BUG-08).
     */
    private function isChunkCompatibleWithChronology(object $row, string $lowerChronology, bool $sanctionQuery): bool
    {
        $docKey = strtoupper(trim((string) $row->document_key));
        $articleLabel = mb_strtolower(trim((string) $row->article_label), 'UTF-8');
        $sharedContext = [
            'doc_key' => $docKey,
            'article_label' => $articleLabel,
            'lower_chronology' => $lowerChronology,
            'sanction_query' => $sanctionQuery,
        ];

        return $this->isKdrtChunkCompatible($docKey, $lowerChronology)
            && $this->isPpaChunkCompatible($docKey, $lowerChronology)
            && $this->isHealthChunkCompatible($docKey, $articleLabel, $lowerChronology)
            && $this->isTrafficChunkCompatible($docKey, $articleLabel, $lowerChronology)
            && $this->isEmploymentChunkCompatible($sharedContext)
            && $this->isLandChunkCompatible($docKey, $articleLabel, $lowerChronology)
            && $this->isConsumerChunkCompatible($sharedContext)
            && $this->isTipikorChunkCompatible($docKey, $articleLabel, $lowerChronology)
            && $this->isBansosChunkCompatible($docKey, $lowerChronology);
    }

    // BUG-05: UU KDRT (JDIH-019) hanya berlaku untuk kekerasan/penelantaran dalam lingkup rumah tangga
    private function isKdrtChunkCompatible(string $docKey, string $lowerChronology): bool
    {
        if ($docKey !== 'JDIH-019') {
            return true;
        }

        $hasViolenceOrNeglect = $this->containsAny($lowerChronology, [
            'kdrt', 'kekerasan', 'seksual', 'pelecehan', 'pencabulan', 'cabul',
            'dipukul', 'memukul', 'mukulin', 'kasar', 'aniaya', 'penganiayaan',
            'penelantaran', 'menelantarkan', 'melarang', 'uptd', 'visum', 'rumah aman',
        ]);
        if (! $hasViolenceOrNeglect) {
            return false;
        }

        $hasHouseholdContext = $this->containsAny($lowerChronology, [
            'kdrt', 'rumah tangga', 'suami', 'istri', 'isteri', 'asisten rumah tangga', 'art', 'majikan',
        ]);
        $hasNonHouseholdContext = $this->containsAny($lowerChronology, [
            'atasan', 'kantor', 'tempat saya bekerja', 'teman sekelas', 'sekolah',
            'smp', 'sma', 'pacar', 'parkir', 'tetangga',
        ]);

        return ! ($hasNonHouseholdContext && ! $hasHouseholdContext);
    }

    // BUG-05: SOP-010 (UPTD PPA) hanya untuk sinyal kekerasan/pelecehan; SOP-014 khusus ambulans/evakuasi
    private function isPpaChunkCompatible(string $docKey, string $lowerChronology): bool
    {
        if ($docKey === 'SOP-014') {
            return $this->containsAny($lowerChronology, ['ambulans', 'evakuasi', 'rujukan terpadu', 'jemput pasien']);
        }
        if ($docKey !== 'SOP-010') {
            return true;
        }

        return $this->containsAny($lowerChronology, [
            'kdrt', 'kekerasan', 'seksual', 'pelecehan', 'pencabulan', 'cabul',
            'dipukul', 'memukul', 'mukulin', 'kasar', 'aniaya', 'bully', 'dibully',
            'perundungan', 'uptd', 'ppa', 'visum', 'rumah aman', 'asisten rumah tangga', 'melarang keluar',
        ]) && ! $this->containsAny($lowerChronology, ['parkir', 'dikeroyok tetangga']);
    }

    // BUG-08: Sub-topik Pelayanan Kesehatan (JDIH-006, JDIH-007, SOP-004)
    private function isHealthChunkCompatible(string $docKey, string $articleLabel, string $lowerChronology): bool
    {
        return $this->isHealthMalpracticeCompatible($docKey, $articleLabel, $lowerChronology)
            && $this->isHealthBpjsCompatible($docKey, $articleLabel, $lowerChronology);
    }

    private function isHealthMalpracticeCompatible(string $docKey, string $articleLabel, string $lowerChronology): bool
    {
        $isMalpracticeQuery = $this->containsAny($lowerChronology, [
            'salah memberikan obat', 'salah kasih obat', 'salah obat', 'malapraktik', 'alergi', 'kelalaian', 'kealpaan',
        ]);
        $isEmergencyQuery = $this->containsAny($lowerChronology, [
            'igd', 'ugd', 'gawat', 'darurat', 'uang muka', 'deposit', 'bayar dp', 'minta dp', 'serangan jantung', 'pertolongan pertama',
        ]);

        if ($docKey === 'JDIH-006') {
            $isIgdArticle = str_starts_with($articleLabel, 'pasal 174') || str_starts_with($articleLabel, 'pasal 438');
            $isMalpracticeArticle = str_starts_with($articleLabel, 'pasal 193')
                || str_starts_with($articleLabel, 'pasal 305')
                || str_starts_with($articleLabel, 'pasal 440');

            return ! (($isMalpracticeQuery && ! $isEmergencyQuery && $isIgdArticle)
                || ($isMalpracticeArticle && ! $isMalpracticeQuery));
        }

        return ! ($isMalpracticeQuery && ! $isEmergencyQuery && in_array($docKey, ['JDIH-007', 'SOP-004'], true));
    }

    private function isHealthBpjsCompatible(string $docKey, string $articleLabel, string $lowerChronology): bool
    {
        $isMalpracticeQuery = $this->containsAny($lowerChronology, [
            'salah memberikan obat', 'salah kasih obat', 'salah obat', 'malapraktik', 'alergi', 'kelalaian', 'kealpaan',
        ]);
        $isEmergencyQuery = $this->containsAny($lowerChronology, [
            'igd', 'ugd', 'gawat', 'darurat', 'uang muka', 'deposit', 'bayar dp', 'minta dp', 'serangan jantung', 'pertolongan pertama',
        ]);
        if ($isMalpracticeQuery && ! $isEmergencyQuery && in_array($docKey, ['JDIH-007', 'SOP-004'], true)) {
            return false;
        }

        $isBpjsArrearsQuery = $this->containsAny($lowerChronology, ['menunggak', 'tunggakan', 'mandiri', 'pbpu', 'rehab']);
        if ($docKey === 'JDIH-007' && (
            (str_starts_with($articleLabel, 'pasal 42') && ! $isBpjsArrearsQuery)
            || ($isBpjsArrearsQuery
                && str_starts_with($articleLabel, 'pasal 8')
                && ! $this->containsAny($lowerChronology, ['pbi', 'fakir', 'miskin', 'tidak mampu']))
        )) {
            return false;
        }

        return ! ($docKey === 'SOP-004'
            && $isBpjsArrearsQuery
            && ! $isEmergencyQuery
            && ! $this->containsAny($lowerChronology, ['pbi', 'tidak mampu', 'sktm']));
    }

    // BUG-08: Sub-topik Lalu Lintas & Jalan Rusak (JDIH-008 & SOP-005)
    private function isTrafficChunkCompatible(string $docKey, string $articleLabel, string $lowerChronology): bool
    {
        $isHitAndRunQuery = $this->containsAny($lowerChronology, ['tabrak lari', 'ditabrak', 'menabrak', 'kabur']);
        $isDamagedRoadQuery = $this->containsAny($lowerChronology, ['jalan rusak', 'berlubang', 'bolong', 'penyelenggara jalan', 'rambu', 'dinas', 'drainase', 'banjir']);

        if ($docKey === 'JDIH-008') {
            $isHitAndRunArticle = str_starts_with($articleLabel, 'pasal 231') || str_starts_with($articleLabel, 'pasal 312');

            return ! (($isHitAndRunArticle && ! $isHitAndRunQuery)
                || ($isHitAndRunQuery && ! $isDamagedRoadQuery && ! $isHitAndRunArticle));
        }

        return ! ($docKey === 'SOP-005' && $isHitAndRunQuery && ! $isDamagedRoadQuery);
    }

    // BUG-08: Sub-topik Ketenagakerjaan (JDIH-012, JDIH-013, JDIH-014)
    /**
     * @param  array{doc_key: string, article_label: string, lower_chronology: string, sanction_query: bool}  $context
     */
    private function isEmploymentChunkCompatible(array $context): bool
    {
        return $this->isManpowerContractCompatible($context['doc_key'], $context['article_label'], $context['lower_chronology'])
            && $this->isManpowerThrCompatible($context)
            && $this->isManpowerHarassmentCompatible($context['doc_key'], $context['article_label'], $context['lower_chronology']);
    }

    private function isManpowerContractCompatible(string $docKey, string $articleLabel, string $lowerChronology): bool
    {
        if ($docKey !== 'JDIH-012') {
            return true;
        }

        $isPhkArticle = str_starts_with($articleLabel, 'pasal 37')
            || str_starts_with($articleLabel, 'pasal 39')
            || str_starts_with($articleLabel, 'pasal 40');

        return ! ((str_starts_with($articleLabel, 'pasal 15') && ! $this->containsAny($lowerChronology, ['pkwt', 'kontrak', 'kompensasi']))
            || (str_starts_with($articleLabel, 'pasal 31') && ! $this->containsAny($lowerChronology, ['lembur', 'waktu kerja']))
            || ($isPhkArticle && ! $this->containsAny($lowerChronology, ['phk', 'dipecat', 'pemutusan', 'pesangon', 'bipartit'])));
    }

    /**
     * @param  array{doc_key: string, article_label: string, lower_chronology: string, sanction_query: bool}  $context
     */
    private function isManpowerThrCompatible(array $context): bool
    {
        $docKey = $context['doc_key'];
        if ($docKey !== 'JDIH-013') {
            return true;
        }

        $articleLabel = $context['article_label'];
        $lowerChronology = $context['lower_chronology'];
        $sanctionQuery = $context['sanction_query'];
        $isThrArticle = str_starts_with($articleLabel, 'pasal 9') || str_starts_with($articleLabel, 'pasal 78');

        return ! (($isThrArticle && ! $this->containsAny($lowerChronology, ['thr', 'tunjangan hari raya', 'lebaran']))
            || (str_starts_with($articleLabel, 'pasal 65') && ! $this->containsAny($lowerChronology, ['potong', 'pemotongan', 'dipotong']))
            || (str_starts_with($articleLabel, 'pasal 79') && (! $sanctionQuery || ! $this->containsAny($lowerChronology, ['umr', 'umk', 'ump', 'minimum', 'lebih rendah']))));
    }

    private function isManpowerHarassmentCompatible(string $docKey, string $articleLabel, string $lowerChronology): bool
    {
        return $docKey !== 'JDIH-014'
            || ! str_starts_with($articleLabel, 'pasal 28')
            || ($this->containsAny($lowerChronology, ['pelecehan', 'seksual', 'kesusilaan'])
                && $this->containsAny($lowerChronology, ['atasan', 'kantor', 'bekerja', 'tempat kerja', 'perusahaan', 'karyawan', 'pekerja']));
    }

    // BUG-08: Sub-topik Pertanahan & Waris (JDIH-015, SOP-008, SOP-018)
    private function isLandChunkCompatible(string $docKey, string $articleLabel, string $lowerChronology): bool
    {
        return $this->isWarisSopCompatible($docKey, $lowerChronology)
            && $this->isLandPurchaseCompatible($docKey, $articleLabel, $lowerChronology);
    }

    private function isWarisSopCompatible(string $docKey, string $lowerChronology): bool
    {
        if ($docKey !== 'SOP-018') {
            return true;
        }

        return $this->containsAny($lowerChronology, ['waris', 'warisan', 'pewaris', 'peninggalan', 'wasiat', 'hibah']);
    }

    private function isLandPurchaseCompatible(string $docKey, string $articleLabel, string $lowerChronology): bool
    {
        $isDeveloperPurchaseQuery = $this->containsAny($lowerChronology, ['developer', 'pengembang', 'kavling', 'jual beli', 'ajb', 'ppat']);
        if ($docKey === 'JDIH-015') {
            $isPurchaseArticle = str_starts_with($articleLabel, 'pasal 37') || str_starts_with($articleLabel, 'pasal 40');

            return ! ((str_starts_with($articleLabel, 'pasal 57') && ! $this->containsAny($lowerChronology, ['hilang', 'ilang', 'rusak', 'kehilangan', 'pengganti']))
                || ($isPurchaseArticle && ! $isDeveloperPurchaseQuery)
                || ($isDeveloperPurchaseQuery
                    && str_starts_with($articleLabel, 'pasal 18')
                    && ! $this->containsAny($lowerChronology, ['batas', 'patok', 'serobot', 'tetangga'])));
        }

        return ! ($docKey === 'SOP-008'
            && $isDeveloperPurchaseQuery
            && ! $this->containsAny($lowerChronology, ['batas', 'patok', 'serobot', 'tetangga', 'desa', 'kelurahan']));
    }

    // BUG-06 & BUG-08: Perlindungan Konsumen, Data Pribadi, Pinjol, dan POJK
    /**
     * @param  array{doc_key: string, article_label: string, lower_chronology: string, sanction_query: bool}  $context
     */
    private function isConsumerChunkCompatible(array $context): bool
    {
        return $this->isPersonalDataChunkCompatible($context['doc_key'], $context['lower_chronology'])
            && $this->isMarketplaceChunkCompatible($context)
            && $this->isFintechChunkCompatible($context['doc_key'], $context['lower_chronology']);
    }

    private function isPersonalDataChunkCompatible(string $docKey, string $lowerChronology): bool
    {
        return $docKey !== 'JDIH-017'
            || $this->containsAny($lowerChronology, [
                'data pribadi', 'data', 'pdp', 'sebar', 'menyebarkan', 'mengungkapkan',
                'foto pribadi', 'foto ktp', 'kontak', 'pinjol', 'privasi', 'bocor',
            ]);
    }

    /**
     * @param  array{doc_key: string, article_label: string, lower_chronology: string, sanction_query: bool}  $context
     */
    private function isMarketplaceChunkCompatible(array $context): bool
    {
        $docKey = $context['doc_key'];
        if ($docKey !== 'JDIH-021') {
            return true;
        }

        $articleLabel = $context['article_label'];
        $lowerChronology = $context['lower_chronology'];
        $sanctionQuery = $context['sanction_query'];
        $isOrderFraudArticle = str_starts_with($articleLabel, 'pasal 16') || str_starts_with($articleLabel, 'pasal 62 ayat (2)');
        $isOrderFraudQuery = $this->containsAny($lowerChronology, ['pesanan', 'marketplace', 'belanja', 'dikirim', 'ditransfer', 'developer', 'kavling']);

        return ! (($isOrderFraudArticle && ! $isOrderFraudQuery)
            || (str_starts_with($articleLabel, 'pasal 62 ayat (1)')
                && (! $sanctionQuery || ! $this->containsAny($lowerChronology, ['cacat', 'rusak', 'ganti rugi', 'toko', 'konsumen', 'barang']))));
    }

    private function isFintechChunkCompatible(string $docKey, string $lowerChronology): bool
    {
        return ! in_array($docKey, ['SOP-009', 'JDIH-018'], true)
            || $this->containsAny($lowerChronology, [
                'pinjol', 'pinjaman online', 'fintech', 'ojk', 'collector', 'penagih',
                'penagihan', 'kredit', 'jasa keuangan', 'data pribadi', 'sebar data', 'sebar foto',
            ]);
    }

    // BUG-03: UU Tipikor (JDIH-005) hanya untuk konteks korupsi/suap/gratifikasi/pungli/pemotongan pejabat
    private function isTipikorChunkCompatible(string $docKey, string $articleLabel, string $lowerChronology): bool
    {
        if ($docKey !== 'JDIH-005') {
            return true;
        }

        $hasTipikorContext = $this->containsAny($lowerChronology, [
            'korupsi', 'suap', 'gratifikasi', 'pungli', 'pungutan', 'pemerasan', 'peras',
            'uang rokok', 'uang pelicin', 'potongan', 'memotong', 'potong', 'dana desa',
            'apbdes', 'apbd', 'anggaran', 'pegawai negeri', 'pns', 'pejabat', 'penyelenggara negara',
            'kepala desa', 'kades', 'petugas', 'oknum', 'kelurahan', 'kecamatan', 'disdukcapil', 'rt', 'rw',
        ]);
        if (! $hasTipikorContext) {
            return false;
        }

        return ! (str_starts_with($articleLabel, 'pasal 3')
            && ! $this->containsAny($lowerChronology, ['korupsi', 'dana desa', 'apbdes', 'apbd', 'anggaran', 'keuangan negara', 'kepala desa', 'kades']));
    }

    // BUG-06: Pemotongan Bansos/BLT tidak boleh menyeret SOP BPJS/Posbakum/SKTM kecuali ditanyakan
    private function isBansosChunkCompatible(string $docKey, string $lowerChronology): bool
    {
        $isBansosCutQuery = $this->containsAny($lowerChronology, ['blt', 'bansos', 'bantuan sosial'])
            && $this->containsAny($lowerChronology, ['potong', 'memotong', 'dipotong']);

        return ! ($isBansosCutQuery
            && in_array($docKey, ['SOP-004', 'SOP-006', 'SOP-013', 'JDIH-010', 'JDIH-011'], true)
            && ! $this->containsAny($lowerChronology, ['pengacara', 'advokat', 'posbakum', 'sktm', 'bpjs', 'rumah sakit']));
    }

    /**
     * @param  list<string>  $needles
     */
    private function containsAny(string $haystack, array $needles): bool
    {
        foreach ($needles as $needle) {
            if ($needle !== '' && str_contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $tokens
     */
    private function detectTopicHint(string $lowerText, array $tokens): ?string
    {
        $tokenSet = array_flip($tokens);
        $rawWordSet = array_flip(preg_split('/[^a-z0-9]+/u', $lowerText, -1, PREG_SPLIT_NO_EMPTY) ?: []);

        $topicRules = [
            'Dugaan Pungutan Liar' => ['pungli', 'pungutan', 'rokok', 'pelicin', 'suap', 'pemerasan', 'peras', 'calo', 'amplop', 'saber', 'korupsi'],
            'Administrasi Kependudukan' => ['ktp', 'ktpel', 'kk', 'akta', 'dukcapil', 'disdukcapil', 'nik', 'kependudukan', 'domisili'],
            'Pelayanan Kesehatan' => ['igd', 'ugd', 'rsud', 'puskesmas', 'bpjs', 'pasien', 'darurat', 'medis', 'dokter', 'rawat', 'ambulans', 'malapraktik'],
            'Infrastruktur' => ['jalan', 'berlubang', 'bolong', 'jembatan', 'drainase', 'banjir', 'pupr', 'rambu', 'aspal', 'limbah', 'pencemaran', 'tabrak'],
            'Ketenagakerjaan' => ['phk', 'dipecat', 'pesangon', 'upah', 'gaji', 'ijazah', 'buruh', 'pekerja', 'disnaker', 'pkwt', 'lembur', 'thr', 'umr', 'umk'],
            'Pertanahan' => ['tanah', 'sertifikat', 'sertipikat', 'shm', 'patok', 'serobot', 'diserobot', 'bpn', 'agraria', 'girik', 'waris', 'warisan', 'kavling', 'developer'],
            'Perlindungan Konsumen & Digital' => ['pinjol', 'collector', 'ojk', 'konsumen', 'cacat', 'garansi', 'bpsk', 'marketplace'],
            'Perlindungan Perempuan & Anak' => ['kdrt', 'kekerasan', 'seksual', 'pencabulan', 'cabul', 'pelecehan', 'uptd', 'visum', 'dibully', 'perundungan'],
            'Keterbukaan Informasi & Anggaran' => ['apbdes', 'apbd', 'anggaran', 'ppid', 'transparansi', 'bansos', 'blt'],
            'Bantuan Hukum' => ['posbakum', 'obh', 'sktm', 'advokat', 'pengacara', 'pendampingan'],
        ];

        $bestTopic = null;
        $bestHits = 0;

        foreach ($topicRules as $topic => $keywords) {
            $hits = 0;
            foreach ($keywords as $kw) {
                $stem = $this->embeddingService->stemToken($kw);
                if (isset($tokenSet[$kw]) || isset($tokenSet[$stem]) || isset($rawWordSet[$kw])) {
                    $hits++;
                }
            }
            if ($hits > $bestHits) {
                $bestHits = $hits;
                $bestTopic = $topic;
            }
        }

        return $bestHits > 0 ? $bestTopic : null;
    }

    public function isSanctionQuery(string $lowerText): bool
    {
        foreach (self::SANCTION_QUERY_KEYWORDS as $kw) {
            if (str_contains($lowerText, $kw)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Deteksi bila warga menanyakan secara eksplisit peraturan yang sudah berstatus dicabut di arsip.
     *
     * @param  array<string, array{document_key: string, document_name: string, document_number: string, dicabut_oleh: string}>  $revokedDocs
     * @return list<string>
     */
    private function detectMentionedRevokedRegulations(string $lowerChronology, array $revokedDocs): array
    {
        if (empty($revokedDocs)) {
            return [];
        }

        $notices = [];
        foreach ($revokedDocs as $doc) {
            if ($this->matchesRevokedDoc($lowerChronology, mb_strtolower($doc['document_number'], 'UTF-8'))) {
                $notices[] = $this->buildRevokedNotice($doc);
            }
        }

        return array_values(array_unique($notices));
    }

    private function matchesRevokedDoc(string $lowerChronology, string $docNumberLower): bool
    {
        return $this->matchesDocumentNumber($lowerChronology, $docNumberLower)
            || $this->matchesShortRegulationPattern($lowerChronology, $docNumberLower)
            || (str_contains($docNumberLower, '87 tahun 2016') && str_contains($lowerChronology, 'saber pungli'));
    }

    private function matchesDocumentNumber(string $lowerChronology, string $docNumberLower): bool
    {
        return $docNumberLower !== '' && str_contains($lowerChronology, $docNumberLower);
    }

    // Cocokkan pola singkat seperti "perpres 87/2016", "perpres 87 tahun 2016", "uu 31/2014", "saber pungli"
    private function matchesShortRegulationPattern(string $lowerChronology, string $docNumberLower): bool
    {
        if (! preg_match('/\b(uu|pp|perpres|permen|perda|pojk)\s*(?:no\.?\s*)?(\d+)\s*(?:tahun\s*|\/)\s*(\d{4})\b/iu', $docNumberLower, $m)) {
            return false;
        }
        $shortA = $m[1].' '.$m[2].'/'.$m[3];
        $shortB = $m[1].' '.$m[2].' tahun '.$m[3];
        $shortC = $m[1].' nomor '.$m[2].' tahun '.$m[3];

        return str_contains($lowerChronology, $shortA)
            || str_contains($lowerChronology, $shortB)
            || str_contains($lowerChronology, $shortC);
    }

    /**
     * @param  array{document_name: string, document_number: string, dicabut_oleh: string}  $doc
     */
    private function buildRevokedNotice(array $doc): string
    {
        $replacement = $doc['dicabut_oleh'] !== '' ? " oleh {$doc['dicabut_oleh']}" : '';

        return sprintf(
            'Catatan arsip: %s (%s) berstatus dicabut%s sehingga tidak lagi digunakan sebagai rujukan utama.',
            $doc['document_name'],
            $doc['document_number'],
            $replacement
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function buildChunkArray(object $row, array $metrics): array
    {
        return [
            'chunk_id' => (int) $row->id,
            'document_key' => (string) $row->document_key,
            'document_name' => (string) $row->document_name,
            'document_type' => (string) $row->document_type,
            'document_number' => (string) $row->document_number,
            'document_year' => (int) $row->document_year,
            'article_label' => (string) $row->article_label,
            'pasal_nomor' => isset($row->pasal_nomor) ? (string) $row->pasal_nomor : null,
            'ayat' => isset($row->ayat) ? (string) $row->ayat : null,
            'is_ketentuan_pidana' => (bool) ($row->is_ketentuan_pidana ?? false),
            'sanksi_jenis' => isset($row->sanksi_jenis) ? (string) $row->sanksi_jenis : null,
            'sanksi_teks' => isset($row->sanksi_teks) ? (string) $row->sanksi_teks : null,
            'rujuk_pasal' => isset($row->rujuk_pasal) ? (string) $row->rujuk_pasal : null,
            'status_berlaku' => (string) ($row->status_berlaku ?? 'berlaku'),
            'diubah_oleh' => isset($row->diubah_oleh) ? (string) $row->diubah_oleh : null,
            'dicabut_oleh' => isset($row->dicabut_oleh) ? (string) $row->dicabut_oleh : null,
            'source_url' => (string) $row->source_url,
            'source_page_url' => isset($row->source_page_url) ? (string) $row->source_page_url : null,
            'pdf_page' => isset($row->pdf_page) ? (int) $row->pdf_page : null,
            'category' => (string) $row->category,
            'topic' => (string) ($row->topic ?? 'Umum'),
            'content' => (string) $row->content,
            'score' => $metrics['score'],
            'semantic_score' => $metrics['semantic_score'],
            'keyword_score' => $metrics['keyword_score'],
            '_is_primary' => $metrics['is_primary'] ? 1 : 0,
            '_linked_via_rujuk_pasal' => $metrics['linked_via_rujuk'] ?? false,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $selected
     * @param  list<object>  $activeRows
     * @param  array{k?: int, sanction_query?: bool, lower_chronology?: string}  $options
     * @return list<array<string, mixed>>
     */
    private function attachLinkedSanctionAndNormChunks(array $selected, array $activeRows, array $options = []): array
    {
        if (empty($selected) || empty($activeRows)) {
            return $selected;
        }

        $sanctionQuery = (bool) ($options['sanction_query'] ?? false);
        $k = (int) ($options['k'] ?? 0);
        $rowsByDoc = [];
        foreach ($activeRows as $row) {
            $rowsByDoc[(string) $row->document_key][] = $row;
        }
        $existingChunkIds = array_flip(array_column($selected, 'chunk_id'));
        $linkContext = [
            'reserved_chunk_ids' => $existingChunkIds,
            'sanction_query' => $sanctionQuery,
            'lower_chronology' => (string) ($options['lower_chronology'] ?? ''),
        ];
        $linkedToAdd = $this->collectLinkedChunks($selected, $rowsByDoc, $linkContext);
        $selected = $this->appendOrReplaceLinkedChunks($selected, $linkedToAdd, [
            'k' => $k,
            'sanction_query' => $sanctionQuery,
        ]);

        return $this->sortChunksByScore($selected, $sanctionQuery);
    }

    /**
     * @param  list<array<string, mixed>>  $selected
     * @param  array<string, list<object>>  $rowsByDoc
     * @param  array{reserved_chunk_ids: array<int, mixed>, sanction_query: bool, lower_chronology: string}  $context
     * @return array<int, array<string, mixed>>
     */
    private function collectLinkedChunks(array $selected, array $rowsByDoc, array $context): array
    {
        $linkedToAdd = [];
        $reservedChunkIds = $context['reserved_chunk_ids'];
        foreach ($selected as $idx => $item) {
            $docRows = $rowsByDoc[(string) $item['document_key']] ?? [];
            if (! $this->isLinkableSourceChunk($item, $idx) || empty($docRows)) {
                continue;
            }
            $sanctionContext = [...$context, 'reserved_chunk_ids' => $reservedChunkIds];
            $sanctionLinks = $this->collectSanctionLinks($item, $docRows, $sanctionContext);
            $linkedToAdd += $sanctionLinks;
            $reservedChunkIds += array_fill_keys(array_keys($sanctionLinks), true);
            $normContext = [...$context, 'reserved_chunk_ids' => $reservedChunkIds];
            $normLinks = $this->collectNormLinks($item, $docRows, $normContext);
            $linkedToAdd += $normLinks;
            $reservedChunkIds += array_fill_keys(array_keys($normLinks), true);
        }

        return $linkedToAdd;
    }

    /**
     * BUG-02: Hanya tarik pasal tertaut jika pasal induknya berada di posisi teratas atau memiliki skor kecocokan kuat.
     *
     * @param  array<string, mixed>  $item
     */
    private function isLinkableSourceChunk(array $item, int $idx): bool
    {
        if ($idx > 1 && ((float) $item['score'] < 0.48 || (float) $item['keyword_score'] < 0.16)) {
            return false;
        }

        return (float) $item['score'] >= 0.42 && (float) $item['keyword_score'] >= 0.12;
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  list<object>  $docRows
     * @param  array{reserved_chunk_ids: array<int, mixed>, sanction_query: bool, lower_chronology: string}  $context
     * @return array<int, array<string, mixed>>
     */
    private function collectSanctionLinks(array $item, array $docRows, array $context): array
    {
        $pasalNomor = trim((string) ($item['pasal_nomor'] ?? ''));
        if ($pasalNomor === '' && preg_match('/\bPasal\s+(\d+[A-Z]?)\b/iu', (string) $item['article_label'], $pm)) {
            $pasalNomor = strtoupper(trim($pm[1]));
        }
        if ($pasalNomor === '') {
            return [];
        }
        $normPattern = '/\bPasal\s+'.preg_quote($pasalNomor, '/').'\b/iu';
        $additions = [];
        foreach ($docRows as $candidateRow) {
            $cid = (int) $candidateRow->id;
            if (! $this->isEligibleLinkedRow($candidateRow, $context)) {
                continue;
            }
            $rujuk = trim((string) ($candidateRow->rujuk_pasal ?? ''));
            if ((bool) ($candidateRow->is_ketentuan_pidana ?? false) && $rujuk !== '' && preg_match($normPattern, $rujuk)) {
                $additions[$cid] = $this->buildLinkedChunk($item, $candidateRow, 0.01);
            }
        }

        return $additions;
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  list<object>  $docRows
     * @param  array{reserved_chunk_ids: array<int, mixed>, sanction_query: bool, lower_chronology: string}  $context
     * @return array<int, array<string, mixed>>
     */
    private function collectNormLinks(array $item, array $docRows, array $context): array
    {
        $rujukPasal = trim((string) ($item['rujuk_pasal'] ?? ''));
        if ($rujukPasal === '' || ! preg_match_all('/\bPasal\s+(\d+[A-Z]?)\b/iu', $rujukPasal, $rm)) {
            return [];
        }
        $additions = [];
        foreach (array_unique($rm[1]) as $refPasalNum) {
            foreach ($docRows as $candidateRow) {
                $cid = (int) $candidateRow->id;
                if (isset($additions[$cid]) || ! $this->isEligibleLinkedRow($candidateRow, $context)) {
                    continue;
                }
                $candNum = trim((string) ($candidateRow->pasal_nomor ?? ''));
                if ($candNum !== '' && strcasecmp($candNum, $refPasalNum) === 0) {
                    $additions[$cid] = $this->buildLinkedChunk($item, $candidateRow, 0.02);
                    break;
                }
            }
        }

        return $additions;
    }

    /**
     * @param  array{reserved_chunk_ids: array<int, mixed>, sanction_query: bool, lower_chronology: string}  $context
     */
    private function isEligibleLinkedRow(object $candidateRow, array $context): bool
    {
        $cid = (int) $candidateRow->id;
        if (isset($context['reserved_chunk_ids'][$cid])) {
            return false;
        }

        return $context['lower_chronology'] === ''
            || $this->isChunkCompatibleWithChronology($candidateRow, $context['lower_chronology'], $context['sanction_query']);
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function buildLinkedChunk(array $item, object $candidateRow, float $scoreDeduction): array
    {
        return $this->buildChunkArray($candidateRow, [
            'score' => min(1.0, round(max(0.26, (float) $item['score'] - $scoreDeduction), 4)),
            'semantic_score' => (float) $item['semantic_score'],
            'keyword_score' => (float) $item['keyword_score'],
            'is_primary' => $this->isPrimaryReference((string) $item['document_key']),
            'linked_via_rujuk' => true,
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $selected
     * @param  array<int, array<string, mixed>>  $linkedToAdd
     * @param  array{k?: int, sanction_query?: bool}  $options
     * @return list<array<string, mixed>>
     */
    private function appendOrReplaceLinkedChunks(array $selected, array $linkedToAdd, array $options): array
    {
        $k = (int) ($options['k'] ?? 0);
        $sanctionQuery = (bool) ($options['sanction_query'] ?? false);
        foreach ($linkedToAdd as $linkedChunk) {
            if (count($selected) < $k) {
                $selected[] = $linkedChunk;

                continue;
            }
            $replaceIdx = $this->findLinkedReplaceIndex($selected, $sanctionQuery);
            if ($replaceIdx !== null) {
                $selected[$replaceIdx] = $linkedChunk;
            }
        }

        return $selected;
    }

    /**
     * Gantikan slot paling bawah yang bukan pasal tertaut dan bukan ketentuan pidana prioritas.
     *
     * @param  list<array<string, mixed>>  $selected
     */
    private function findLinkedReplaceIndex(array $selected, bool $sanctionQuery): ?int
    {
        for ($i = count($selected) - 1; $i >= 1; $i--) {
            $isProtected = ! empty($selected[$i]['_linked_via_rujuk_pasal'])
                || ($sanctionQuery && ! empty($selected[$i]['is_ketentuan_pidana']));
            if (! $isProtected) {
                return $i;
            }
        }

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $chunks
     * @return list<array<string, mixed>>
     */
    private function sortChunksByScore(array $chunks, bool $sanctionQuery): array
    {
        usort(
            $chunks,
            fn (array $a, array $b): int => [
                $b['score'],
                (int) ($sanctionQuery && $b['is_ketentuan_pidana']),
                (int) $b['_is_primary'],
            ] <=> [
                $a['score'],
                (int) ($sanctionQuery && $a['is_ketentuan_pidana']),
                (int) $a['_is_primary'],
            ]
        );

        return array_values($chunks);
    }

    private function isPrimaryReference(string $docKey): bool
    {
        if (str_starts_with($docKey, 'SOP-')) {
            return true;
        }
        if (preg_match('/^JDIH-(\d+)$/', $docKey, $m)) {
            return (int) $m[1] <= 25;
        }

        return str_starts_with(strtoupper($docKey), 'JDIH-');
    }

    private function recordPublicSearchTerm(string $term): void
    {
        try {
            $key = 'SEARCH-'.strtoupper(preg_replace('/[^A-Za-z0-9]+/', '-', $term) ?? 'UMUM');
            $existing = DB::table('dashboard_records')
                ->where('collection', 'searches')
                ->where('record_key', $key)
                ->first();

            $count = 1;
            if ($existing) {
                $payload = json_decode((string) $existing->payload, true) ?: [];
                $count = ((int) ($payload['count'] ?? 0)) + 1;
            }

            DB::table('dashboard_records')->updateOrInsert(
                ['collection' => 'searches', 'record_key' => $key],
                [
                    'payload' => json_encode(['term' => $term, 'count' => $count], JSON_UNESCAPED_UNICODE),
                    'updated_at' => now(),
                    'created_at' => $existing?->created_at ?? now(),
                ]
            );
        } catch (\Throwable) {
            // Pencatatan statistik bersifat non-blocking
        }
    }
}
