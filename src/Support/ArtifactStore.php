<?php

namespace Refit\Support;

/**
 * Every pipeline stage persists its output under .refit/ so runs are
 * inspectable, resumable, and uploadable as CI artifacts.
 */
final class ArtifactStore
{
    public function __construct(
        public readonly string $root,
    ) {}

    public static function for(string $appPath, array $config): self
    {
        $dir = $config['report']['output_dir'] ?? '.refit';

        return new self(rtrim($appPath, '/').'/'.ltrim($dir, '/'));
    }

    public function path(string $name): string
    {
        return $this->root.'/'.ltrim($name, '/');
    }

    public function write(string $name, string $contents): string
    {
        $path = $this->path($name);
        $dir = dirname($path);
        is_dir($dir) || mkdir($dir, 0755, true);
        file_put_contents($path, $contents);

        return $path;
    }

    public function read(string $name): ?string
    {
        $path = $this->path($name);

        return is_file($path) ? file_get_contents($path) : null;
    }

    public function exists(string $name): bool
    {
        return is_file($this->path($name));
    }

    public function readJson(string $name): ?array
    {
        $raw = $this->read($name);
        if ($raw === null) {
            return null;
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : null;
    }
}
