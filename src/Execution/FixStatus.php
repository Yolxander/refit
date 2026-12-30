<?php

namespace Refit\Execution;

enum FixStatus: string
{
    case Applied = 'applied';
    case Skipped = 'skipped';
    case Failed = 'failed';
    case Reverted = 'reverted';
    case DryRun = 'dry-run';
}
