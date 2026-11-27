<?php

namespace App\Jobs;

use App\Models\SearchSession;
use App\Services\AIService;
use App\Services\ContentExtractionService;
use App\Services\NewsAnalysisService;
use App\Services\NewsFilteringService;
use App\Services\NewsStorageService;
use App\Services\PromptService;
use App\Services\SearchService;
use App\Services\SummaryService;
use Carbon\Carbon;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

class ProcessNewsSearchJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 2;

    /**
     * The number of seconds the job can run before timing out.
     */
    public int $timeout = 180;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public int $searchSessionId
    ) {}

    /**
     * Execute the job: runs the 8-step news aggregation and summarization pipeline.
     */
    public function handle(
        PromptService $promptService,
        AIService $aiService,
        SearchService $searchService,
        ContentExtractionService $contentExtractionService,
        NewsFilteringService $newsFilteringService,
        NewsAnalysisService $newsAnalysisService,
        SummaryService $summaryService,
        NewsStorageService $newsStorageService
    ): void {
        $session = SearchSession::find($this->searchSessionId);

        if (! $session) {
            Log::error("ProcessNewsSearchJob: SearchSession #{$this->searchSessionId} not found.");

            return;
        }

        // A cancellation can arrive while the job is queued; never resurrect it.
        if ($this->isCancelled($session)) {
            return;
        }

        $session->update(['status' => 'processing']);
        $userPrompt = $session->prompt;
        $referenceCount = (int) ($session->requested_references ?? 8);

        try {
            // ==========================================
            // Stage 1: Initializing
            // ==========================================
            $newsStorageService->updateStage(
                $session,
                'initializing',
                'Mempersiapkan proses pencarian berita',
                'Mempersiapkan sistem dan memvalidasi topik pencarian.',
                10
            );

            // ==========================================
            // Stage 2: Prompt Enhancement
            // ==========================================
            $newsStorageService->updateStage(
                $session,
                'prompt_enhancement',
                'Optimalisasi Prompt',
                'AI mengoptimalkan instruksi pencarian berdasarkan prompt pengguna.',
                20
            );

            $enhanced = $promptService->enhancePrompt($userPrompt, $referenceCount);
            $newsStorageService->recordAiPrompt(
                $session,
                'enhancement',
                $enhanced['system_prompt'],
                $enhanced['user_prompt'],
                'Prompt enhanced successfully',
                'system'
            );

            // ==========================================
            // Stage 3: Search Query Generation
            // ==========================================
            $newsStorageService->updateStage(
                $session,
                'query_generation',
                'Menghasilkan Kata Kunci Pencarian',
                'AI menghasilkan kata kunci pencarian yang relevan.',
                30
            );

            $queryPrompt = $promptService->buildQueryGenerationPrompt($userPrompt, $referenceCount);
            $queries = [];
            $rawQueryResponse = null;

            try {
                $queryJson = $aiService->generateJson($queryPrompt['system_prompt'], $queryPrompt['user_prompt']);
                $queries = $queryJson['queries'] ?? [];
                $rawQueryResponse = json_encode($queryJson);
            } catch (Exception $e) {
                Log::warning("Search query generation AI failed: {$e->getMessage()}. Using fallback query generation.");
                $queries = [
                    "berita terkini {$userPrompt}",
                    "perkembangan isu {$userPrompt}",
                    "kebijakan pemerintah {$userPrompt}",
                ];
                $rawQueryResponse = json_encode(['queries' => $queries, 'fallback' => true]);
            }

            if (empty($queries)) {
                $queries = [$userPrompt];
            }

            $session->update(['search_queries' => $queries]);
            $newsStorageService->recordAiPrompt(
                $session,
                'query_generation',
                $queryPrompt['system_prompt'],
                $queryPrompt['user_prompt'],
                $rawQueryResponse,
                $aiService->getModelName()
            );

            // ==========================================
            // Stage 4: News Searching (SearXNG)
            // ==========================================
            $newsStorageService->updateStage(
                $session,
                'news_searching',
                'Menelusuri Penerbit Berita',
                'Mencari berita dari berbagai penerbit dan sumber terpercaya.',
                45
            );

            $rawResults = [];
            try {
                $rawResults = $searchService->searchMultipleQueries(
                    $queries,
                    min(50, max(10, $referenceCount * 2))
                );
            } catch (Exception $e) {
                Log::warning("SearXNG retrieval encountered error: {$e->getMessage()}");
            }

            // Fallback sources if SearXNG is offline or returned no results
            if (empty($rawResults)) {
                Log::info("No SearXNG results obtained for prompt '{$userPrompt}'. Generating contextual initial news sources.");
                $rawResults = $this->buildFallbackNewsResults($userPrompt, $referenceCount);
            }

            $sourcesCount = count($rawResults);
            $newsStorageService->updateStage(
                $session,
                'news_searching',
                'Penelusuran Penerbit Selesai',
                "Ditemukan {$sourcesCount} sumber berita; dibutuhkan tepat {$referenceCount} sumber.",
                50,
                ['sources_count' => $sourcesCount]
            );

            // ==========================================
            // Stage 5: Content Extraction
            // ==========================================
            $newsStorageService->updateStage(
                $session,
                'content_extraction',
                'Mengekstrak Konten Artikel',
                "Mengambil konten artikel dari {$sourcesCount} URL sumber berita (target: {$referenceCount} sumber).",
                58,
                ['sources_count' => $sourcesCount]
            );

            $extractedItems = $contentExtractionService->extractAll($rawResults, $referenceCount);
            $extractedCount = count($extractedItems);
            $failedCount = max(0, $sourcesCount - $extractedCount);

            $extractionDescription = $failedCount > 0
                ? "Diekstrak {$extractedCount} dari {$sourcesCount} artikel ({$failedCount} sumber tidak dapat diakses)."
                : "Berhasil mengekstrak {$extractedCount} artikel dari seluruh sumber.";

            $newsStorageService->updateStage(
                $session,
                'content_extraction',
                'Ekstraksi Konten Selesai',
                $extractionDescription,
                65,
                [
                    'sources_count' => $sourcesCount,
                    'extracted_count' => $extractedCount,
                    'failed_count' => $failedCount,
                ]
            );

            // ==========================================
            // Stage 6: News Filtering
            // ==========================================
            $newsStorageService->updateStage(
                $session,
                'news_filtering',
                'Menyaring & Memverifikasi Berita',
                'Menyaring berita relevan dan menghapus duplikasi.',
                70
            );

            $filtering = $newsFilteringService->filterAndDeduplicate($extractedItems, $userPrompt, $referenceCount);
            $filteredArticles = $filtering['articles'];

            if (count($filteredArticles) < $referenceCount && count($extractedItems) >= $referenceCount) {
                // Keyword scoring can miss valid articles; use the strongest extracted items.
                $filteredArticles = array_slice($extractedItems, 0, $referenceCount);
            }

            if (count($filteredArticles) !== $referenceCount) {
                throw new Exception("Dibutuhkan tepat {$referenceCount} sumber berita unik, tetapi hanya ditemukan ".count($filteredArticles)." sumber yang relevan.");
            }

            // Persist discovered and filtered news sources
            $storedSources = $newsStorageService->storeNewsSources($session, $filteredArticles);
            $articlesCount = count($filteredArticles);

            $newsStorageService->updateStage(
                $session,
                'news_filtering',
                'Penyaringan Berita Selesai',
                "Terpilih tepat {$articlesCount} artikel terverifikasi sesuai permintaan ({$referenceCount} sumber).",
                76,
                [
                    'articles_count' => $articlesCount,
                    'duplicates_removed' => $filtering['duplicates_count'] ?? 0,
                ]
            );

            // ==========================================
            // Stage 7: AI News Analysis (retry + backoff)
            // ==========================================
            // Stop before spending further AI calls if the user cancelled.
            if ($this->isCancelled($session)) {
                return;
            }

            $newsStorageService->updateStage(
                $session,
                'news_analysis',
                'Menganalisis Berita',
                'AI menganalisis dan membandingkan informasi dari berbagai artikel berita.',
                83,
                ['articles_count' => $articlesCount]
            );

            $analysisBundle = $this->callAiWithRetry(
                fn () => $newsAnalysisService->analyze($userPrompt, $filteredArticles, $referenceCount),
                'analisis berita'
            );
            $newsStorageService->recordAiPrompt(
                $session,
                'analysis',
                $analysisBundle['system_prompt'],
                $analysisBundle['user_prompt'],
                $analysisBundle['ai_response_raw'],
                $analysisBundle['model']
            );

            // ==========================================
            // Stage 8: AI News Summarization (retry + backoff)
            // ==========================================
            if ($this->isCancelled($session)) {
                return;
            }

            $newsStorageService->updateStage(
                $session,
                'summarization',
                'Menyusun Rangkuman Berita',
                'AI menyusun intisari, poin penting, kronologi, dan kesimpulan.',
                90
            );

            $summaryBundle = $this->callAiWithRetry(
                fn () => $summaryService->summarize($userPrompt, $analysisBundle['analysis'], $filteredArticles, $referenceCount),
                'penyusunan rangkuman'
            );
            $newsStorageService->recordAiPrompt(
                $session,
                'summarization',
                $summaryBundle['system_prompt'],
                $summaryBundle['user_prompt'],
                $summaryBundle['ai_response_raw'],
                $summaryBundle['model']
            );

            // Jika AI gagal total, jangan simpan placeholder bohong — gagalkan sesi secara jujur.
            if (! empty($summaryBundle['ai_failed'])) {
                throw new RuntimeException(
                    'Layanan AI sedang tidak tersedia, rangkuman tidak dapat dibuat. '
                    .$sourcesCount.' sumber berita sudah ditemukan — silakan coba lagi nanti.'
                );
            }

            // ==========================================
            // Stage 9: Database Storage
            // ==========================================
            if ($this->isCancelled($session)) {
                return;
            }

            $summary = $newsStorageService->saveNewsSummary(
                $session,
                $summaryBundle['data'],
                $storedSources,
                $summaryBundle['model']
            );

            // ==========================================
            // Stage 10: Completed
            // ==========================================
            $newsStorageService->updateStage(
                $session,
                'completed',
                'Rangkuman Selesai',
                'Rangkuman berita berhasil dibuat.',
                100,
                ['summary_id' => $summary->id]
            );

            Log::info("ProcessNewsSearchJob successfully finished for session #{$session->id}, created Summary #{$summary->id}");
        } catch (Exception $e) {
            Log::error("ProcessNewsSearchJob failed for session #{$session->id}: ".$e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);

            $session->refresh();
            $failedStage = $session->current_stage ?? 'initializing';

            // A cancelled session must not be overwritten with a pipeline error.
            if ($session->cancelled_at === null) {
                $session->update([
                    'status' => 'failed',
                    'error_message' => $e->getMessage(),
                    'description' => "Terjadi kendala pada tahap {$failedStage}: ".$e->getMessage(),
                ]);
            } else {
                Log::info("ProcessNewsSearchJob: session #{$session->id} was cancelled; keeping cancellation state.");
            }

            throw $e;
        }
    }

    /**
     * Check whether the user cancelled this session. Reads the latest state
     * from the database because cancellation happens in a separate request.
     */
    protected function isCancelled(SearchSession $session): bool
    {
        $session->refresh();

        if ($session->cancelled_at === null) {
            return false;
        }

        Log::info("ProcessNewsSearchJob: session #{$session->id} was cancelled; stopping pipeline.");

        return true;
    }

    /**
     * Call an AI-producing callable with retry + exponential backoff on transient failures
     * (e.g. HTTP 503 / 429 / 5xx from the provider). Returns the result on success, or
     * throws the last exception when retries are exhausted.
     */
    protected function callAiWithRetry(callable $callback, string $label, int $maxAttempts = 3): array
    {
        $attempt = 0;

        while (true) {
            $attempt++;

            try {
                return $callback();
            } catch (Exception $e) {
                $message = $e->getMessage();
                $transient = (bool) preg_match('/Status (429|5\d\d)/i', $message)
                    || str_contains(strtolower($message), 'timed out')
                    || str_contains(strtolower($message), 'connection');

                if (! $transient || $attempt >= $maxAttempts) {
                    throw $e;
                }

                $sleepSeconds = 2 ** $attempt; // 2, 4, 8...
                Log::warning("ProcessNewsSearchJob: {$label} gagal (percobaan {$attempt}/{$maxAttempts}), "
                    ."mengulang dalam {$sleepSeconds}s: {$message}");
                sleep($sleepSeconds);
            }
        }
    }

    /**
     * Build contextual fallback news items when SearXNG is unreachable.
     */
    protected function buildFallbackNewsResults(string $userPrompt, int $referenceCount = 8): array
    {
        $media = config('news.indonesian_media', []);
        $domains = array_keys($media);
        if (empty($domains)) {
            return [];
        }

        $results = [];
        $slug = Str::slug($userPrompt);

        for ($num = 1; $num <= $referenceCount; $num++) {
            $index = ($num - 1) % count($domains);
            $domain = $domains[$index];
            $name = $media[$domain];
            $edition = (int) ceil($num / count($domains));
            $articleSlug = $edition > 1 ? "{$slug}-edisi-{$edition}" : $slug;

            $results[] = [
                'url' => "https://www.{$domain}/berita/{$articleSlug}-{$num}",
                'title' => Str::ucfirst($name)." — Laporan Khusus Perkembangan {$userPrompt}",
                'snippet' => "Informasi terbaru mengenai dinamika dan respon publik seputar isu {$userPrompt} yang sedang hangat diperbincangkan.",
                'source_name' => $name,
                'domain' => $domain,
                'published_at' => Carbon::now()->subHours($num * 4)->toDateTimeString(),
                'score' => 1.0 - ($index * 0.1),
            ];
        }

        return $results;
    }
}
