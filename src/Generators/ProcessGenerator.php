<?php

namespace MauricioDulce\PeakCache\Generators;

use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use MauricioDulce\PeakCache\Data\GeneratedPage;
use MauricioDulce\PeakCache\GenerationToken;
use RuntimeException;
use Symfony\Component\Process\PhpExecutableFinder;

/** For sites that cannot reach their own address. A process per page, so nothing of one is left for the next. */
class ProcessGenerator implements Generator
{
    public function generate(array $urls, int $timeout): array
    {
        $php = new PhpExecutableFinder()->find() ?: throw new RuntimeException('PHP was not found to generate the pages.');

        $running = [];

        foreach ($urls as $url) {
            $running[$url] = Process::path(base_path())
                ->timeout($timeout)
                ->env(['APP_RUNNING_IN_CONSOLE' => 'false', 'PEAK_CACHE_TOKEN' => GenerationToken::for($url)])
                ->start([$php, dirname(__DIR__, 2).'/resources/generate.php', base_path(), public_path(), $url]);
        }

        $pages = [];

        foreach ($running as $url => $process) {
            $pages[$url] = $this->wait($process, $url);
        }

        return $pages;
    }

    /** One that takes too long does not take the others with it. */
    private function wait(InvokedProcess $process, string $url): GeneratedPage
    {
        try {
            $result = $process->wait();
        } catch (ProcessTimedOutException) {
            Log::warning("Peak Cache could not generate {$url}: it took too long.");

            return new GeneratedPage(null);
        }

        $output = json_decode((string) last(explode("\n", trim($result->output()))), true);

        if (! is_array($output)) {
            Log::warning("Peak Cache could not generate {$url}: ".mb_substr(trim($result->errorOutput()), 0, 500));
        }

        return new GeneratedPage($output['status'] ?? null, $output['result'] ?? null);
    }
}
