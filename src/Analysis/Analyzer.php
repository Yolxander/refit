<?php

namespace Refit\Analysis;

use Illuminate\Support\Collection;
use Refit\Domain\Finding;

interface Analyzer
{
    public function key(): string;

    /** @return Collection<int, Finding> */
    public function analyze(AnalysisContext $context): Collection;
}
