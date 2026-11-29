<?php

declare(strict_types=1);

namespace Rtcleaner\Tests;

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
            $this->temporaryDirectory = realpath($directory);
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

    #[\PHPUnit\Framework\Attributes\After]
    protected function removeTemporaryDirectory(): void
    {
        if ($this->temporaryDirectory === null) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->temporaryDirectory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $entry) {
            if ($entry->isDir() && !$entry->isLink()) {
                chmod($entry->getPathname(), 0755);
                rmdir($entry->getPathname());
            } else {
                unlink($entry->getPathname());
            }
        }

        rmdir($this->temporaryDirectory);
        $this->temporaryDirectory = null;
    }
}
