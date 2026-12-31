<?php

namespace MauricioDulce\PeakCache\Purgers;

/** Empties what a proxy in front of the site has saved. Throws when the proxy does not accept it. */
interface Purger
{
    public static function label(): string;

    /** @param list<string> $urls */
    public function purge(array $urls): void;

    public function purgeEverything(): void;

    /** Checks the credentials without removing anything. */
    public function test(): void;
}
