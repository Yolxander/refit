<?php

namespace Refit\Domain;

final readonly class Finding
{
    public function __construct(
        public string $id,
        public string $rule,
        public string $title,
        public string $description,
        public Severity $severity,
        public Category $category,
        public Confidence $confidence,
        public ?string $file = null,
        public ?int $line = null,
        public array $evidence = [],
        public array $metadata = [],
    ) {}

    /**
     * Deterministic ID: the same issue produces the same ID across runs,
     * which lets the planner recognise it and avoid duplicate repair steps.
     */
    public static function makeId(string $rule, ?string $file, ?int $line = null, string $salt = ''): string
    {
        return substr(sha1($rule.'|'.($file ?? '').'|'.($line ?? 0).'|'.$salt), 0, 12);
    }

    /**
     * Line-agnostic identity used for baseline suppression: editing a file
     * shifts line numbers, but the same issue in the same file keeps this key.
     */
    public function baselineKey(): string
    {
        return substr(sha1($this->rule.'|'.($this->file ?? '').'|'.$this->title), 0, 16);
    }

    public function withSeverity(Severity $severity): self
    {
        return new self(
            id: $this->id,
            rule: $this->rule,
            title: $this->title,
            description: $this->description,
            severity: $severity,
            category: $this->category,
            confidence: $this->confidence,
            file: $this->file,
            line: $this->line,
            evidence: $this->evidence,
            metadata: $this->metadata,
        );
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'rule' => $this->rule,
            'title' => $this->title,
            'description' => $this->description,
            'severity' => $this->severity->value,
            'category' => $this->category->value,
            'confidence' => $this->confidence->value,
            'file' => $this->file,
            'line' => $this->line,
            'evidence' => $this->evidence,
            'metadata' => $this->metadata,
        ];
    }

    public static function fromArray(array $data): self
    {
        return new self(
            id: $data['id'],
            rule: $data['rule'],
            title: $data['title'],
            description: $data['description'],
            severity: Severity::fromString($data['severity']),
            category: Category::tryFrom($data['category']) ?? Category::Hygiene,
            confidence: Confidence::tryFrom($data['confidence']) ?? Confidence::Medium,
            file: $data['file'] ?? null,
            line: $data['line'] ?? null,
            evidence: $data['evidence'] ?? [],
            metadata: $data['metadata'] ?? [],
        );
    }
}
