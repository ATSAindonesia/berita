<?php

namespace Tests\Unit\Services;

use App\Services\SummaryService;
use PHPUnit\Framework\TestCase;

class SummaryServiceTitleTest extends TestCase
{
    protected function buildTitle(string $rawTitle, string $userPrompt): string
    {
        $svc = \Mockery::mock(SummaryService::class)->makePartial()->shouldAllowMockingProtectedMethods();
        $m = new \ReflectionMethod($svc, 'buildTitle');
        $m->setAccessible(true);

        return $m->invoke($svc, $rawTitle, $userPrompt);
    }

    public static function titleProvider(): array
    {
        $prompt = 'Cari 5 berita tentang perusahaan AI yang ingin IPO';

        return [
            'clean editorial title is untouched' => [
                'Gelombang IPO Startup AI Menghangatkan Pasar Modal Global',
                $prompt,
                'Gelombang IPO Startup AI Menghangatkan Pasar Modal Global',
            ],
            'title that echoes prompt is stripped' => [
                $prompt,
                $prompt,
                'Perusahaan AI yang ingin IPO',
            ],
            'title with prompt prefix plus extra is stripped' => [
                'Cari 5 berita tentang perusahaan AI yang ingin IPO — Tinjauan Pasar',
                $prompt,
                'Tinjauan Pasar',
            ],
            'empty title falls back to prompt without command phrases' => [
                '',
                $prompt,
                'Perusahaan AI yang ingin IPO',
            ],
            'useless title falls back to prompt without command phrases' => [
                'Cari',
                $prompt,
                'Perusahaan AI yang ingin IPO',
            ],
            'unrelated title is untouched' => [
                'Dampak Krisis Ekonomi AS terhadap Pasar Global',
                'krisis ekonomi amerika',
                'Dampak Krisis Ekonomi AS terhadap Pasar Global',
            ],
            'empty prompt and empty title yields neutral title' => [
                '',
                '',
                'Rangkuman Berita',
            ],
            'prompt with command phrases is stripped in fallback' => [
                '',
                'Cari 5 berita tentang krisis ekonomi amerika',
                'Krisis ekonomi amerika',
            ],
            'title with command prefix is stripped' => [
                'Buat rangkuman: isu terbaru seputar IPO',
                $prompt,
                'Isu terbaru seputar IPO',
            ],
            'title containing topic substring is untouched' => [
                'Perusahaan AI X resmi masuk bursa',
                $prompt,
                'Perusahaan AI X resmi masuk bursa',
            ],
            'title starting with Tentang is stripped' => [
                'Tentang masalah banjir di Jakarta',
                'masalah banjir di Jakarta',
                'Masalah banjir di Jakarta',
            ],
        ];
    }

    /** @dataProvider titleProvider */
    public function test_title_never_contains_prompt_verbatim(string $rawTitle, string $userPrompt, string $expected): void
    {
        $this->assertSame($expected, $this->buildTitle($rawTitle, $userPrompt));
    }
}
