<?php

namespace Refit\Discovery;

use Refit\Support\ProcessRunner;
use Refit\Support\SourceFile;
use Symfony\Component\Finder\Finder;

/**
 * Shared context handed to every collector: where the app lives, the
 * refit configuration, and cheap file-access helpers.
 */
final class InventoryContext
{
    /** @var array<string, SourceFile>|null */
    private ?array $phpFiles = null;

    /** @var array<int, string>|null */
    private ?array $importIndex = null;

    public readonly string $appPath;

    public function __construct(
        string $appPath,
        public readonly array $config,
        public readonly ProcessRunner $process = new ProcessRunner,
    ) {
        $this->appPath = realpath($appPath) ?: rtrim($appPath, '/');
    }

    /**
     * All PHP files under the configured scan paths, keyed by relative path.
     *
     * @return array<string, SourceFile>
     */
    public function phpFiles(): array
    {
        if ($this->phpFiles !== null) {
            return $this->phpFiles;
        }

        $scan = array_filter(
            $this->config['paths']['scan'] ?? ['app', 'routes', 'database'],
            fn (string $dir) => is_dir($this->abs($dir)),
        );

        if ($scan === [] && ! is_dir($this->abs('tests'))) {
            return $this->phpFiles = [];
        }

        $exclude = $this->config['paths']['exclude'] ?? [];

        $files = [];
        if ($scan !== []) {
            $finder = (new Finder)
                ->files()
                ->name('*.php')
                ->in(array_map(fn (string $d) => $this->abs($d), $scan))
                ->exclude($exclude);

            foreach ($finder as $file) {
                $source = SourceFile::load($file->getRealPath(), $this->appPath);
                if ($source !== null) {
                    $files[$source->relativePath] = $source;
                }
            }
        }

        // tests/ is outside the default scan paths but needed for coverage analysis
        if (is_dir($this->abs('tests'))) {
            foreach ((new Finder)->files()->name('*.php')->in($this->abs('tests')) as $file) {
                $source = SourceFile::load($file->getRealPath(), $this->appPath);
                if ($source !== null) {
                    $files[$source->relativePath] = $source;
                }
            }
        }

        return $this->phpFiles = $files;
    }

    /** @return array<string, SourceFile> */
    public function phpFilesIn(string $subDir): array
    {
        $prefix = trim($subDir, '/').'/';

        return array_filter(
            $this->phpFiles(),
            fn (SourceFile $f) => str_starts_with($f->relativePath, $prefix),
        );
    }

    /** @return array<string, SourceFile> */
    public function bladeFiles(): array
    {
        $dir = $this->abs('resources/views');
        if (! is_dir($dir)) {
            return [];
        }

        $files = [];
        foreach ((new Finder)->files()->name('*.blade.php')->in($dir) as $file) {
            $source = SourceFile::load($file->getRealPath(), $this->appPath);
            if ($source !== null) {
                $files[$source->relativePath] = $source;
            }
        }

        return $files;
    }

    /**
     * Union of all imported FQCNs across scanned PHP files, used for
     * unused-dependency detection.
     *
     * @return array<int, string>
     */
    public function importIndex(): array
    {
        if ($this->importIndex !== null) {
            return $this->importIndex;
        }

        $imports = [];
        foreach ($this->phpFiles() as $file) {
            foreach ($file->imports() as $import) {
                $imports[] = $import;
            }
        }

        return $this->importIndex = array_values(array_unique($imports));
    }

    /**
     * Whether any scanned PHP file contains the literal string — used to
     * catch facade aliases and FQ usages that bypass `use` imports.
     */
    public function containsString(string $needle): bool
    {
        foreach ($this->phpFiles() as $file) {
            if (str_contains($file->contents, $needle)) {
                return true;
            }
        }

        return false;
    }

    public function abs(string $relative): string
    {
        return rtrim($this->appPath, '/').'/'.ltrim($relative, '/');
    }

    public function exists(string $relative): bool
    {
        return file_exists($this->abs($relative));
    }
}
