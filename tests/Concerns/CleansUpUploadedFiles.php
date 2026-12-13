<?php

namespace Tests\Concerns;

trait CleansUpUploadedFiles
{
    /**
     * Snapshot of files in public/uploads before a test runs (null until snapshotted).
     *
     * @var array<string, bool>|null
     */
    protected ?array $preExistingUploadFiles = null;

    protected function snapshotUploadsDirectory(): void
    {
        $uploadsRoot = public_path('uploads');
        if (! is_dir($uploadsRoot)) {
            $this->preExistingUploadFiles = [];

            return;
        }

        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($uploadsRoot, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $path = $file->getRealPath() ?: $file->getPathname();
                $files[$path] = true;
            }
        }

        $this->preExistingUploadFiles = $files;
    }

    protected function cleanupNewUploadFiles(): void
    {
        if ($this->preExistingUploadFiles === null) {
            return;
        }

        $uploadsRoot = public_path('uploads');
        if (! is_dir($uploadsRoot)) {
            $this->preExistingUploadFiles = null;

            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($uploadsRoot, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $entry) {
            $path = $entry->getRealPath() ?: $entry->getPathname();
            if ($entry->isFile() && ! isset($this->preExistingUploadFiles[$path])) {
                @unlink($path);
            }
        }

        $this->preExistingUploadFiles = null;
    }
}
