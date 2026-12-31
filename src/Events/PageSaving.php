<?php

namespace MauricioDulce\PeakCache\Events;

use MauricioDulce\PeakCache\Data\PageUrl;
use Symfony\Component\HttpFoundation\Response;

/** Before a page is saved. A listener can change its HTML, add tags, or set `save` to false. */
class PageSaving
{
    public bool $save = true;

    /** @param list<string> $tags */
    public function __construct(
        public readonly PageUrl $page,
        public readonly Response $response,
        public string $html,
        public array $tags,
    ) {}
}
