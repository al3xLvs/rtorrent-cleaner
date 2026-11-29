<?php

declare(strict_types=1);

namespace Rtcleaner\Tests;

use PHPUnit\Framework\Attributes\After;

/**
 * Creates file trees in a temporary directory removed after each test.
 */
trait TemporaryDirectory
{
    private ?string $temporaryDirectory = null;

    /**
     * @param array<string, string> $files relative path => content
     *
     * @return string canonical path of the temporary directory
     */
    protected function createTree(array $files): string
    {
        if ($this->temporaryDirectory === null) {
            $directory = sys_get_temp_dir().'/rtc-test-'.bin2hex(random_bytes(4));
            mkdir($directory);
            // Canonical: on macOS, the temporary directory is behind the /var -> /private/var link.
            $canonical = realpath($directory);
            self::assertIsString($canonical);
            $this->temporaryDirectory = $canonical;
        }

        foreach ($files as $path => $content) {
            $path = $this->temporaryDirectory.'/'.$path;

            if (!is_dir(dirname($path))) {
                mkdir(dirname($path), 0777, true);
            }

            file_put_contents($path, $content);
        }

        return $this->temporaryDirectory;
    }

    #[After]
    protected function removeTemporaryDirectory(): void
    {
        if ($this->temporaryDirectory !== null) {
            self::remove($this->temporaryDirectory);
            $this->temporaryDirectory = null;
        }
    }

    private static function remove(string $path): void
    {
        if (!is_dir($path) || is_link($path)) {
            unlink($path);

            return;
        }

        chmod($path, 0755);
        $entries = scandir($path);
        self::assertIsArray($entries);

        foreach (array_diff($entries, ['.', '..']) as $entry) {
            self::remove($path.'/'.$entry);
        }

        rmdir($path);
    }

    /**
     * Restores the working directory once $code has run in $directory.
     *
     * @template T
     *
     * @param callable(): T $code
     *
     * @return T
     */
    protected static function inDirectory(string $directory, callable $code): mixed
    {
        $cwd = getcwd();
        self::assertIsString($cwd);
        chdir($directory);

        try {
            return $code();
        } finally {
            chdir($cwd);
        }
    }
}
