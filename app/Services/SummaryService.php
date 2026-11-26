<?php

namespace App\Services;

use Exception;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SummaryService
{
    public function __construct(
        protected PromptService $promptService,
        protected AIService $aiService
    ) {}

    /**
     * Generate the final 8-part news summary based on analysis and collected articles.
     */
    public function summarize(string $userPrompt, array $analysisData, array $articles, ?int $referenceCount = null): array
    {
        $promptBundle = $this->promptService->buildSummarizationPrompt($userPrompt, $analysisData, $articles, $referenceCount);
        $systemPrompt = $promptBundle['system_prompt'];
        $userPromptText = $promptBundle['user_prompt'];
        $model = $this->aiService->getModelName();

        try {
            $summaryJson = $this->aiService->generateJson($systemPrompt, $userPromptText);
            $structured = $this->normalizeSummaryOutput($summaryJson, $userPrompt, $articles);

            return [
                'data' => $structured,
                'system_prompt' => $systemPrompt,
                'user_prompt' => $userPromptText,
                'ai_response_raw' => json_encode($summaryJson, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
                'model' => $model,
            ];
        } catch (Exception $e) {
            Log::warning('SummaryService: AI summarization failed, falling back to structured synthesis: '.$e->getMessage());

            $fallback = $this->buildFallbackSummary($userPrompt, $analysisData, $articles);
            $structured = $this->normalizeSummaryOutput($fallback, $userPrompt, $articles);

            return [
                'data' => $structured,
                'system_prompt' => $systemPrompt,
                'user_prompt' => $userPromptText,
                'ai_response_raw' => json_encode($fallback, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
                'model' => $model.' (fallback)',
                // Tandai agar pemanggil tahu AI gagal total — jangan simpan placeholder sebagai hasil.
                'ai_failed' => true,
            ];
        }
    }

    /**
     * Normalize and construct the full formatted content matching the 8 required parts.
     */
    protected function normalizeSummaryOutput(array $data, string $userPrompt, array $articles): array
    {
        $rawTitle = ! empty($data['title']) ? trim($data['title']) : '';
        $title = $this->buildTitle($rawTitle, $userPrompt);
        $summary = ! empty($data['summary']) ? trim($data['summary']) : "Rangkuman komprehensif mengenai {$userPrompt} berdasarkan analisis berbagai sumber berita.";

        $keyPoints = [];
        if (! empty($data['key_points']) && is_array($data['key_points'])) {
            $keyPoints = array_values(array_filter(array_map('trim', $data['key_points'])));
        }

        $chronology = ! empty($data['chronology']) ? trim((string) $data['chronology']) : 'Kronologi peristiwa sedang terus berkembang mengikuti laporan terbaru.';
        $sourceComparison = ! empty($data['source_comparison']) ? trim((string) $data['source_comparison']) : 'Informasi dari berbagai media mengonfirmasi inti peristiwa yang sama dengan penekanan pada dampak dan penanganan otoritas.';
        $unconfirmedFacts = ! empty($data['unconfirmed_facts']) ? trim((string) $data['unconfirmed_facts']) : 'Belum ada laporan yang saling bertentangan secara signifikan; proses verifikasi independen terus berjalan.';
        $conclusion = ! empty($data['conclusion']) ? trim((string) $data['conclusion']) : "Situasi seputar {$userPrompt} memerlukan transparansi dan langkah nyata dari pihak berwenang guna mitigasi dampak lebih lanjut.";
        $category = Str::lower(trim($userPrompt));

        // Build composite full content formatted with markdown sections
        $fullContent = "## 1. Judul Rangkuman\n{$title}\n\n".
            "## 2. Ringkasan Utama\n{$summary}\n\n".
            "## 3. Poin-Poin Penting\n";

        foreach ($keyPoints as $kp) {
            $fullContent .= "- {$kp}\n";
        }

        $fullContent .= "\n## 4. Kronologi Peristiwa\n{$chronology}\n\n".
            "## 5. Perbandingan Informasi Antar Sumber\n{$sourceComparison}\n\n".
            "## 6. Fakta yang Belum Terkonfirmasi atau Masih Diperdebatkan\n{$unconfirmedFacts}\n\n".
            "## 7. Kesimpulan\n{$conclusion}\n\n".
            "## 8. Referensi Sumber Berita\n";

        $references = [];
        foreach ($articles as $index => $art) {
            $num = $index + 1;
            $sourceName = $art['source_name'] ?? ($art['domain'] ?? 'Media Terkait');
            $sourceTitle = $art['title'] ?? "Laporan mengenai {$userPrompt}";
            $sourceUrl = $art['url'] ?? '';

            $references[] = [
                'source_name' => $sourceName,
                'source_title' => $sourceTitle,
                'source_url' => $sourceUrl,
                'author' => $art['author'] ?? null,
                'published_at' => $art['published_at'] ?? now(),
            ];

            $fullContent .= "{$num}. [{$sourceName}] {$sourceTitle} - {$sourceUrl}\n";
        }

        return [
            'title' => $title,
            'summary' => $summary,
            'key_points' => $keyPoints,
            'chronology' => $chronology,
            'source_comparison' => $sourceComparison,
            'unconfirmed_facts' => $unconfirmedFacts,
            'conclusion' => $conclusion,
            'category' => $category,
            'content' => $fullContent,
            'references' => $references,
        ];
    }

    /**
     * Build a clean editorial title from the AI/fallback raw title.
     *
     * Rules:
     * - Strip command/request prefixes ("Cari", "Buat rangkuman", "Berita tentang", dsb).
     * - Strip the user prompt if it was echoed back verbatim.
     * - Never prepend the prompt to the title.
     * - Fall back to a neutral editorial title when nothing usable remains.
     */
    protected function buildTitle(string $rawTitle, string $userPrompt): string
    {
        $title = trim($rawTitle);
        $trimmedPrompt = trim($userPrompt);

        // Strip the user prompt if it was echoed back verbatim
        if ($trimmedPrompt !== '') {
            $title = trim(preg_replace(
                '/^'.preg_quote($trimmedPrompt, '/').'[\s\-—:]*/iu',
                '',
                $title
            ) ?? $title);

            $title = trim(preg_replace(
                '/[\s\-—:]*'.preg_quote($trimmedPrompt, '/').'$/iu',
                '',
                $title
            ) ?? $title);
        }

        // Strip command/request prefixes, e.g. "Cari 5 berita tentang ..."
        $title = trim((string) preg_replace(
            '/^\s*(cari|temukan|buat\s+rangkuman|buat|rangkum|rangkuman|berita\s+tentang|berita)\b[\s\-—:]*\d*\s*(berita\s+)?(tentang\s+|mengenai\s+)?/iu',
            '',
            $title
        ));

        $title = trim((string) preg_replace('/^[\s\-—:]+|[\s\-—:]+$/u', '', $title));
        if ($title !== '') {
            $title = Str::ucfirst($title);
        }

        if ($title === '' || mb_strlen($title) < 8) {
            // Fallback: derive a neutral title from the prompt by stripping
            // any leading command phrases and truncating to a reasonable length.
            $topic = (string) preg_replace(
                '/^\s*(cari|temukan|buat\s+rangkuman|buat|rangkum|rangkuman|berita\s+tentang|berita|tentang|mengenai)\b[\s\-—:]*\d*\s*(berita\s+)?(tentang\s+|mengenai\s+)?/iu',
                '',
                $trimmedPrompt
            );
            $topic = trim((string) preg_replace('/^[\s\-—:]+|[\s\-—:]+$/u', '', $topic));
            if (mb_strlen($topic) > 80) {
                $topic = mb_substr($topic, 0, 77).'…';
            }
            $title = $topic !== '' ? Str::ucfirst($topic) : 'Rangkuman Berita';
        }

        return $title;
    }

    /**
     * Construct heuristic fallback summary adhering to 8-part structure.
     */
    protected function buildFallbackSummary(string $userPrompt, array $analysisData, array $articles): array
    {
        $title = $this->buildTitle('', $userPrompt);
        $summary = "Rangkuman otomatis berdasarkan fakta-fakta yang tersedia tentang {$userPrompt}. Isu ini masih berkembang, sehingga tetap diperlukan pemantauan terhadap perkembangan selanjutnya.";

        $keyPoints = [];
        if (! empty($analysisData['main_facts']) && is_array($analysisData['main_facts'])) {
            $keyPoints = array_values(array_filter(array_map('trim', array_slice($analysisData['main_facts'], 0, 10))));
        } else {
            $keyPoints = [
                "Fakta-inti perihal {$userPrompt} belum dapat dikonsolidasikan lengkap dari sumber yang tersedia.",
            ];
        }

        $chronologyText = '';
        if (! empty($analysisData['chronology']) && is_array($analysisData['chronology'])) {
            foreach ($analysisData['chronology'] as $c) {
                $time = $c['time'] ?? 'Terkini';
                $event = $c['event'] ?? '';
                $chronologyText .= "- [{$time}] {$event}\n";
            }
        } else {
            $chronologyText = 'Peristiwa ini berlangsung dalam rentang waktu terdekat seiring dengan munculnya laporan perdana di media nasional.';
        }

        $sourceComp = 'Perbandingan antar sumber belum dapat dibuat karena bahan yang dikumpulkan belum memadai untuk diperbandingkan.';
        if (! empty($analysisData['source_comparison']['agreements'])) {
            $sourceComp = $analysisData['source_comparison']['agreements'].' '.($analysisData['source_comparison']['discrepancies'] ?? '');
        }

        $unconfirmed = 'Data kuantitatif detail masih dalam proses sinkronisasi antar lembaga terkait.';
        if (! empty($analysisData['unconfirmed_or_disputed']) && is_array($analysisData['unconfirmed_or_disputed'])) {
            $unconfirmed = implode('. ', $analysisData['unconfirmed_or_disputed']);
        }

        $conclusion = "Perkembangan topik {$userPrompt} memerlukan pemantauan berkelanjutan demi memastikan keterbukaan informasi dan penanganan terukur.";

        return [
            'title' => $title,
            'summary' => $summary,
            'key_points' => $keyPoints,
            'chronology' => trim($chronologyText),
            'source_comparison' => $sourceComp,
            'unconfirmed_facts' => $unconfirmed,
            'conclusion' => $conclusion,
            'category' => Str::lower($userPrompt),
        ];
    }
}
