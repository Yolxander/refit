<?php

namespace Refit\Discovery\Collectors;

use Refit\Discovery\AppInventory;
use Refit\Discovery\Collector;
use Refit\Discovery\InventoryContext;
use Refit\Discovery\ValueObjects\ModelInfo;
use Refit\Support\SourceFile;

final class ModelCollector implements Collector
{
    private const RELATIONS = 'hasMany|hasOne|belongsTo|belongsToMany|morphMany|morphOne|morphTo|morphToMany|hasManyThrough|hasOneThrough';

    public function key(): string
    {
        return 'models';
    }

    public function collect(AppInventory $inventory, InventoryContext $context): void
    {
        $files = array_merge(
            $context->phpFilesIn('app/Models'),
            array_filter(
                $context->phpFilesIn('app'),
                fn (SourceFile $f) => substr_count($f->relativePath, '/') === 1
                    && $f->contains('/extends\s+Model\b/'),
            ),
        );

        foreach ($files as $file) {
            $fqcn = $file->fqcn();
            if ($fqcn === null || ! $file->contains('/extends\s+(Model|Authenticatable)\b/')) {
                continue;
            }

            $inventory->models[] = new ModelInfo(
                fqcn: $fqcn,
                file: $file->relativePath,
                fillable: $this->propertyList($file, 'fillable'),
                guarded: $this->propertyList($file, 'guarded'),
                casts: $this->castsKeys($file),
                relationships: $this->relationships($file),
            );
        }
    }

    /**
     * Values of a `protected $x = [...]` array. Returns null when the
     * property is absent, [] when declared empty.
     */
    private function propertyList(SourceFile $file, string $property): ?array
    {
        $m = $file->matchAll('/\$'.$property.'\s*=\s*\[([^\]]*)\]/s');

        // Laravel 13 attribute style: #[Fillable(['name', ...])] on the class
        if ($m === []) {
            $attr = $file->matchAll('/#\[\s*'.ucfirst($property).'\s*\(\s*\[([^\]]*)\]/s');
            if ($attr !== []) {
                preg_match_all('/[\'"]([^\'"]+)[\'"]/', $attr[0]['groups'][1], $values);

                return $values[1] ?? [];
            }

            return null;
        }

        preg_match_all('/[\'"]([^\'"]+)[\'"]/', $m[0]['groups'][1], $values);

        return $values[1] ?? [];
    }

    /** @return array<int, string> */
    private function castsKeys(SourceFile $file): array
    {
        $m = $file->matchAll('/\$casts\s*=\s*\[([^\]]*)\]/s');

        // Laravel 11+ method style: protected function casts(): array { return [...] }
        if ($m === []) {
            $m = $file->matchAll('/function\s+casts\s*\([^)]*\)[^{]*\{.*?return\s*\[([^\]]*)\]/s');
        }

        if ($m === []) {
            return [];
        }

        preg_match_all('/[\'"]([^\'"]+)[\'"]\s*=>/', $m[0]['groups'][1], $keys);

        return $keys[1] ?? [];
    }

    /** @return array<int, string> */
    private function relationships(SourceFile $file): array
    {
        $relations = [];

        foreach ($file->matchAll('/public\s+function\s+(\w+)\s*\([^)]*\)[^{]*\{/s') as $m) {
            $body = substr($file->contents, $m['offset'], 600);
            if (preg_match('/\$this->('.self::RELATIONS.')\s*\(/', $body)) {
                $relations[] = $m['groups'][1];
            }
        }

        return $relations;
    }
}
