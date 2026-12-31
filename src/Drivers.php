<?php

namespace MauricioDulce\PeakCache;

use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;
use MauricioDulce\PeakCache\Generators\Generator;
use MauricioDulce\PeakCache\Generators\HttpGenerator;
use MauricioDulce\PeakCache\Generators\ProcessGenerator;
use MauricioDulce\PeakCache\Purgers\CloudflarePurger;
use MauricioDulce\PeakCache\Purgers\Purger;

/** Other plugins can add theirs here, from their `boot()` method. */
class Drivers
{
    /** @var array<string, class-string<Generator>> */
    private array $generators = ['http' => HttpGenerator::class, 'process' => ProcessGenerator::class];

    /** @var array<string, class-string<Purger>> */
    private array $purgers = ['cloudflare' => CloudflarePurger::class];

    public function __construct(private readonly Container $container) {}

    /** @param class-string<Generator> $class */
    public function addGenerator(string $name, string $class): void
    {
        $this->generators[$name] = $class;
    }

    /** @param class-string<Purger> $class */
    public function addPurger(string $name, string $class): void
    {
        $this->purgers[$name] = $class;
    }

    /** @return array<string, class-string<Generator>> */
    public function generators(): array
    {
        return $this->generators;
    }

    /** @return array<string, class-string<Purger>> */
    public function purgers(): array
    {
        return $this->purgers;
    }

    public function generator(): Generator
    {
        $name = $this->container->make(Settings::class)->generator;

        return $this->container->make($this->generators[$name] ?? throw new InvalidArgumentException("Unknown generator [{$name}]."));
    }

    public function purger(): ?Purger
    {
        $name = $this->container->make(Settings::class)->purger;

        return $name === 'none' ? null : $this->container->make($this->purgers[$name] ?? throw new InvalidArgumentException("Unknown purger [{$name}]."));
    }
}
