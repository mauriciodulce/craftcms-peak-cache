<?php

namespace MauricioDulce\PeakCache\Storage;

use FilesystemIterator;
use Illuminate\Support\Facades\File;
use MauricioDulce\PeakCache\Settings;
use RuntimeException;
use SplFileInfo;

/** Only touches a folder that it made itself, which has a mark inside. */
class PageFiles
{
    public const string NAME = 'index.html';

    public const string MARK = '.peak-cache';

    public function __construct(private readonly Settings $settings) {}

    public function root(): string
    {
        return public_path($this->settings->folder);
    }

    public function path(string $folder): string
    {
        return "{$this->root()}/{$folder}/".self::NAME;
    }

    public function read(string $folder): ?string
    {
        $content = @file_get_contents($this->path($folder));

        return $content === false || $content === '' ? null : $content;
    }

    /** Each copy is written aside and then renamed, so nobody reads half a file. */
    public function write(string $folder, string $html): void
    {
        $this->claimRoot();
        $copies = [
            '' => $html,
            '.gz' => $this->settings->gzip ? gzencode($html, 6) : null,
            '.br' => $this->settings->brotli && self::hasBrotli() ? brotli_compress($html, 6) : null,
        ];

        foreach ($copies as $extension => $content) {
            $path = $this->path($folder).$extension;

            is_string($content) ? $this->put($path, $content) : $this->remove($path);
        }
    }

    public static function hasBrotli(): bool
    {
        return function_exists('brotli_compress');
    }

    /** The page goes first: the web servers look for it before its compressed copies. */
    public function delete(string $folder): void
    {
        if (! self::owns($this->root())) {
            if (is_file($this->path($folder))) {
                throw new RuntimeException("The folder [{$this->root()}] lost its mark, so the page [{$this->path($folder)}] was not deleted. Empty the folder by hand.");
            }

            return;
        }

        foreach (['', '.gz', '.br'] as $extension) {
            $this->remove($this->path($folder).$extension);
        }

        $directory = dirname($this->path($folder));

        while (strlen($directory) > strlen($this->root()) && @rmdir($directory)) {
            $directory = dirname($directory);
        }
    }

    /**
     * The folder and its mark stay, because another process can be saving a page.
     *
     * @param  string|null  $folder  Another folder under the web root, such as the one of the settings before.
     * @return bool False when the folder is not ours.
     */
    public function clear(?string $folder = null): bool
    {
        $root = $folder === null ? $this->root() : public_path($folder);

        if (! self::owns($root)) {
            return false;
        }

        // Moves them first, so no old page is served while the files are deleted.
        $trash = "{$root}/.old-".bin2hex(random_bytes(6));
        @mkdir($trash);

        /** @var SplFileInfo $item */
        foreach (iterator_to_array(new FilesystemIterator($root), false) as $item) {
            $path = $item->getPathname();

            if ($item->getFilename() === self::MARK || $path === $trash) {
                continue;
            }

            if (! @rename($path, "{$trash}/{$item->getFilename()}")) {
                $item->isDir() && ! $item->isLink() ? File::deleteDirectory($path) : @unlink($path);
                clearstatcache();

                if (file_exists($path)) {
                    throw new RuntimeException("The cache folder [{$path}] could not be emptied.");
                }
            }
        }

        File::deleteDirectory($trash);

        return true;
    }

    /** @phpstan-impure */
    public static function owns(string $root): bool
    {
        clearstatcache();

        return is_file("{$root}/".self::MARK);
    }

    /** Whether the folder is ours, or can be. */
    public static function isAvailable(string $root): bool
    {
        return self::owns($root)
            || (! file_exists($root) && ! is_link($root))
            || (is_dir($root) && ! new FilesystemIterator($root)->valid())
            // Another process can have made it between these questions.
            || self::owns($root);
    }

    public function isWritable(): bool
    {
        $directory = $this->root();

        while (! is_dir($directory)) {
            $directory = dirname($directory);
        }

        return is_writable($directory);
    }

    private function claimRoot(): void
    {
        $root = $this->root();

        if (self::owns($root)) {
            return;
        }

        if (! self::isAvailable($root)) {
            throw new RuntimeException("The folder [{$root}] has files that are not of the cache. Choose another one in the settings.");
        }

        File::ensureDirectoryExists($root);

        if (@file_put_contents("{$root}/".self::MARK, "The plugin Peak Cache empties this folder.\n") === false) {
            throw new RuntimeException("The cache folder [{$root}] is not writable.");
        }
    }

    /** Never the root without its mark: from then on nobody could empty it. */
    private function makeDirectory(string $directory): void
    {
        if ($directory === $this->root()) {
            $this->claimRoot();
        } elseif (! is_dir($directory)) {
            $this->makeDirectory(dirname($directory));
            @mkdir($directory, 0775);
        }
    }

    private function put(string $path, string $content): void
    {
        // Another process may delete the folder between these steps.
        for ($try = 1; $try <= 5; $try++) {
            $directory = dirname($path);

            clearstatcache();
            $this->makeDirectory($directory);

            $temporary = "{$directory}/.".bin2hex(random_bytes(8)).'.tmp';

            if (@file_put_contents($temporary, $content) === strlen($content)) {
                @chmod($temporary, 0664);

                if (@rename($temporary, $path)) {
                    return;
                }
            }

            @unlink($temporary);
        }

        throw new RuntimeException("The page [{$path}] could not be written.");
    }

    private function remove(string $path): void
    {
        if (is_file($path) && ! @unlink($path) && is_file($path)) {
            throw new RuntimeException("The page [{$path}] could not be deleted.");
        }
    }
}
