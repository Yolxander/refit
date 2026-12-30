<?php

namespace Refit\Support;

/**
 * A lightweight, regex-based PHP source reader. Deliberately avoids loading
 * or booting the target application: a rescue harness must work on apps that
 * do not boot, with no dependencies installed.
 */
final class SourceFile
{
    private function __construct(
        public readonly string $path,
        public readonly string $relativePath,
        public readonly string $contents,
    ) {}

    public static function load(string $absolutePath, string $basePath): ?self
    {
        $contents = @file_get_contents($absolutePath);

        if ($contents === false) {
            return null;
        }

        $base = rtrim(realpath($basePath) ?: $basePath, '/');
        $relative = str_starts_with($absolutePath, $base.'/')
            ? substr($absolutePath, strlen($base) + 1)
            : $absolutePath;

        return new self(
            path: $absolutePath,
            relativePath: $relative,
            contents: $contents,
        );
    }

    public function loc(): int
    {
        return substr_count($this->contents, "\n") + 1;
    }

    public function lineOf(int $offset): int
    {
        return substr_count(substr($this->contents, 0, $offset), "\n") + 1;
    }

    /**
     * All regex matches with 1-based line numbers.
     *
     * @return array<int, array{match: string, line: int, offset: int, groups: array}>
     */
    public function matchAll(string $pattern): array
    {
        preg_match_all($pattern, $this->contents, $matches, PREG_OFFSET_CAPTURE);

        $results = [];
        foreach ($matches[0] ?? [] as $i => [$match, $offset]) {
            $groups = [];
            foreach ($matches as $g => $set) {
                if ($g !== 0 && isset($set[$i])) {
                    $groups[$g] = $set[$i][0];
                }
            }
            $results[] = [
                'match' => $match,
                'line' => $this->lineOf($offset),
                'offset' => $offset,
                'groups' => $groups,
            ];
        }

        return $results;
    }

    public function contains(string $pattern): bool
    {
        return $this->matchAll($pattern) !== [];
    }

    public function namespace(): ?string
    {
        return $this->matchAll('/^namespace\s+([^;]+);/m')[0]['groups'][1] ?? null;
    }

    public function className(): ?string
    {
        return $this->matchAll('/\b(?:class|trait|interface|enum)\s+([A-Za-z_][A-Za-z0-9_]*)/')[0]['groups'][1] ?? null;
    }

    public function fqcn(): ?string
    {
        $class = $this->className();

        if ($class === null) {
            return null;
        }

        $ns = $this->namespace();

        return $ns ? $ns.'\\'.$class : $class;
    }

    /** @return array<int, string> */
    public function imports(): array
    {
        return array_map(
            fn (array $m) => trim($m['groups'][1]),
            $this->matchAll('/^use\s+([^;{]+);/m'),
        );
    }

    /** @return array<int, string> */
    public function publicMethods(): array
    {
        $methods = [];

        foreach ($this->matchAll('/public\s+function\s+([A-Za-z_][A-Za-z0-9_]*)\s*\(/') as $m) {
            $name = $m['groups'][1];
            if (! str_starts_with($name, '__')) {
                $methods[] = $name;
            }
        }

        return $methods;
    }

    /**
     * Resolve a short class name (e.g. "PostController") to a FQCN using
     * this file's imports, falling back to the file's own namespace.
     */
    public function resolveClass(string $short): ?string
    {
        $short = ltrim($short, '\\');

        if (str_contains($short, '\\')) {
            return $short;
        }

        foreach ($this->imports() as $import) {
            if (str_ends_with($import, '\\'.$short)) {
                return $import;
            }
        }

        $ns = $this->namespace();

        return $ns ? $ns.'\\'.$short : $short;
    }
}
