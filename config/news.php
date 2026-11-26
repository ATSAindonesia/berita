<?php

return [

    /*
    |--------------------------------------------------------------------------
    | SearXNG Search Engine Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for connecting to the local or remote SearXNG instance.
    |
    */
    'searxng' => [
        'url' => env('SEARXNG_URL', 'http://127.0.0.1:8080'),
        'timeout' => (int) env('SEARXNG_TIMEOUT', 15),
        'retry_times' => (int) env('SEARXNG_RETRY_TIMES', 2),
        'categories' => env('SEARXNG_CATEGORIES', 'news,general'),
        'language' => env('SEARXNG_LANGUAGE', 'id-ID'),
        'max_results_per_query' => (int) env('SEARXNG_MAX_RESULTS_PER_QUERY', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | Required News References
    |--------------------------------------------------------------------------
    |
    | Jumlah sumber berita yang WAJIB digunakan setiap rangkuman. Pipeline
    | menolak hasil jika jumlah sumber unik tidak tepat sesuai pilihan ini.
    |
    */
    'reference_counts' => [8, 16, 24, 48],

    'default_reference_count' => 8,

    /*
    |--------------------------------------------------------------------------
    | Indonesian Media Whitelist (media-ind.md)
    |--------------------------------------------------------------------------
    |
    | Daftar 30 media berita Indonesia yang diizinkan sebagai sumber.
    | kunci = domain host (tanpa "www."), nilai = nama resmi media.
    | Hanya artikel dari domain ini yang diproses oleh pipeline.
    |
    */
    'indonesian_media' => [
        // Nasional & General News
        'kompas.com' => 'Kompas',
        'detik.com' => 'Detik',
        'tempo.co' => 'Tempo',
        'antaranews.com' => 'ANTARA',
        'cnnindonesia.com' => 'CNN Indonesia',
        'liputan6.com' => 'Liputan6',
        'tribunnews.com' => 'Tribunnews',
        'republika.co.id' => 'Republika',
        'merdeka.com' => 'Merdeka.com',
        'suara.com' => 'Suara.com',
        // Nasional Lainnya
        'okezone.com' => 'Okezone',
        'sindonews.com' => 'Sindonews',
        'kumparan.com' => 'Kumparan',
        'idntimes.com' => 'IDN Times',
        'jawapos.com' => 'Jawa Pos',
        'mediaindonesia.com' => 'Media Indonesia',
        'beritasatu.com' => 'BeritaSatu',
        'tvonenews.com' => 'tvOne News',
        'inews.id' => 'iNews',
        'viva.co.id' => 'Viva',
        // Ekonomi, Bisnis & Data
        'cnbcindonesia.com' => 'CNBC Indonesia',
        'bisnis.com' => 'Bisnis Indonesia',
        'kontan.co.id' => 'Kontan',
        'katadata.co.id' => 'Katadata',
        'wartaekonomi.co.id' => 'Warta Ekonomi',
        // Investigasi, Opini & Alternatif
        'tirto.id' => 'Tirto',
        'thejakartapost.com' => 'The Jakarta Post',
        'jakartaglobe.id' => 'The Jakarta Globe',
        'kbr.id' => 'KBR',
        'pikiran-rakyat.com' => 'Pikiran Rakyat',
    ],

    /*
    |--------------------------------------------------------------------------
    | AI Service Configuration
    |--------------------------------------------------------------------------
    |
    | OpenAI-compatible API endpoint configuration.
    |
    */
    'ai' => [
        'base_url' => env('AI_BASE_URL', 'https://tokenportal.id/v1'),
        'api_key' => env('AI_API_KEY'),
        'model' => env('AI_MODEL', 'deepseek-v4.1-flash-unli'),
        'timeout' => (int) env('AI_TIMEOUT', 45),
        'max_retries' => (int) env('AI_MAX_RETRIES', 2),
    ],

    /*
    |--------------------------------------------------------------------------
    | Content Extraction & Filtering
    |--------------------------------------------------------------------------
    */
    'extraction' => [
        'timeout' => (int) env('ARTICLE_EXTRACT_TIMEOUT', 10),
        'max_articles_to_extract' => (int) env('ARTICLE_MAX_COUNT', 8),
        'min_content_length' => (int) env('ARTICLE_MIN_CONTENT_LENGTH', 200),
        'user_agent' => env(
            'ARTICLE_USER_AGENT',
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0.0.0 Safari/537.36'
        ),
    ],

];
