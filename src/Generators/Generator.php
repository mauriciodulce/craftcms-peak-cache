<?php

namespace MauricioDulce\PeakCache\Generators;

use MauricioDulce\PeakCache\Data\GeneratedPage;

/** Asks the site for some pages, each with its `GenerationToken`. The site saves them as it answers. */
interface Generator
{
    /**
     * @param  list<string>  $urls  No more than the pages to ask for at the same time.
     * @param  int  $timeout  Seconds for each page.
     * @return array<string, GeneratedPage> By URL.
     */
    public function generate(array $urls, int $timeout): array;
}
